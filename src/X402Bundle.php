<?php

declare(strict_types=1);

namespace X402\Bundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use X402\Bundle\DependencyInjection\Compiler\FacilitatorConfigurationPass;
use X402\Bundle\DependencyInjection\X402Extension;

final class X402Bundle extends Bundle
{
    public function getContainerExtension(): X402Extension
    {
        return new X402Extension();
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new FacilitatorConfigurationPass());
    }
}
