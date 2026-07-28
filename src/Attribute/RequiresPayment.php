<?php

declare(strict_types=1);

namespace X402\Bundle\Attribute;

use X402\Bundle\Payment\SettleMode;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class RequiresPayment
{
    public function __construct(
        public ?string $amount = null,
        public ?string $asset = null,
        public ?string $network = null,
        public ?string $payTo = null,
        public ?string $description = null,
        public ?SettleMode $settle = null,
        public ?int $maxTimeoutSeconds = null,
        public ?string $assetName = null,
        public ?string $assetVersion = null,
        public ?string $mimeType = null,
    ) {
    }
}
