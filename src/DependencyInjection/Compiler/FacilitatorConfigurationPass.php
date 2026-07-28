<?php

declare(strict_types=1);

namespace X402\Bundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use X402\Bundle\Facilitator\FacilitatorClientInterface;
use X402\Bundle\Facilitator\HttpFacilitatorClient;

final class FacilitatorConfigurationPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasAlias(FacilitatorClientInterface::class)) {
            return;
        }

        $facilitatorId = (string) $container->getAlias(FacilitatorClientInterface::class);

        if ($facilitatorId !== HttpFacilitatorClient::class) {
            return;
        }

        $url = $container->getParameter('x402.facilitator_url');

        if (!\is_string($url) || $url === '') {
            throw new InvalidArgumentException(
                'The "x402.facilitator_url" configuration is required when using the default HttpFacilitatorClient. '
                . 'Provide a facilitator URL or replace X402\Bundle\Facilitator\FacilitatorClientInterface with a custom implementation.',
            );
        }
    }
}
