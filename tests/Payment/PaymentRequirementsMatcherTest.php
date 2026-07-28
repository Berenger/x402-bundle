<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Payment;

use PHPUnit\Framework\TestCase;
use X402\Bundle\Exception\InvalidPaymentException;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\PaymentRequirementsMatcher;

final class PaymentRequirementsMatcherTest extends TestCase
{
    public function testMatchAcceptedReturnsMatchingRequirement(): void
    {
        $accepted = $this->requirement('1000', 'eip155:84532');
        $options = [
            $this->requirement('2000', 'eip155:1'),
            $accepted,
        ];

        $matched = PaymentRequirementsMatcher::matchAccepted($accepted, $options);

        self::assertSame('1000', $matched->amount);
        self::assertSame('eip155:84532', $matched->network);
    }

    public function testMatchAcceptedThrowsWhenNoOptionMatches(): void
    {
        $this->expectException(InvalidPaymentException::class);

        PaymentRequirementsMatcher::matchAccepted(
            $this->requirement('9999', 'eip155:84532'),
            [$this->requirement('1000', 'eip155:84532')],
        );
    }

    public function testDifferentTimeoutDoesNotMatch(): void
    {
        $accepted = new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 30,
        );

        self::assertFalse(self::invokeMatch($accepted, $this->requirement('1000', 'eip155:84532')));
    }

    public function testDifferentExtraDoesNotMatch(): void
    {
        $accepted = new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
            extra: ['name' => 'OtherToken'],
        );

        $expected = new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
            extra: ['name' => 'USDC'],
        );

        self::assertFalse(PaymentRequirementsMatcher::matches($accepted, $expected));
    }

    private static function invokeMatch(PaymentRequirements $accepted, PaymentRequirements $expected): bool
    {
        return PaymentRequirementsMatcher::matches($accepted, $expected);
    }

    private function requirement(string $amount, string $network): PaymentRequirements
    {
        return new PaymentRequirements(
            scheme: 'exact',
            network: $network,
            asset: '0xUSDC',
            amount: $amount,
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
        );
    }
}
