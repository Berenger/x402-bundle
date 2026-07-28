<?php

declare(strict_types=1);

namespace X402\Bundle\Response;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\ResourceInfo;

final readonly class PaymentRequiredResponseBuilder
{
    public const int X402_VERSION = 2;

    /**
     * @param list<PaymentRequirements> $accepts
     */
    public function build(
        ResourceInfo $resource,
        array $accepts,
        ?string $error = null,
        int $statusCode = Response::HTTP_PAYMENT_REQUIRED,
    ): JsonResponse {
        $body = [
            'x402Version' => self::X402_VERSION,
            'resource' => $resource->toArray(),
            'accepts' => array_map(
                static fn (PaymentRequirements $requirements): array => $requirements->toArray(),
                $accepts,
            ),
            'extensions' => new \stdClass(),
        ];

        if ($error !== null) {
            $body['error'] = $error;
        }

        $response = new JsonResponse($body, $statusCode);
        $response->headers->set(
            PaymentSubscriber::PAYMENT_REQUIRED_HEADER,
            base64_encode(json_encode($body, \JSON_THROW_ON_ERROR)),
        );

        return $response;
    }
}
