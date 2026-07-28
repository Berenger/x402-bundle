<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Payment;

use PHPUnit\Framework\TestCase;
use X402\Bundle\Exception\InvalidPaymentException;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;

final class PaymentPayloadTest extends TestCase
{
    public function testFromHeader(): void
    {
        $header = $this->encodeHeader([
            'nonce' => 'abc-123',
        ]);

        $payload = PaymentPayload::fromHeader($header);

        self::assertSame(2, $payload->x402Version);
        self::assertSame('exact', $payload->accepted->scheme);
        self::assertSame('eip155:84532', $payload->accepted->network);
        self::assertSame('abc-123', $payload->replayId());
    }

    public function testReplayIdFromAuthorizationNonce(): void
    {
        $payload = new PaymentPayload(
            x402Version: 2,
            accepted: $this->createRequirements(),
            payload: [
                'authorization' => ['nonce' => 'nonce-xyz'],
            ],
            raw: 'raw',
        );

        self::assertSame('nonce-xyz', $payload->replayId());
    }

    public function testReplayIdFromSignature(): void
    {
        $payload = new PaymentPayload(
            x402Version: 2,
            accepted: $this->createRequirements(),
            payload: ['signature' => 'sig-xyz'],
            raw: 'raw',
        );

        self::assertSame('sig-xyz', $payload->replayId());
    }

    public function testReplayIdFallsBackToRawHashWhenNoExplicitIdentifier(): void
    {
        $payload = new PaymentPayload(
            x402Version: 2,
            accepted: $this->createRequirements(),
            payload: ['amount' => '1000'],
            raw: 'raw-header',
        );

        $expected = 'raw_' . hash('sha256', 'raw-header');
        self::assertSame($expected, $payload->replayId());

        $identical = new PaymentPayload(
            x402Version: 2,
            accepted: $this->createRequirements(),
            payload: ['amount' => '1000'],
            raw: 'raw-header',
        );
        self::assertSame(
            $payload->replayId(),
            $identical->replayId(),
            'Identical payloads must yield the same replay id.',
        );
    }

    public function testRejectsV1Payload(): void
    {
        $header = base64_encode(json_encode([
            'x402Version' => 1,
            'accepted' => [
                'scheme' => 'exact',
                'network' => 'eip155:84532',
                'amount' => '1000',
                'asset' => '0xUSDC',
                'payTo' => '0xRecipient',
                'maxTimeoutSeconds' => 60,
            ],
            'payload' => ['authorization' => ['nonce' => 'abc']],
        ], \JSON_THROW_ON_ERROR));

        $this->expectException(InvalidPaymentException::class);
        $this->expectExceptionMessage('Unsupported x402 version');

        PaymentPayload::fromHeader($header);
    }

    public function testInvalidHeaderThrows(): void
    {
        $this->expectException(InvalidPaymentException::class);

        PaymentPayload::fromHeader('!!!');
    }

    public function testRejectsNonScalarAcceptedFields(): void
    {
        $header = base64_encode(json_encode([
            'x402Version' => 2,
            'accepted' => [
                'scheme' => ['exact'],
                'network' => 'eip155:84532',
                'amount' => '1000',
                'asset' => '0xUSDC',
                'payTo' => '0xRecipient',
                'maxTimeoutSeconds' => 60,
            ],
            'payload' => ['nonce' => 'abc'],
        ], \JSON_THROW_ON_ERROR));

        $this->expectException(InvalidPaymentException::class);
        $this->expectExceptionMessage('accepted.scheme must be a scalar');

        PaymentPayload::fromHeader($header);
    }

    /**
     * @param array<string, mixed> $payloadData
     */
    private function encodeHeader(array $payloadData): string
    {
        $data = [
            'x402Version' => 2,
            'accepted' => [
                'scheme' => 'exact',
                'network' => 'eip155:84532',
                'amount' => '1000',
                'asset' => '0xUSDC',
                'payTo' => '0xRecipient',
                'maxTimeoutSeconds' => 60,
            ],
            'payload' => $payloadData,
        ];

        return base64_encode(json_encode($data, \JSON_THROW_ON_ERROR));
    }

    private function createRequirements(): PaymentRequirements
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
