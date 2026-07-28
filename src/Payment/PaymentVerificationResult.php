<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

final readonly class PaymentVerificationResult
{
    public function __construct(
        public bool $verified,
        public ?string $payer = null,
        public ?SettleResult $settlement = null,
    ) {
    }
}
