<?php

declare(strict_types=1);

namespace X402\Bundle\Facilitator;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\SettleResult;
use X402\Bundle\Payment\VerifyResult;
use X402\Bundle\Response\PaymentRequiredResponseBuilder;

final readonly class HttpFacilitatorClient implements FacilitatorClientInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $facilitatorUrl,
        private float $timeout,
    ) {
    }

    public function verify(PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): VerifyResult
    {
        $response = $this->request('verify', $paymentPayload, $paymentRequirements);

        return new VerifyResult(
            isValid: (bool) ($response['isValid'] ?? false),
            invalidReason: isset($response['invalidReason']) ? (string) $response['invalidReason'] : null,
            payer: isset($response['payer']) ? (string) $response['payer'] : null,
        );
    }

    public function settle(PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): SettleResult
    {
        $response = $this->request('settle', $paymentPayload, $paymentRequirements);

        return new SettleResult(
            success: (bool) ($response['success'] ?? false),
            transaction: isset($response['transaction']) ? (string) $response['transaction'] : '',
            network: isset($response['network']) ? (string) $response['network'] : $paymentRequirements->network,
            errorReason: isset($response['errorReason']) ? (string) $response['errorReason'] : null,
            payer: isset($response['payer']) ? (string) $response['payer'] : null,
            amount: isset($response['amount']) ? (string) $response['amount'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $endpoint, PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): array
    {
        $url = rtrim($this->facilitatorUrl, '/') . '/' . $endpoint;

        try {
            $response = $this->httpClient->request('POST', $url, [
                'json' => [
                    'x402Version' => PaymentRequiredResponseBuilder::X402_VERSION,
                    'paymentPayload' => $paymentPayload->toArray(),
                    'paymentRequirements' => $paymentRequirements->toArray(),
                ],
                'timeout' => $this->timeout,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode < 200 || $statusCode >= 300) {
                throw new FacilitatorException(\sprintf(
                    'Facilitator %s returned HTTP %d.',
                    $endpoint,
                    $statusCode,
                ));
            }

            /** @var array<string, mixed> $data */
            $data = $response->toArray(false);

            return $data;
        } catch (TransportExceptionInterface $e) {
            throw new FacilitatorException(
                \sprintf('Failed to reach facilitator at %s: %s', $url, $e->getMessage()),
                0,
                $e,
            );
        } catch (\Throwable $e) {
            if ($e instanceof FacilitatorException) {
                throw $e;
            }

            throw new FacilitatorException(
                \sprintf('Unexpected error calling facilitator %s: %s', $endpoint, $e->getMessage()),
                0,
                $e,
            );
        }
    }
}
