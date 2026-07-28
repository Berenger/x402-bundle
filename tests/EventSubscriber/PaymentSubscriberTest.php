<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\EventSubscriber;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Payment\PaymentVerificationResult;
use X402\Bundle\Payment\PaymentSettlementService;
use X402\Bundle\Payment\PaymentVerifier;
use X402\Bundle\Payment\SettleMode;
use X402\Bundle\Payment\SettleResult;
use X402\Bundle\Payment\VerifyResult;
use X402\Bundle\Response\PaymentRequiredResponseBuilder;
use X402\Bundle\Tests\Fixtures\ClassLevelTestController;
use X402\Bundle\Tests\Fixtures\MockFacilitatorClient;
use X402\Bundle\Tests\Fixtures\MockReplayGuard;
use X402\Bundle\Tests\Fixtures\TestController;

final class PaymentSubscriberTest extends TestCase
{
    private MockFacilitatorClient $facilitator;
    private MockReplayGuard $replayGuard;
    private PaymentSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->facilitator = new MockFacilitatorClient();
        $this->replayGuard = new MockReplayGuard();
        $this->subscriber = $this->makeSubscriber(SettleMode::Manual);
    }

    private function makeSubscriber(SettleMode $mode): PaymentSubscriber
    {
        return new PaymentSubscriber(
            paymentVerifier: new PaymentVerifier($this->facilitator, new NullLogger()),
            paymentSettlementService: new PaymentSettlementService(
                new PaymentVerifier($this->facilitator, new NullLogger()),
                $this->replayGuard,
                new EventDispatcher(),
                new NullLogger(),
            ),
            responseBuilder: new PaymentRequiredResponseBuilder(),
            replayGuard: $this->replayGuard,
            eventDispatcher: new EventDispatcher(),
            payTo: '0xRecipient',
            network: 'eip155:84532',
            asset: '0xUSDC',
            defaultAmount: '500',
            settleMode: $mode,
            maxTimeoutSeconds: 60,
            assetName: 'USDC',
            assetVersion: '2',
            logger: new NullLogger(),
        );
    }

    public function testUnprotectedRoutePasses(): void
    {
        $event = $this->dispatch([new TestController(), 'publicAction']);

        self::assertSame('public', $this->invoke($event));
    }

    public function testProtectedRouteWithoutPaymentReturns402(): void
    {
        $event = $this->dispatch([new TestController(), 'protectedAction']);

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $response->getStatusCode());
        self::assertTrue($response->headers->has(PaymentSubscriber::PAYMENT_REQUIRED_HEADER));

        /** @var array<string, mixed> $data */
        $data = json_decode($response->getContent() ?: '', true);
        self::assertSame(2, $data['x402Version']);
        self::assertArrayHasKey('resource', $data);
        self::assertArrayHasKey('accepts', $data);

        /** @var array<string, mixed> $accept */
        $accept = $data['accepts'][0];
        self::assertSame('1000', $accept['amount']);
        self::assertSame(60, $accept['maxTimeoutSeconds']);
    }

    public function testInvalidPaymentReturns400(): void
    {
        $event = $this->dispatch([new TestController(), 'protectedAction'], 'not-valid-base64-json!!!');

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testMismatchedAcceptedReturns400(): void
    {
        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'mismatch']], amount: '9999'),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(0, $this->facilitator->verifyCallCount);
    }

    public function testMismatchedResourceUrlReturns400(): void
    {
        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(
                ['authorization' => ['nonce' => 'resource-mismatch']],
                resourceUrl: 'https://example.com/another-resource',
            ),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(0, $this->facilitator->verifyCallCount);
    }

    public function testInvalidVerificationReturns402(): void
    {
        $this->facilitator->verifyResult = new VerifyResult(isValid: false, invalidReason: 'Bad signature');

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'nonce-1']]),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $response->getStatusCode());

        /** @var array<string, mixed> $data */
        $data = json_decode($response->getContent() ?: '', true);
        self::assertSame('Payment verification failed.', $data['error']);
    }

    public function testFacilitatorUnreachableReturns502(): void
    {
        $this->facilitator->throwOnVerify = true;

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'fac-down']]),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_BAD_GATEWAY, $response->getStatusCode());
    }

    public function testFailedVerificationReleasesReplayClaim(): void
    {
        $this->facilitator->verifyResult = new VerifyResult(isValid: false, invalidReason: 'Bad signature');

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'retryable']]),
        );
        self::assertInstanceOf(Response::class, $this->invoke($event));

        self::assertTrue(
            $this->replayGuard->claim('retryable'),
            'Nonce should be free again after a failed verification.',
        );
    }

    public function testValidPaymentPasses(): void
    {
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'nonce-valid']]),
        );

        self::assertSame('protected', $this->invoke($event));

        $request = $event->getRequest();
        self::assertTrue($request->attributes->has(PaymentSubscriber::PAYMENT_ATTRIBUTE));

        $result = $request->attributes->get(PaymentSubscriber::PAYMENT_ATTRIBUTE);
        self::assertInstanceOf(PaymentVerificationResult::class, $result);
        self::assertTrue($result->verified);
        self::assertSame('0xPayer', $result->payer);
        self::assertTrue($event->getRequest()->attributes->has(PaymentSubscriber::CONTEXT_ATTRIBUTE));
    }

    public function testManualModeDoesNotSettleOnResponse(): void
    {
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');

        $controllerEvent = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'manual-context']]),
        );
        $this->invoke($controllerEvent);

        $responseEvent = $this->responseEvent($controllerEvent, new Response('ok'));
        $this->subscriber->onKernelResponse($responseEvent);

        self::assertSame(0, $this->facilitator->settleCallCount);
        self::assertTrue($controllerEvent->getRequest()->attributes->has(PaymentSubscriber::CONTEXT_ATTRIBUTE));
    }

    public function testReplayDetectedReturns400(): void
    {
        $this->replayGuard->claim('nonce-replay');

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'nonce-replay']]),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(0, $this->facilitator->verifyCallCount);
    }

    public function testOptionsRequestIsIgnored(): void
    {
        $event = $this->dispatch([new TestController(), 'protectedAction'], httpMethod: 'OPTIONS');

        self::assertSame('protected', $this->invoke($event));
    }

    public function testSubrequestIsIgnored(): void
    {
        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            requestType: HttpKernelInterface::SUB_REQUEST,
        );

        self::assertSame('protected', $this->invoke($event));
    }

    public function testClassLevelAttributeProtectsAction(): void
    {
        $event = $this->dispatch([new ClassLevelTestController(), 'classProtectedAction']);

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $response->getStatusCode());
    }

    public function testMethodAttributeOverridesClassAmount(): void
    {
        $event = $this->dispatch([new ClassLevelTestController(), 'overriddenAmountAction']);

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);

        /** @var array<string, mixed> $data */
        $data = json_decode($response->getContent() ?: '', true);
        self::assertSame('2500', $data['accepts'][0]['amount']);
    }

    public function testMissingAssetConfigurationReturns500(): void
    {
        $subscriber = new PaymentSubscriber(
            paymentVerifier: new PaymentVerifier($this->facilitator, new NullLogger()),
            paymentSettlementService: new PaymentSettlementService(
                new PaymentVerifier($this->facilitator, new NullLogger()),
                $this->replayGuard,
                new EventDispatcher(),
                new NullLogger(),
            ),
            responseBuilder: new PaymentRequiredResponseBuilder(),
            replayGuard: $this->replayGuard,
            eventDispatcher: new EventDispatcher(),
            payTo: '0xRecipient',
            network: 'eip155:84532',
            asset: null,
            defaultAmount: '500',
            settleMode: SettleMode::Manual,
            maxTimeoutSeconds: 60,
            assetName: null,
            assetVersion: null,
            logger: new NullLogger(),
        );

        $event = $this->dispatchWithSubscriber($subscriber, [new ClassLevelTestController(), 'usesDefaultAmountAction']);

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
    }

    public function testMultipleAcceptsAreReturned(): void
    {
        $event = $this->dispatch([new TestController(), 'multiAcceptAction']);

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);

        /** @var array<string, mixed> $data */
        $data = json_decode($response->getContent() ?: '', true);
        self::assertCount(2, $data['accepts']);
        self::assertSame('1000', $data['accepts'][0]['amount']);
        self::assertSame('2000', $data['accepts'][1]['amount']);
    }

    public function testResponseHeaderAddedOnSettlement(): void
    {
        $settlement = new SettleResult(
            success: true,
            transaction: '0xtx',
            network: 'eip155:84532',
            payer: '0xPayer',
        );

        $request = Request::create('/api/premium');
        $request->attributes->set(
            PaymentSubscriber::PAYMENT_ATTRIBUTE,
            new PaymentVerificationResult(verified: true, payer: '0xPayer', settlement: $settlement),
        );

        $response = new Response('ok');
        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $this->subscriber->onKernelResponse($event);

        self::assertTrue($response->headers->has(PaymentSubscriber::PAYMENT_RESPONSE_HEADER));
        self::assertSame($settlement->toHeader(), $response->headers->get(PaymentSubscriber::PAYMENT_RESPONSE_HEADER));
    }

    public function testBeforeModeSettlesBeforeController(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::Before);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'before-ok']]),
        );

        self::assertSame('protected', $this->invoke($event));
        self::assertSame(1, $this->facilitator->settleCallCount);

        $result = $event->getRequest()->attributes->get(PaymentSubscriber::PAYMENT_ATTRIBUTE);
        self::assertInstanceOf(PaymentVerificationResult::class, $result);
        self::assertNotNull($result->settlement);
    }

    public function testBeforeModeSettlementFailureReturns402AndReleasesReplay(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::Before);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');
        $this->facilitator->settleResult = new SettleResult(
            success: false,
            transaction: '',
            network: 'eip155:84532',
            errorReason: 'Settlement rejected',
        );

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'before-settle-ko']]),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $response->getStatusCode());
        self::assertTrue($this->replayGuard->claim('before-settle-ko'));
    }

    public function testBeforeModeFacilitatorFailureOnSettleReturns502(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::Before);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');
        $this->facilitator->throwOnSettle = true;

        $event = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'before-fac-ko']]),
        );

        $response = $this->invoke($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_BAD_GATEWAY, $response->getStatusCode());
    }

    public function testAfterModeSettlesOnSuccessfulResponse(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::After);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');

        $controllerEvent = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'after-ok']]),
        );

        self::assertSame('protected', $this->invoke($controllerEvent));
        self::assertSame(0, $this->facilitator->settleCallCount, 'Settle must not happen before the controller.');

        $responseEvent = $this->responseEvent($controllerEvent, new Response('ok', Response::HTTP_OK));
        $this->subscriber->onKernelResponse($responseEvent);

        self::assertSame(1, $this->facilitator->settleCallCount);
        self::assertTrue($responseEvent->getResponse()->headers->has(PaymentSubscriber::PAYMENT_RESPONSE_HEADER));
    }

    public function testAfterModeDoesNotSettleWhenControllerFails(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::After);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');

        $controllerEvent = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'after-fail']]),
        );
        $this->invoke($controllerEvent);

        $responseEvent = $this->responseEvent($controllerEvent, new Response('boom', Response::HTTP_INTERNAL_SERVER_ERROR));
        $this->subscriber->onKernelResponse($responseEvent);

        self::assertSame(0, $this->facilitator->settleCallCount, 'No charge when the resource was not delivered.');
        self::assertFalse($responseEvent->getResponse()->headers->has(PaymentSubscriber::PAYMENT_RESPONSE_HEADER));
        self::assertTrue($this->replayGuard->claim('after-fail'), 'Nonce should be freed when not settled.');
    }

    public function testAfterModeSettlementFailureReturns402AndReleasesReplay(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::After);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');
        $this->facilitator->settleResult = new SettleResult(
            success: false,
            transaction: '',
            network: 'eip155:84532',
            errorReason: 'Settlement rejected',
        );

        $controllerEvent = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'after-settle-ko']]),
        );
        $this->invoke($controllerEvent);

        $responseEvent = $this->responseEvent($controllerEvent, new Response('ok', Response::HTTP_OK));
        $this->subscriber->onKernelResponse($responseEvent);

        $response = $responseEvent->getResponse();
        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $response->getStatusCode());
        self::assertFalse($response->headers->has(PaymentSubscriber::PAYMENT_RESPONSE_HEADER));
        self::assertTrue($this->replayGuard->claim('after-settle-ko'), 'Nonce should be freed after a failed settlement.');
    }

    public function testAfterModeFacilitatorFailureOnSettleReturns502(): void
    {
        $this->subscriber = $this->makeSubscriber(SettleMode::After);
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');
        $this->facilitator->throwOnSettle = true;

        $controllerEvent = $this->dispatch(
            [new TestController(), 'protectedAction'],
            $this->encodePaymentHeader(['authorization' => ['nonce' => 'after-fac-ko']]),
        );
        $this->invoke($controllerEvent);

        $responseEvent = $this->responseEvent($controllerEvent, new Response('ok', Response::HTTP_OK));
        $this->subscriber->onKernelResponse($responseEvent);

        self::assertSame(Response::HTTP_BAD_GATEWAY, $responseEvent->getResponse()->getStatusCode());
    }

    private function responseEvent(ControllerEvent $controllerEvent, Response $response): ResponseEvent
    {
        return new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $controllerEvent->getRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function encodePaymentHeader(
        array $payload,
        string $amount = '1000',
        ?string $resourceUrl = null,
    ): string
    {
        $data = [
            'x402Version' => 2,
            'accepted' => [
                'scheme' => 'exact',
                'network' => 'eip155:84532',
                'amount' => $amount,
                'asset' => '0xUSDC',
                'payTo' => '0xRecipient',
                'maxTimeoutSeconds' => 60,
                'extra' => ['name' => 'USDC', 'version' => '2'],
            ],
            'payload' => $payload,
        ];

        if ($resourceUrl !== null) {
            $data['resource'] = ['url' => $resourceUrl];
        }

        return base64_encode(json_encode($data, \JSON_THROW_ON_ERROR));
    }

    private function dispatch(
        callable $controller,
        ?string $paymentHeader = null,
        string $httpMethod = 'GET',
        int $requestType = HttpKernelInterface::MAIN_REQUEST,
    ): ControllerEvent {
        return $this->dispatchWithSubscriber($this->subscriber, $controller, $paymentHeader, $httpMethod, $requestType);
    }

    private function dispatchWithSubscriber(
        PaymentSubscriber $subscriber,
        callable $controller,
        ?string $paymentHeader = null,
        string $httpMethod = 'GET',
        int $requestType = HttpKernelInterface::MAIN_REQUEST,
    ): ControllerEvent {
        $request = Request::create('/api/premium', $httpMethod);

        if ($paymentHeader !== null) {
            $request->headers->set(PaymentSubscriber::PAYMENT_HEADER, $paymentHeader);
        }

        $event = new ControllerEvent(
            $this->createMock(HttpKernelInterface::class),
            $controller,
            $request,
            $requestType,
        );

        $subscriber->onKernelController($event);

        return $event;
    }

    private function invoke(ControllerEvent $event): mixed
    {
        return ($event->getController())();
    }
}
