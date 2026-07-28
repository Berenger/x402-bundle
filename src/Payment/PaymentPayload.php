<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

use X402\Bundle\Exception\InvalidPaymentException;

final readonly class PaymentPayload
{
    public const int X402_VERSION = 2;

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public int $x402Version,
        public PaymentRequirements $accepted,
        public array $payload,
        public string $raw,
        public ?ResourceInfo $resource = null,
        public array $extensions = [],
    ) {
    }

    public static function fromHeader(string $headerValue): self
    {
        $decoded = base64_decode($headerValue, true);

        if ($decoded === false) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE header is not valid base64.');
        }

        try {
            $data = json_decode($decoded, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE header does not contain valid JSON.', 0, $e);
        }

        if (!\is_array($data)) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE header must decode to a JSON object.');
        }

        if (!isset($data['x402Version'], $data['accepted'], $data['payload'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE header is missing required fields.');
        }

        if ((int) $data['x402Version'] !== self::X402_VERSION) {
            throw new InvalidPaymentException(\sprintf(
                'Unsupported x402 version: expected %d, got %s.',
                self::X402_VERSION,
                $data['x402Version'],
            ));
        }

        if (!\is_array($data['accepted'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted field must be an object.');
        }

        if (!\is_array($data['payload'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE payload field must be an object.');
        }

        $accepted = self::parseAccepted($data['accepted']);

        $resource = null;
        if (isset($data['resource']) && \is_array($data['resource'])) {
            if (!isset($data['resource']['url']) || !\is_string($data['resource']['url'])) {
                throw new InvalidPaymentException('PAYMENT-SIGNATURE resource.url must be a string.');
            }

            $resource = new ResourceInfo(
                url: $data['resource']['url'],
                description: isset($data['resource']['description']) && \is_string($data['resource']['description'])
                    ? $data['resource']['description']
                    : null,
                mimeType: isset($data['resource']['mimeType']) && \is_string($data['resource']['mimeType'])
                    ? $data['resource']['mimeType']
                    : null,
            );
        }

        /** @var array<string, mixed> $payload */
        $payload = $data['payload'];

        /** @var array<string, mixed> $extensions */
        $extensions = isset($data['extensions']) && \is_array($data['extensions']) ? $data['extensions'] : [];

        return new self(
            x402Version: self::X402_VERSION,
            accepted: $accepted,
            payload: $payload,
            raw: $headerValue,
            resource: $resource,
            extensions: $extensions,
        );
    }

    /**
     * @param array<string, mixed> $accepted
     */
    private static function parseAccepted(array $accepted): PaymentRequirements
    {
        $required = ['scheme', 'network', 'amount', 'asset', 'payTo', 'maxTimeoutSeconds'];
        foreach ($required as $field) {
            if (!isset($accepted[$field])) {
                throw new InvalidPaymentException(\sprintf('PAYMENT-SIGNATURE accepted.%s is required.', $field));
            }
        }

        if (!\is_scalar($accepted['scheme'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted.scheme must be a scalar.');
        }

        if (!\is_scalar($accepted['network'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted.network must be a scalar.');
        }

        if (!\is_scalar($accepted['asset'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted.asset must be a scalar.');
        }

        if (!\is_scalar($accepted['amount'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted.amount must be a scalar.');
        }

        if (!\is_scalar($accepted['payTo'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted.payTo must be a scalar.');
        }

        if (!\is_int($accepted['maxTimeoutSeconds']) && !\is_string($accepted['maxTimeoutSeconds'])) {
            throw new InvalidPaymentException('PAYMENT-SIGNATURE accepted.maxTimeoutSeconds must be an integer.');
        }

        /** @var array<string, mixed> $extra */
        $extra = isset($accepted['extra']) && \is_array($accepted['extra']) ? $accepted['extra'] : [];

        return new PaymentRequirements(
            scheme: (string) $accepted['scheme'],
            network: (string) $accepted['network'],
            asset: (string) $accepted['asset'],
            amount: (string) $accepted['amount'],
            payTo: (string) $accepted['payTo'],
            maxTimeoutSeconds: (int) $accepted['maxTimeoutSeconds'],
            extra: $extra,
        );
    }

    /**
     * Returns a stable identifier used for replay protection.
     *
     * Prefers explicit, semantically meaningful x402 payload fields (authorization.nonce,
     * nonce, signature). When none is present, it falls back to a hash of the raw header.
     */
    public function replayId(): string
    {
        if (
            isset($this->payload['authorization'])
            && \is_array($this->payload['authorization'])
            && isset($this->payload['authorization']['nonce'])
            && \is_string($this->payload['authorization']['nonce'])
            && $this->payload['authorization']['nonce'] !== ''
        ) {
            return $this->payload['authorization']['nonce'];
        }

        if (isset($this->payload['nonce']) && \is_string($this->payload['nonce']) && $this->payload['nonce'] !== '') {
            return $this->payload['nonce'];
        }

        if (isset($this->payload['signature']) && \is_string($this->payload['signature']) && $this->payload['signature'] !== '') {
            return $this->payload['signature'];
        }

        return 'raw_' . hash('sha256', $this->raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'x402Version' => $this->x402Version,
            'accepted' => $this->accepted->toArray(),
            'payload' => $this->payload,
        ];

        if ($this->resource !== null) {
            $data['resource'] = $this->resource->toArray();
        }

        if ($this->extensions !== []) {
            $data['extensions'] = $this->extensions;
        }

        return $data;
    }
}
