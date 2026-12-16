<?php

declare(strict_types=1);

namespace AppTest\Service\Aws;

use App\Service\Aws\SdkFactory;
use Aws\MockHandler as AwsMockHandler;
use Aws\Result;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;

#[CoversClass(SdkFactory::class)]
class SdkFactoryTest extends TestCase
{
    private const AWS_CONFIG = [
        'region'      => 'eu-west-1',
        'version'     => 'latest',
        'credentials' => false,
    ];

    #[Test]
    public function it_should_send_aws_requests_through_the_shared_guzzle_client(): void
    {
        $guzzleHandler = new MockHandler([new Response(200, [], '{}')]);

        $sdk = (new SdkFactory())($this->container(
            ['aws' => self::AWS_CONFIG],
            new Client(['handler' => $guzzleHandler]),
        ));

        $sdk->createDynamoDb()->getItem(['TableName' => 'table', 'Key' => ['Id' => ['S' => 'id']]]);

        $this->assertSame('dynamodb.eu-west-1.amazonaws.com', $guzzleHandler->getLastRequest()?->getUri()->getHost());
    }

    #[Test]
    public function it_should_not_replace_a_configured_aws_handler(): void
    {
        $awsHandler    = new AwsMockHandler([new Result([])]);
        $guzzleHandler = new MockHandler();

        $sdk = (new SdkFactory())($this->container(
            ['aws' => self::AWS_CONFIG + ['handler' => $awsHandler]],
            new Client(['handler' => $guzzleHandler]),
        ));

        $sdk->createDynamoDb()->getItem(['TableName' => 'table', 'Key' => ['Id' => ['S' => 'id']]]);

        $this->assertCount(0, $awsHandler);
        $this->assertNull($guzzleHandler->getLastRequest());
    }

    #[Test]
    public function it_must_have_aws_configuration(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Missing aws configuration');

        (new SdkFactory())($this->container([], $this->createStub(ClientInterface::class)));
    }

    private function container(array $config, ClientInterface $client): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container
            ->method('get')
            ->willReturnMap([
                [
                    'config',
                    $config,
                ],
                [
                    ClientInterface::class,
                    $client,
                ],
            ]);

        return $container;
    }
}
