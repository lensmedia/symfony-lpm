<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Lens\Bundle\LpmBundle\LpmHttpClient;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

return static function (ContainerConfigurator $container) {
    $container->services()
        ->set(LpmHttpClient::class)
        ->args([
            service(HttpClientInterface::class),
            service(SerializerInterface::class),
            abstract_arg('options'),
        ]);
};
