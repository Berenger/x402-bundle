<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Lock\Store\FlockStore;
use X402\Bundle\ArgumentResolver\PaymentValueResolver;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Facilitator\FacilitatorClientInterface;
use X402\Bundle\Facilitator\HttpFacilitatorClient;
use X402\Bundle\Payment\PaymentVerifier;
use X402\Bundle\Payment\PaymentSettlementService;
use X402\Bundle\Replay\CacheReplayGuard;
use X402\Bundle\Replay\ReplayGuardInterface;
use X402\Bundle\Response\PaymentRequiredResponseBuilder;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->set(PaymentVerifier::class);
    $services->set(PaymentSettlementService::class);
    $services->set(PaymentRequiredResponseBuilder::class);

    $services->set(HttpFacilitatorClient::class)
        ->args([
            '$facilitatorUrl' => '%x402.facilitator_url%',
            '$timeout' => '%x402.timeout%',
        ]);

    $services->alias(FacilitatorClientInterface::class, HttpFacilitatorClient::class);

    $services->set('x402.replay.lock_store', FlockStore::class);

    $services->set('x402.replay.lock_factory')
        ->class(\Symfony\Component\Lock\LockFactory::class)
        ->args([service('x402.replay.lock_store')]);

    $services->set(CacheReplayGuard::class)
        ->args([
            '$cache' => service('cache.app'),
            '$lockFactory' => service('x402.replay.lock_factory'),
            '$ttl' => '%x402.replay_cache_ttl%',
        ]);

    $services->alias(ReplayGuardInterface::class, CacheReplayGuard::class);

    $services->set(PaymentSubscriber::class)
        ->args([
            '$payTo' => '%x402.pay_to%',
            '$network' => '%x402.network%',
            '$asset' => '%x402.asset%',
            '$defaultAmount' => '%x402.default_amount%',
            '$maxTimeoutSeconds' => '%x402.max_timeout_seconds%',
            '$assetName' => '%x402.asset_name%',
            '$assetVersion' => '%x402.asset_version%',
        ]);

    $services->set(PaymentValueResolver::class)
        ->tag('controller.argument_value_resolver', ['priority' => 100]);
};
