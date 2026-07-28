<?php

declare(strict_types=1);

namespace X402\Bundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('x402');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('facilitator_url')
                    ->defaultNull()
                    ->info('Base URL of the x402 facilitator (required when using HttpFacilitatorClient)')
                ->end()
                ->scalarNode('pay_to')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('Default recipient address for payments')
                ->end()
                ->scalarNode('network')
                    ->defaultValue('eip155:84532')
                    ->cannotBeEmpty()
                    ->info('Default network identifier in CAIP-2 format (e.g. eip155:84532 for Base Sepolia)')
                ->end()
                ->scalarNode('asset')
                    ->defaultNull()
                    ->info('Default asset identifier (e.g. USDC contract address)')
                ->end()
                ->scalarNode('default_amount')
                    ->defaultNull()
                    ->info('Default payment amount as a string')
                ->end()
                ->enumNode('settle')
                    ->values(['before', 'after', 'manual'])
                    ->defaultValue('after')
                    ->info('When to settle: "after" a successful 2xx response (recommended), "before" the controller runs, or "manual" (verify only).')
                ->end()
                ->floatNode('timeout')
                    ->defaultValue(10.0)
                    ->min(0.1)
                    ->info('HTTP timeout in seconds for facilitator calls')
                ->end()
                ->integerNode('replay_cache_ttl')
                    ->defaultValue(300)
                    ->min(1)
                    ->info('TTL in seconds for replay protection cache entries')
                ->end()
                ->integerNode('max_timeout_seconds')
                    ->defaultValue(60)
                    ->min(1)
                    ->info('Maximum time allowed for payment completion (maxTimeoutSeconds)')
                ->end()
                ->scalarNode('asset_name')
                    ->defaultNull()
                    ->info('EIP-712 domain name of the token contract (exact scheme extra.name)')
                ->end()
                ->scalarNode('asset_version')
                    ->defaultNull()
                    ->info('EIP-712 domain version of the token contract (exact scheme extra.version)')
                ->end()
                ->arrayNode('replay')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cache_pool')
                            ->defaultValue('cache.app')
                            ->cannotBeEmpty()
                            ->info('Symfony cache pool service id used for replay protection')
                        ->end()
                        ->scalarNode('lock_store')
                            ->defaultNull()
                            ->info('Lock store service id for replay protection (defaults to FlockStore for single-server setups)')
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
