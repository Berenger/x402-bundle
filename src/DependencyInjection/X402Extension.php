<?php

declare(strict_types=1);

namespace X402\Bundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Payment\SettleMode;
use X402\Bundle\Replay\CacheReplayGuard;

final class X402Extension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.php');

        $container->setParameter('x402.facilitator_url', $config['facilitator_url']);
        $container->setParameter('x402.pay_to', $config['pay_to']);
        $container->setParameter('x402.network', $config['network']);
        $container->setParameter('x402.asset', $config['asset']);
        $container->setParameter('x402.default_amount', $config['default_amount']);
        $container->setParameter('x402.timeout', $config['timeout']);
        $container->setParameter('x402.replay_cache_ttl', $config['replay_cache_ttl']);
        $container->setParameter('x402.max_timeout_seconds', $config['max_timeout_seconds']);
        $container->setParameter('x402.asset_name', $config['asset_name']);
        $container->setParameter('x402.asset_version', $config['asset_version']);
        if ($config['replay']['lock_store'] !== null) {
            $container->setAlias('x402.replay.lock_store', $config['replay']['lock_store']);
        }

        $container->getDefinition(CacheReplayGuard::class)
            ->setArgument('$cache', new Reference($config['replay']['cache_pool']));

        $container->getDefinition(PaymentSubscriber::class)
            ->setArgument('$settleMode', SettleMode::from($config['settle']));
    }

    public function getAlias(): string
    {
        return 'x402';
    }
}
