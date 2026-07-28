<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use X402\Bundle\DependencyInjection\X402Extension;
use X402\Bundle\X402Bundle;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Facilitator\FacilitatorClientInterface;
use X402\Bundle\Facilitator\HttpFacilitatorClient;
use X402\Bundle\Payment\SettleMode;
use X402\Bundle\Payment\PaymentSettlementService;
use X402\Bundle\Replay\CacheReplayGuard;
use X402\Bundle\Replay\ReplayGuardInterface;

final class X402ExtensionTest extends TestCase
{
    public function testLoadsServicesAndParameters(): void
    {
        $container = new ContainerBuilder();
        $container->register('cache.app', \stdClass::class);

        $extension = new X402Extension();
        $extension->load([[
            'facilitator_url' => 'https://facilitator.example.com',
            'pay_to' => '0xRecipient',
            'network' => 'eip155:84532',
            'asset' => '0xUSDC',
            'default_amount' => '1000',
            'settle' => 'before',
            'replay' => [
                'cache_pool' => 'cache.app',
            ],
        ]], $container);

        self::assertSame('https://facilitator.example.com', $container->getParameter('x402.facilitator_url'));
        self::assertTrue($container->hasDefinition(PaymentSubscriber::class));
        self::assertTrue($container->hasDefinition(PaymentSettlementService::class));
        self::assertTrue($container->hasDefinition(HttpFacilitatorClient::class));
        self::assertTrue($container->hasAlias(FacilitatorClientInterface::class));
        self::assertTrue($container->hasAlias(ReplayGuardInterface::class));

        $subscriber = $container->getDefinition(PaymentSubscriber::class);
        self::assertSame(SettleMode::Before, $subscriber->getArgument('$settleMode'));

        $replayGuard = $container->getDefinition(CacheReplayGuard::class);
        self::assertSame('cache.app', (string) $replayGuard->getArgument('$cache'));

        $container->compile();
    }

    public function testMissingFacilitatorUrlFailsWhenUsingDefaultClient(): void
    {
        $container = new ContainerBuilder();
        $container->register('cache.app', \stdClass::class);

        (new X402Bundle())->build($container);

        $extension = new X402Extension();
        $extension->load([[
            'pay_to' => '0xRecipient',
        ]], $container);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('x402.facilitator_url');

        $container->compile();
    }
}
