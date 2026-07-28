<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Replay;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use X402\Bundle\Replay\CacheReplayGuard;

final class CacheReplayGuardTest extends TestCase
{
    public function testClaimSucceedsOnceThenDetectsReplay(): void
    {
        $guard = $this->createGuard();

        self::assertTrue($guard->claim('nonce-123'));
        self::assertFalse($guard->claim('nonce-123'));
        self::assertTrue($guard->claim('nonce-456'));
    }

    public function testReleaseAllowsClaimingAgain(): void
    {
        $guard = $this->createGuard();

        self::assertTrue($guard->claim('nonce-123'));

        $guard->release('nonce-123');

        self::assertTrue($guard->claim('nonce-123'));
    }

    private function createGuard(): CacheReplayGuard
    {
        return new CacheReplayGuard(
            new ArrayAdapter(),
            new LockFactory(new InMemoryStore()),
            300,
        );
    }
}
