<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Fixtures;

use X402\Bundle\Attribute\RequiresPayment;

final class TestController
{
    public function publicAction(): string
    {
        return 'public';
    }

    #[RequiresPayment(amount: '1000', description: 'Premium content')]
    public function protectedAction(): string
    {
        return 'protected';
    }

    #[RequiresPayment(amount: '1000', network: 'eip155:84532')]
    #[RequiresPayment(amount: '2000', network: 'eip155:1')]
    public function multiAcceptAction(): string
    {
        return 'multi';
    }
}
