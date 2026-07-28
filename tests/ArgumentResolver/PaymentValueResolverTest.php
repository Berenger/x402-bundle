<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\ArgumentResolver;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use X402\Bundle\ArgumentResolver\PaymentValueResolver;
use X402\Bundle\Attribute\CurrentPayment;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Payment\PaymentVerificationResult;

final class PaymentValueResolverTest extends TestCase
{
    public function testResolvesCurrentPayment(): void
    {
        $payment = new PaymentVerificationResult(verified: true, payer: '0xPayer');
        $request = Request::create('/api/premium');
        $request->attributes->set(PaymentSubscriber::PAYMENT_ATTRIBUTE, $payment);

        $resolver = new PaymentValueResolver();
        $argument = new ArgumentMetadata('payment', PaymentVerificationResult::class, false, false, null, false, [new CurrentPayment()]);

        $resolved = iterator_to_array($resolver->resolve($request, $argument));

        self::assertCount(1, $resolved);
        self::assertSame($payment, $resolved[0]);
    }

    public function testIgnoresArgumentsWithoutCurrentPaymentAttribute(): void
    {
        $request = Request::create('/api/premium');
        $argument = new ArgumentMetadata('payment', PaymentVerificationResult::class, false, false, null);

        $resolver = new PaymentValueResolver();

        self::assertSame([], iterator_to_array($resolver->resolve($request, $argument)));
    }
}
