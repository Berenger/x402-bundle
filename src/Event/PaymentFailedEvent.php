<?php

declare(strict_types=1);

namespace X402\Bundle\Event;

use Symfony\Contracts\EventDispatcher\Event;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\ResourceInfo;

final class PaymentFailedEvent extends Event
{
    public function __construct(
        public readonly ResourceInfo $resource,
        /** @var list<PaymentRequirements> */
        public readonly array $requirements,
        public readonly string $reason,
        public readonly int $statusCode,
    ) {
    }
}
