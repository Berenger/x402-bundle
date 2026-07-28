<?php

declare(strict_types=1);

namespace X402\Bundle\Replay;

interface ReplayGuardInterface
{
    /**
     * Atomically reserves the identifier.
     *
     * Returns true if the identifier was free and is now claimed by the caller,
     * or false if it has already been used (replay attempt). The check and the
     * reservation MUST be performed atomically to prevent double-spend windows.
     */
    public function claim(string $id): bool;

    /**
     * Releases a previously claimed identifier.
     *
     * Used to roll back a claim when payment verification or settlement
     * ultimately fails, so a legitimate client can retry with the same payment.
     */
    public function release(string $id): void;
}
