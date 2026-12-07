<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Lens\Bundle\LpmBundle\Lpm;
use Symfony\Contracts\HttpClient\HttpClientInterface;

return static function (ContainerConfigurator $container): void {
    $container->services()
        ->set('lens_lpm.http_client', HttpClientInterface::class)
            ->factory([service(HttpClientInterface::class), 'withOptions'])
            ->args([abstract_arg('options')])

        ->set(Lpm::class)
            ->args([service('lens_lpm.http_client'), abstract_arg('root'), abstract_arg('token')]);
};
