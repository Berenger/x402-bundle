<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

/**
 * Per-request state required to settle a verified payment.
 *
 * In SettleMode::After it is consumed by the bundle during kernel.response.
 * In SettleMode::Manual it is exposed as a request attribute and must be
 * passed to PaymentSettlementService by the application.
 */
final readonly class PaymentContext
{
    public function __construct(
        public PaymentPayload $payload,
        public PaymentRequirements $requirements,
        public ResourceInfo $resource,
        public string $replayId,
        public bool $settleAutomatically = false,
    ) {
    }
}
