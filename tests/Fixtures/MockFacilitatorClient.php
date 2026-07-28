<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Fixtures;

use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Facilitator\FacilitatorClientInterface;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\SettleResult;
use X402\Bundle\Payment\VerifyResult;

final class MockFacilitatorClient implements FacilitatorClientInterface
{
    public ?VerifyResult $verifyResult = null;
    public ?SettleResult $settleResult = null;
    public bool $throwOnVerify = false;
    public bool $throwOnSettle = false;
    public int $verifyCallCount = 0;
    public int $settleCallCount = 0;
    public ?PaymentPayload $lastVerifyPayload = null;
    public ?PaymentRequirements $lastVerifyRequirements = null;

    public function verify(PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): VerifyResult
    {
        ++$this->verifyCallCount;
        $this->lastVerifyPayload = $paymentPayload;
        $this->lastVerifyRequirements = $paymentRequirements;

        if ($this->throwOnVerify) {
            throw new FacilitatorException('Facilitator unreachable.');
        }

        return $this->verifyResult ?? new VerifyResult(isValid: true, payer: '0xPayer');
    }

    public function settle(PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): SettleResult
    {
        ++$this->settleCallCount;

        if ($this->throwOnSettle) {
            throw new FacilitatorException('Facilitator unreachable.');
        }

        return $this->settleResult ?? new SettleResult(
            success: true,
            transaction: '0xabc',
            network: 'eip155:84532',
            payer: '0xPayer',
        );
    }
}
