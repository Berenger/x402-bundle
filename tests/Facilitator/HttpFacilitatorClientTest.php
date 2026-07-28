<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Facilitator;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Facilitator\HttpFacilitatorClient;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;

final class HttpFacilitatorClientTest extends TestCase
{
    public function testVerifyMapsSuccessfulResponse(): void
    {
        $client = new HttpFacilitatorClient(
            new MockHttpClient([
                new MockResponse(json_encode([
                    'isValid' => true,
                    'payer' => '0xPayer',
                ], \JSON_THROW_ON_ERROR)),
            ]),
            'https://facilitator.example.com',
            5.0,
        );

        $result = $client->verify($this->payload(), $this->requirements());

        self::assertTrue($result->isValid);
        self::assertSame('0xPayer', $result->payer);
    }

    public function testSettleMapsSuccessfulResponse(): void
    {
        $client = new HttpFacilitatorClient(
            new MockHttpClient([
                new MockResponse(json_encode([
                    'success' => true,
                    'transaction' => '0xabc',
                    'network' => 'eip155:84532',
                    'payer' => '0xPayer',
                    'amount' => '1000',
                ], \JSON_THROW_ON_ERROR)),
            ]),
            'https://facilitator.example.com/',
            5.0,
        );

        $result = $client->settle($this->payload(), $this->requirements());

        self::assertTrue($result->success);
        self::assertSame('0xabc', $result->transaction);
        self::assertSame('0xPayer', $result->payer);
    }

    public function testNonSuccessfulStatusThrowsFacilitatorException(): void
    {
        $client = new HttpFacilitatorClient(
            new MockHttpClient([
                new MockResponse('error', ['http_code' => 500]),
            ]),
            'https://facilitator.example.com',
            5.0,
        );

        $this->expectException(FacilitatorException::class);
        $this->expectExceptionMessage('Facilitator verify returned HTTP 500.');

        $client->verify($this->payload(), $this->requirements());
    }

    public function testTransportFailureThrowsFacilitatorException(): void
    {
        $client = new HttpFacilitatorClient(
            new MockHttpClient([
                new MockResponse('', ['error' => 'connection reset']),
            ]),
            'https://facilitator.example.com',
            5.0,
        );

        $this->expectException(FacilitatorException::class);
        $this->expectExceptionMessage('Failed to reach facilitator');

        $client->verify($this->payload(), $this->requirements());
    }

    private function payload(): PaymentPayload
    {
        return new PaymentPayload(
            x402Version: 2,
            accepted: $this->requirements(),
            payload: ['authorization' => ['nonce' => 'nonce-1']],
            raw: 'raw',
        );
    }

    private function requirements(): PaymentRequirements
    {
        return new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
        );
    }
}
