<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

final readonly class ResourceInfo
{
    public function __construct(
        public string $url,
        public ?string $description = null,
        public ?string $mimeType = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'url' => $this->url,
            'description' => $this->description,
            'mimeType' => $this->mimeType,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
