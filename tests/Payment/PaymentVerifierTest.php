<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Payment;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Exception\PaymentSettlementFailedException;
use X402\Bundle\Exception\PaymentVerificationFailedException;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\PaymentVerifier;
use X402\Bundle\Payment\SettleResult;
use X402\Bundle\Payment\VerifyResult;
use X402\Bundle\Tests\Fixtures\MockFacilitatorClient;

final class PaymentVerifierTest extends TestCase
{
    private MockFacilitatorClient $facilitator;
    private PaymentVerifier $verifier;
    private PaymentPayload $payload;
    private PaymentRequirements $requirements;

    protected function setUp(): void
    {
        $this->facilitator = new MockFacilitatorClient();
        $this->verifier = new PaymentVerifier($this->facilitator, new NullLogger());

        $this->requirements = new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
        );

        $this->payload = new PaymentPayload(
            x402Version: 2,
            accepted: $this->requirements,
            payload: ['authorization' => ['nonce' => 'test-nonce']],
            raw: 'raw',
        );
    }

    public function testVerifySuccess(): void
    {
        $this->facilitator->verifyResult = new VerifyResult(isValid: true, payer: '0xPayer');

        $result = $this->verifier->verify($this->payload, $this->requirements);

        self::assertTrue($result->verified);
        self::assertSame('0xPayer', $result->payer);
        self::assertNull($result->settlement);
        self::assertSame(1, $this->facilitator->verifyCallCount);
        self::assertSame(0, $this->facilitator->settleCallCount);
    }

    public function testVerifyFailure(): void
    {
        $this->facilitator->verifyResult = new VerifyResult(isValid: false, invalidReason: 'Insufficient funds');

        $this->expectException(PaymentVerificationFailedException::class);
        $this->expectExceptionMessage('Insufficient funds');

        $this->verifier->verify($this->payload, $this->requirements);
    }

    public function testSettleSuccess(): void
    {
        $this->facilitator->settleResult = new SettleResult(
            success: true,
            transaction: '0xtx',
            network: 'eip155:84532',
            payer: '0xPayer',
        );

        $settlement = $this->verifier->settle($this->payload, $this->requirements);

        self::assertTrue($settlement->success);
        self::assertSame('0xtx', $settlement->transaction);
        self::assertSame(0, $this->facilitator->verifyCallCount);
        self::assertSame(1, $this->facilitator->settleCallCount);
    }

    public function testSettleFailure(): void
    {
        $this->facilitator->settleResult = new SettleResult(
            success: false,
            transaction: '',
            network: 'eip155:84532',
            errorReason: 'Settlement rejected',
        );

        $this->expectException(PaymentSettlementFailedException::class);
        $this->expectExceptionMessage('Settlement rejected');

        $this->verifier->settle($this->payload, $this->requirements);
    }

    public function testFacilitatorVerifyNetworkError(): void
    {
        $this->facilitator->throwOnVerify = true;

        $this->expectException(FacilitatorException::class);

        $this->verifier->verify($this->payload, $this->requirements);
    }

    public function testFacilitatorSettleNetworkError(): void
    {
        $this->facilitator->throwOnSettle = true;

        $this->expectException(FacilitatorException::class);

        $this->verifier->settle($this->payload, $this->requirements);
    }
}
