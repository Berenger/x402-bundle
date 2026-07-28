<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Fixtures;

use X402\Bundle\Attribute\RequiresPayment;

#[RequiresPayment(amount: '1500', description: 'Class-level protection')]
final class ClassLevelTestController
{
    public function classProtectedAction(): string
    {
        return 'class-protected';
    }

    #[RequiresPayment(amount: '2500')]
    public function overriddenAmountAction(): string
    {
        return 'overridden';
    }

    public function usesDefaultAmountAction(): string
    {
        return 'default-amount';
    }
}
