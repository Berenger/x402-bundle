<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

final readonly class PaymentRequirements
{
    /**
     * @param array<string, mixed> $extra
     */
    public function __construct(
        public string $scheme,
        public string $network,
        public string $asset,
        public string $amount,
        public string $payTo,
        public int $maxTimeoutSeconds,
        public array $extra = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'scheme' => $this->scheme,
            'network' => $this->network,
            'amount' => $this->amount,
            'asset' => $this->asset,
            'payTo' => $this->payTo,
            'maxTimeoutSeconds' => $this->maxTimeoutSeconds,
        ];

        if ($this->extra !== []) {
            $data['extra'] = $this->extra;
        }

        return $data;
    }
}
