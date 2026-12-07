<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()
        ->children()
            ->scalarNode('root')->defaultValue('https://lpm.lensmedia.nl/api/v1/')->end()
            ->scalarNode('token')->isRequired()->cannotBeEmpty()->end()
            ->floatNode('timeout')->defaultValue(10)->end()
            ->floatNode('max_duration')->defaultValue(300)->end()
        ->end();
};
