<?php

declare(strict_types=1);

namespace App\Handler\HealthCheck\Factory;

use App\DataAccess\ApiGateway\RequestSignerFactory;
use App\Handler\HealthCheck\DependenciesHealthCheckHandler;
use App\Service\Email\EmailClient;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;

final class DependenciesHealthCheckHandlerFactory
{
    /**
     * @throws NotFoundExceptionInterface|ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): DependenciesHealthCheckHandler
    {
        $config = $container->get('config');

        return new DependenciesHealthCheckHandler(
            $container->get(ClientInterface::class),
            $container->get(RequestFactoryInterface::class),
            $container->get(RequestSignerFactory::class),
            fn (): EmailClient => $container->get(EmailClient::class),
            $container->get(LoggerInterface::class),
            $config['version'],
            $config['sirius_api']['endpoint'],
            $config['lpa_data_store_api']['endpoint'],
            $config['codes_api']['endpoint'],
            $config['iap_images_api']['endpoint'],
            $config['one_login']['discovery_url'],
        );
    }
}
