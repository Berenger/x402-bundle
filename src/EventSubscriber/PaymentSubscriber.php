<?php

declare(strict_types=1);

namespace X402\Bundle\EventSubscriber;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Psr\Log\LoggerInterface;
use X402\Bundle\Attribute\RequiresPayment;
use X402\Bundle\Attribute\RequiresPaymentResolver;
use X402\Bundle\Event\PaymentFailedEvent;
use X402\Bundle\Event\PaymentVerifiedEvent;
use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Exception\InvalidPaymentException;
use X402\Bundle\Exception\PaymentSettlementFailedException;
use X402\Bundle\Exception\PaymentVerificationFailedException;
use X402\Bundle\Exception\ReplayDetectedException;
use X402\Bundle\Payment\PaymentContext;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\PaymentRequirementsMatcher;
use X402\Bundle\Payment\PaymentSettlementService;
use X402\Bundle\Payment\PaymentVerificationResult;
use X402\Bundle\Payment\PaymentVerifier;
use X402\Bundle\Payment\ResourceInfo;
use X402\Bundle\Payment\SettleMode;
use X402\Bundle\Replay\ReplayGuardInterface;
use X402\Bundle\Response\PaymentRequiredResponseBuilder;

final readonly class PaymentSubscriber implements EventSubscriberInterface
{
    public const string PAYMENT_ATTRIBUTE = '_x402_payment';
    public const string CONTEXT_ATTRIBUTE = '_x402_context';
    public const string PAYMENT_HEADER = 'PAYMENT-SIGNATURE';
    public const string PAYMENT_RESPONSE_HEADER = 'PAYMENT-RESPONSE';
    public const string PAYMENT_REQUIRED_HEADER = 'PAYMENT-REQUIRED';
    private const string DEFAULT_SCHEME = 'exact';

    public function __construct(
        private PaymentVerifier $paymentVerifier,
        private PaymentSettlementService $paymentSettlementService,
        private PaymentRequiredResponseBuilder $responseBuilder,
        private ReplayGuardInterface $replayGuard,
        private EventDispatcherInterface $eventDispatcher,
        private string $payTo,
        private string $network,
        private ?string $asset,
        private ?string $defaultAmount,
        private SettleMode $settleMode,
        private int $maxTimeoutSeconds,
        private ?string $assetName,
        private ?string $assetVersion,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 10],
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if ($request->isMethod('OPTIONS')) {
            return;
        }

        $attributes = $this->resolveAttributes($event->getController());

        if ($attributes === []) {
            return;
        }

        $primaryAttribute = $attributes[0];

        try {
            $resource = $this->buildResourceInfo($request, $primaryAttribute);
            $requirementsList = $this->buildRequirementsList($attributes);
        } catch (InvalidPaymentException $e) {
            $this->fail(
                $event,
                new ResourceInfo(url: $request->getUri()),
                [],
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );

            return;
        }

        $headerValue = $request->headers->get(self::PAYMENT_HEADER);

        if ($headerValue === null || $headerValue === '') {
            $this->shortCircuit($event, $this->responseBuilder->build($resource, $requirementsList));

            return;
        }

        try {
            $paymentPayload = PaymentPayload::fromHeader($headerValue);
        } catch (InvalidPaymentException $e) {
            $this->fail($event, $resource, $requirementsList, $e->getMessage(), Response::HTTP_BAD_REQUEST);

            return;
        }

        if ($paymentPayload->resource !== null && $paymentPayload->resource->url !== $resource->url) {
            $this->fail(
                $event,
                $resource,
                $requirementsList,
                'Payment resource does not match the requested URL.',
                Response::HTTP_BAD_REQUEST,
            );

            return;
        }

        try {
            $requirements = PaymentRequirementsMatcher::matchAccepted($paymentPayload->accepted, $requirementsList);
        } catch (InvalidPaymentException $e) {
            $this->fail($event, $resource, $requirementsList, $e->getMessage(), Response::HTTP_BAD_REQUEST);

            return;
        }

        $replayId = $paymentPayload->replayId();

        if (!$this->replayGuard->claim($replayId)) {
            $this->fail(
                $event,
                $resource,
                $requirementsList,
                (new ReplayDetectedException('Payment replay detected.'))->getMessage(),
                Response::HTTP_BAD_REQUEST,
            );

            return;
        }

        $mode = $primaryAttribute->settle ?? $this->settleMode;

        try {
            $result = $this->paymentVerifier->verify($paymentPayload, $requirements);
        } catch (PaymentVerificationFailedException $e) {
            $this->replayGuard->release($replayId);
            $this->fail($event, $resource, $requirementsList, 'Payment verification failed.', Response::HTTP_PAYMENT_REQUIRED);

            return;
        } catch (FacilitatorException $e) {
            $this->replayGuard->release($replayId);
            $this->fail($event, $resource, $requirementsList, 'Payment facilitator unavailable.', Response::HTTP_BAD_GATEWAY);

            return;
        }

        try {
            $this->eventDispatcher->dispatch(new PaymentVerifiedEvent($paymentPayload, $requirements, $result));
        } catch (\Throwable $e) {
            $this->logger->error('Payment verified event listener failed.', ['exception' => $e]);
            $this->replayGuard->release($replayId);
            $this->fail($event, $resource, $requirementsList, 'Payment processing failed.', Response::HTTP_INTERNAL_SERVER_ERROR);

            return;
        }

        if ($mode === SettleMode::Before) {
            $context = new PaymentContext($paymentPayload, $requirements, $resource, $replayId);

            try {
                $settlement = $this->paymentSettlementService->settle($context);
            } catch (PaymentSettlementFailedException $e) {
                $this->fail($event, $resource, $requirementsList, 'Payment settlement failed.', Response::HTTP_PAYMENT_REQUIRED);

                return;
            } catch (FacilitatorException $e) {
                $this->fail($event, $resource, $requirementsList, 'Payment facilitator unavailable.', Response::HTTP_BAD_GATEWAY);

                return;
            }

            $result = new PaymentVerificationResult(
                verified: true,
                payer: $result->payer,
                settlement: $settlement,
            );
        } elseif ($mode === SettleMode::After || $mode === SettleMode::Manual) {
            $request->attributes->set(
                self::CONTEXT_ATTRIBUTE,
                new PaymentContext(
                    $paymentPayload,
                    $requirements,
                    $resource,
                    $replayId,
                    settleAutomatically: $mode === SettleMode::After,
                ),
            );
        }

        $request->attributes->set(self::PAYMENT_ATTRIBUTE, $result);
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        $context = $request->attributes->get(self::CONTEXT_ATTRIBUTE);

        if ($context instanceof PaymentContext && $context->settleAutomatically) {
            $this->settleAfterController($event, $context);

            return;
        }

        $result = $request->attributes->get(self::PAYMENT_ATTRIBUTE);

        if ($result instanceof PaymentVerificationResult && $result->settlement !== null) {
            $event->getResponse()->headers->set(
                self::PAYMENT_RESPONSE_HEADER,
                $result->settlement->toHeader(),
            );
        }
    }

    /**
     * SettleMode::After — settle only when the controller produced a successful response,
     * so the payer is never charged for a resource that was not delivered.
     */
    private function settleAfterController(ResponseEvent $event, PaymentContext $context): void
    {
        $response = $event->getResponse();

        if (!$response->isSuccessful()) {
            $this->replayGuard->release($context->replayId);

            return;
        }

        try {
            $settlement = $this->paymentSettlementService->settle($context);
        } catch (PaymentSettlementFailedException $e) {
            $this->replaceResponseWithFailure(
                $event,
                $context->resource,
                [$context->requirements],
                'Payment settlement failed.',
                Response::HTTP_PAYMENT_REQUIRED,
            );

            return;
        } catch (FacilitatorException $e) {
            $this->replaceResponseWithFailure(
                $event,
                $context->resource,
                [$context->requirements],
                'Payment facilitator unavailable.',
                Response::HTTP_BAD_GATEWAY,
            );

            return;
        }

        $response->headers->set(self::PAYMENT_RESPONSE_HEADER, $settlement->toHeader());
    }

    /**
     * @param list<PaymentRequirements> $requirementsList
     */
    private function fail(
        ControllerEvent $event,
        ResourceInfo $resource,
        array $requirementsList,
        string $reason,
        int $statusCode,
    ): void {
        try {
            $this->eventDispatcher->dispatch(new PaymentFailedEvent($resource, $requirementsList, $reason, $statusCode));
        } catch (\Throwable $e) {
            $this->logger->error('Payment failed event listener failed.', ['exception' => $e]);
        }
        $this->shortCircuit(
            $event,
            $this->responseBuilder->build($resource, $requirementsList, $reason, $statusCode),
        );
    }

    /**
     * @param list<PaymentRequirements> $requirementsList
     */
    private function replaceResponseWithFailure(
        ResponseEvent $event,
        ResourceInfo $resource,
        array $requirementsList,
        string $reason,
        int $statusCode,
    ): void {
        try {
            $this->eventDispatcher->dispatch(new PaymentFailedEvent($resource, $requirementsList, $reason, $statusCode));
        } catch (\Throwable $e) {
            $this->logger->error('Payment failed event listener failed.', ['exception' => $e]);
        }
        $event->setResponse($this->responseBuilder->build($resource, $requirementsList, $reason, $statusCode));
    }

    private function shortCircuit(ControllerEvent $event, Response $response): void
    {
        $event->setController(static fn (): Response => $response);
    }

    /**
     * @return list<RequiresPayment>
     */
    private function resolveAttributes(callable $controller): array
    {
        $reflection = $this->reflectController($controller);

        if ($reflection === null) {
            return [];
        }

        return RequiresPaymentResolver::resolve($reflection);
    }

    private function reflectController(mixed $controller): ?\ReflectionFunctionAbstract
    {
        try {
            if ($controller instanceof \Closure) {
                return new \ReflectionFunction($controller);
            }

            if (\is_array($controller) && isset($controller[0], $controller[1])) {
                $object = $controller[0];
                $method = $controller[1];

                if ((\is_object($object) || \is_string($object)) && \is_string($method)) {
                    return new \ReflectionMethod($object, $method);
                }

                return null;
            }

            if (\is_object($controller)) {
                return new \ReflectionMethod($controller, '__invoke');
            }

            if (\is_string($controller) && str_contains($controller, '::')) {
                [$class, $method] = explode('::', $controller, 2);

                return new \ReflectionMethod($class, $method);
            }

            if (\is_string($controller)) {
                return new \ReflectionFunction($controller);
            }

            return null;
        } catch (\ReflectionException) {
            return null;
        }
    }

    private function buildResourceInfo(Request $request, RequiresPayment $attribute): ResourceInfo
    {
        return new ResourceInfo(
            url: $request->getUri(),
            description: $attribute->description,
            mimeType: $attribute->mimeType,
        );
    }

    /**
     * @param list<RequiresPayment> $attributes
     *
     * @return list<PaymentRequirements>
     */
    private function buildRequirementsList(array $attributes): array
    {
        $requirements = [];

        foreach ($attributes as $attribute) {
            $requirements[] = $this->buildRequirements($attribute);
        }

        return $requirements;
    }

    private function buildRequirements(RequiresPayment $attribute): PaymentRequirements
    {
        $asset = $attribute->asset ?? $this->asset;
        if ($asset === null || $asset === '') {
            throw new InvalidPaymentException('Payment asset is required but not configured.');
        }

        $amount = $attribute->amount ?? $this->defaultAmount;
        if ($amount === null || $amount === '') {
            throw new InvalidPaymentException('Payment amount is required but not configured.');
        }

        $extra = $this->buildExtra($attribute);

        return new PaymentRequirements(
            scheme: self::DEFAULT_SCHEME,
            network: $attribute->network ?? $this->network,
            asset: $asset,
            amount: $amount,
            payTo: $attribute->payTo ?? $this->payTo,
            maxTimeoutSeconds: $attribute->maxTimeoutSeconds ?? $this->maxTimeoutSeconds,
            extra: $extra,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildExtra(RequiresPayment $attribute): array
    {
        $name = $attribute->assetName ?? $this->assetName;
        $version = $attribute->assetVersion ?? $this->assetVersion;

        $extra = [];

        if ($name !== null && $name !== '') {
            $extra['name'] = $name;
        }

        if ($version !== null && $version !== '') {
            $extra['version'] = $version;
        }

        return $extra;
    }
}
