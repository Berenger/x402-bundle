<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Fixtures;

use X402\Bundle\Replay\ReplayGuardInterface;

final class MockReplayGuard implements ReplayGuardInterface
{
    /** @var array<string, true> */
    private array $seen = [];

    public function claim(string $id): bool
    {
        if (isset($this->seen[$id])) {
            return false;
        }

        $this->seen[$id] = true;

        return true;
    }

    public function release(string $id): void
    {
        unset($this->seen[$id]);
    }
}
