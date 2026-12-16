<?php

declare(strict_types=1);

namespace App\Service\Aws;

use Aws\Handler\Guzzle\GuzzleHandler;
use Aws\Sdk;
use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Builds a configured instance of the AWS Sdk.
 *
 * Typically this shouldn't be used directly. See SecretsManagerFactory.php for an example of
 * how to create a client for a specific service.
 */
class SdkFactory
{
    public function __invoke(ContainerInterface $container): Sdk
    {
        $config = $container->get('config');

        if (!isset($config['aws'])) {
            throw new RuntimeException('Missing aws configuration');
        }

        $awsConfig = $config['aws'];

        // Send AWS requests through the same Guzzle client as our other HTTP requests. Waiting on a promise
        // only progresses the transfers of the handler that created it, so sharing one lets DynamoDB requests
        // run concurrently with LPA lookups.
        $client = $container->get(ClientInterface::class);
        if (
            $client instanceof GuzzleClientInterface
            && !isset($awsConfig['handler'])
            && !isset($awsConfig['http_handler'])
        ) {
            $awsConfig['http_handler'] = new GuzzleHandler($client);
        }

        return new Sdk($awsConfig);
    }
}
