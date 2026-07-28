<?php

declare(strict_types=1);

namespace X402\Bundle\Event;

use Symfony\Contracts\EventDispatcher\Event;
use X402\Bundle\Payment\PaymentPayload;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\SettleResult;

final class PaymentSettledEvent extends Event
{
    public function __construct(
        public readonly PaymentPayload $payload,
        public readonly PaymentRequirements $requirements,
        public readonly SettleResult $settlement,
    ) {
    }
}
