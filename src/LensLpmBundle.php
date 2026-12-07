<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class LensLpmBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param array{root: string, token: string, timeout: float, max_duration: float} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');

        $container->services()
            ->get('lens_lpm.http_client')
            ->arg(0, [
                'base_uri' => rtrim($config['root'], '/').'/',
                'headers' => ['Accept' => 'application/json'],
                'timeout' => $config['timeout'],
                'max_duration' => $config['max_duration'],
            ]);

        $container->services()
            ->get(Lpm::class)
            ->arg(1, $config['token']);
    }
}
