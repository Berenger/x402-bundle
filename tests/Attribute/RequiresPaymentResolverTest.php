<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Attribute;

use PHPUnit\Framework\TestCase;
use X402\Bundle\Attribute\RequiresPayment;
use X402\Bundle\Attribute\RequiresPaymentResolver;
use X402\Bundle\Payment\SettleMode;
use X402\Bundle\Tests\Fixtures\ClassLevelTestController;
use X402\Bundle\Tests\Fixtures\TestController;

final class RequiresPaymentResolverTest extends TestCase
{
    public function testMethodOverridesClassFieldByField(): void
    {
        $reflection = new \ReflectionMethod(ClassLevelTestController::class, 'overriddenAmountAction');
        $attributes = RequiresPaymentResolver::resolve($reflection);

        self::assertCount(1, $attributes);
        self::assertSame('2500', $attributes[0]->amount);
        self::assertSame('Class-level protection', $attributes[0]->description);
    }

    public function testClassAttributesUsedWhenMethodHasNone(): void
    {
        $reflection = new \ReflectionMethod(ClassLevelTestController::class, 'classProtectedAction');
        $attributes = RequiresPaymentResolver::resolve($reflection);

        self::assertCount(1, $attributes);
        self::assertSame('1500', $attributes[0]->amount);
    }

    public function testMultipleMethodAttributesAreReturned(): void
    {
        $reflection = new \ReflectionMethod(TestController::class, 'multiAcceptAction');
        $attributes = RequiresPaymentResolver::resolve($reflection);

        self::assertCount(2, $attributes);
        self::assertSame('1000', $attributes[0]->amount);
        self::assertSame('2000', $attributes[1]->amount);
    }

    public function testMergePrefersMethodValues(): void
    {
        $class = new RequiresPayment(amount: '100', network: 'eip155:1', settle: SettleMode::Manual);
        $method = new RequiresPayment(amount: '200');

        $merged = RequiresPaymentResolver::merge($class, $method);

        self::assertSame('200', $merged->amount);
        self::assertSame('eip155:1', $merged->network);
        self::assertSame(SettleMode::Manual, $merged->settle);
    }
}
