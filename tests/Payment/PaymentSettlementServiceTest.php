<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Payment;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use X402\Bundle\Payment\PaymentContext;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\PaymentSettlementService;
use X402\Bundle\Payment\PaymentVerifier;
use X402\Bundle\Payment\ResourceInfo;
use X402\Bundle\Payment\SettleResult;
use X402\Bundle\Exception\PaymentSettlementFailedException;
use X402\Bundle\Tests\Fixtures\MockFacilitatorClient;
use X402\Bundle\Tests\Fixtures\MockReplayGuard;

final class PaymentSettlementServiceTest extends TestCase
{
    public function testSettlementFailureReleasesManualReplayClaim(): void
    {
        $facilitator = new MockFacilitatorClient();
        $facilitator->settleResult = new SettleResult(
            success: false,
            transaction: '',
            network: 'eip155:84532',
            errorReason: 'Rejected',
        );
        $replayGuard = new MockReplayGuard();
        $replayGuard->claim('manual-replay');

        $context = $this->context('manual-replay');
        $service = new PaymentSettlementService(
            new PaymentVerifier($facilitator, new NullLogger()),
            $replayGuard,
            new EventDispatcher(),
            new NullLogger(),
        );

        $this->expectException(PaymentSettlementFailedException::class);
        try {
            $service->settle($context);
        } finally {
            self::assertTrue($replayGuard->claim('manual-replay'));
        }
    }

    private function context(string $replayId): PaymentContext
    {
        $payload = PaymentPayload::fromHeader(base64_encode(json_encode([
            'x402Version' => 2,
            'accepted' => [
                'scheme' => 'exact',
                'network' => 'eip155:84532',
                'amount' => '1000',
                'asset' => '0xUSDC',
                'payTo' => '0xRecipient',
                'maxTimeoutSeconds' => 60,
            ],
            'payload' => ['nonce' => $replayId],
        ], \JSON_THROW_ON_ERROR)));

        return new PaymentContext(
            $payload,
            new PaymentRequirements('exact', 'eip155:84532', '0xUSDC', '1000', '0xRecipient', 60),
            new ResourceInfo('https://example.com/resource'),
            $replayId,
        );
    }
}
