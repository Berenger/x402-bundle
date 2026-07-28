<?php

declare(strict_types=1);

namespace X402\Bundle\Facilitator;

use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\SettleResult;
use X402\Bundle\Payment\VerifyResult;

interface FacilitatorClientInterface
{
    public function verify(PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): VerifyResult;

    public function settle(PaymentPayload $paymentPayload, PaymentRequirements $paymentRequirements): SettleResult;
}
