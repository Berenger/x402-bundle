<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

enum SettleMode: string
{
    /**
     * Settle on-chain in kernel.controller, before the controller runs.
     * The payer is charged regardless of whether the resource is produced.
     */
    case Before = 'before';

    /**
     * Settle in kernel.response, only when the controller returned a successful (2xx)
     * response. This is the recommended, spec-aligned behaviour: verify gates access,
     * the resource is produced, then the payment is settled.
     */
    case After = 'after';

    /**
     * Only verify. Settlement is left entirely to the application.
     */
    case Manual = 'manual';
}
