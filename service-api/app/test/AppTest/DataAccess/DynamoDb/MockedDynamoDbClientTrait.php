<?php

declare(strict_types=1);

namespace AppTest\DataAccess\DynamoDb;

use Aws\DynamoDb\DynamoDbClient;
use Aws\MockHandler;

/**
 * Creates a real DynamoDb client whose responses come from an AWS MockHandler. Unlike a mocked client this
 * supports the asynchronous (magic) methods of the client.
 */
trait MockedDynamoDbClientTrait
{
    private function createMockedDynamoDbClient(MockHandler $handler): DynamoDbClient
    {
        return new DynamoDbClient([
            'region'      => 'eu-west-1',
            'version'     => 'latest',
            'credentials' => false,
            'handler'     => $handler,
        ]);
    }
}
