<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

use X402\Bundle\Exception\InvalidPaymentException;

final class PaymentRequirementsMatcher
{
    /**
     * @param list<PaymentRequirements> $serverRequirements
     */
    public static function matchAccepted(
        PaymentRequirements $accepted,
        array $serverRequirements,
    ): PaymentRequirements {
        foreach ($serverRequirements as $requirement) {
            if (self::matches($accepted, $requirement)) {
                return $requirement;
            }
        }

        throw new InvalidPaymentException('Payment accepted option does not match any server requirement.');
    }

    public static function matches(PaymentRequirements $accepted, PaymentRequirements $expected): bool
    {
        return $accepted->scheme === $expected->scheme
            && $accepted->network === $expected->network
            && $accepted->asset === $expected->asset
            && $accepted->amount === $expected->amount
            && $accepted->payTo === $expected->payTo
            && $accepted->maxTimeoutSeconds === $expected->maxTimeoutSeconds
            && self::normalizeExtra($accepted->extra) === self::normalizeExtra($expected->extra);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function normalizeExtra(array $extra): array
    {
        foreach ($extra as $key => $value) {
            if (\is_array($value)) {
                /** @var array<string, mixed> $value */
                $extra[$key] = self::normalizeExtra($value);
            }
        }

        ksort($extra);

        return $extra;
    }
}
