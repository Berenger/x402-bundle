<?php

declare(strict_types=1);

namespace X402\Bundle\ArgumentResolver;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use X402\Bundle\Attribute\CurrentPayment;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Payment\PaymentVerificationResult;

final class PaymentValueResolver implements ValueResolverInterface
{
    /**
     * @return iterable<PaymentVerificationResult>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== PaymentVerificationResult::class) {
            return [];
        }

        $attribute = $argument->getAttributes(CurrentPayment::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;

        if ($attribute === null) {
            return [];
        }

        $payment = $request->attributes->get(PaymentSubscriber::PAYMENT_ATTRIBUTE);

        if (!$payment instanceof PaymentVerificationResult) {
            return [];
        }

        yield $payment;
    }
}
