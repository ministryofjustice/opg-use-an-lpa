<?php

declare(strict_types=1);

namespace AppTest\Telemetry\Instrumentation;

use Aws\DynamoDb\DynamoDbClient;
use Aws\EventBridge\EventBridgeClient;
use Aws\Exception\AwsException;
use Aws\Handler\Guzzle\GuzzleHandler;
use Aws\MockHandler;
use Aws\Result;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler as GuzzleMockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TraceFlags;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\Contrib\Aws\Xray\Propagator;
use OpenTelemetry\SDK\Sdk;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Telemetry\Instrumentation\Aws;
use Telemetry\Instrumentation\Guzzle;

#[CoversClass(Aws::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AwsTest extends TestCase
{
    #[Test]
    public function it_attaches_the_active_client_trace_to_an_event(): void
    {
        $sdkScope = Sdk::builder()
            ->setTracerProvider(new TracerProvider())
            ->setPropagator(new Propagator())
            ->buildAndRegisterGlobal();

        Aws::register();

        $parentContext = Span::wrap(
            SpanContext::create(str_repeat('a', 32), str_repeat('b', 16), TraceFlags::SAMPLED),
        )->storeInContext(Context::getCurrent());
        $parentScope   = $parentContext->activate();
        $handler       = new MockHandler([new Result(['FailedEntryCount' => 0])]);
        $client        = new EventBridgeClient([
            'region'      => 'eu-west-1',
            'version'     => 'latest',
            'credentials' => false,
            'handler'     => $handler,
        ]);
        $entry         = [
            'Source'       => 'opg.poas.use',
            'DetailType'   => 'activation-key-requested',
            'Detail'       => '{"uid":"M-7890-0400-4000"}',
            'EventBusName' => 'test-bus',
        ];
        try {
            $client->putEvents(['Entries' => [$entry]]);

            $sentEntry = $handler->getLastCommand()['Entries'][0];
            $header    = $sentEntry['TraceHeader'];

            self::assertMatchesRegularExpression(
                '/^Root=1-aaaaaaaa-aaaaaaaaaaaaaaaaaaaaaaaa;Parent=[0-9a-f]{16};Sampled=1$/',
                $header,
            );
            self::assertStringNotContainsString('Parent=' . str_repeat('b', 16), $header);

            unset($sentEntry['TraceHeader']);
            self::assertSame($entry, $sentEntry);

            self::assertSame($parentContext, Context::getCurrent());
        } finally {
            $parentScope->detach();
            $sdkScope->detach();
        }
    }

    public static function operations(): array
    {
        return [
            'synchronous'  => [false],
            'asynchronous' => [true],
        ];
    }

    #[Test]
    #[DataProvider('operations')]
    public function it_traces_an_operation_once_for_its_whole_duration(bool $async): void
    {
        [
            $exporter,
            $sdkScope,
            $rootScope,
        ]       = $this->traceWithInstrumentation();
        $client = $this->dynamoDbClient(new Response(200, [], '{"Items":[],"Count":0}'));

        try {
            $async
                ? $client->queryAsync(['TableName' => 'test-table'])->wait()
                : $client->query(['TableName' => 'test-table']);
        } finally {
            $rootScope->detach();
            $sdkScope->detach();
        }

        $spans = $exporter->getSpans();

        self::assertCount(1, $spans, 'Guzzle spans for the SDK\'s HTTP calls should be suppressed');
        self::assertSame('dynamodb', $spans[0]->getName());
        self::assertSame('Query', $spans[0]->getAttributes()->get('rpc.method'));
        self::assertSame(['test-table'], $spans[0]->getAttributes()->get('aws.dynamodb.table_names'));
        self::assertSame(200, $spans[0]->getAttributes()->get(HttpAttributes::HTTP_RESPONSE_STATUS_CODE));
        self::assertSame(str_repeat('b', 16), $spans[0]->getParentSpanId());
    }

    #[Test]
    public function it_ends_an_asynchronous_operation_span_when_its_promise_settles(): void
    {
        [
            $exporter,
            $sdkScope,
            $rootScope,
        ]       = $this->traceWithInstrumentation();
        $client = $this->dynamoDbClient(new Response(200, [], '{"Items":[],"Count":0}'));

        try {
            $promise = $client->queryAsync(['TableName' => 'test-table']);

            self::assertSame([], $exporter->getSpans());

            $promise->wait();
        } finally {
            $rootScope->detach();
            $sdkScope->detach();
        }

        self::assertCount(1, $exporter->getSpans());
    }

    #[Test]
    public function it_records_a_failed_asynchronous_operation(): void
    {
        [
            $exporter,
            $sdkScope,
            $rootScope,
        ]       = $this->traceWithInstrumentation();
        $client = $this->dynamoDbClient(
            new Response(
                400,
                ['Content-Type' => 'application/x-amz-json-1.0'],
                '{"__type":"com.amazonaws.dynamodb.v20120810#ResourceNotFoundException","message":"Not found"}',
            ),
        );

        try {
            $client->queryAsync(['TableName' => 'test-table'])->wait();
            self::fail('Expected the operation to fail');
        } catch (AwsException) {
        } finally {
            $rootScope->detach();
            $sdkScope->detach();
        }

        $spans = $exporter->getSpans();

        self::assertCount(1, $spans);
        self::assertSame(StatusCode::STATUS_ERROR, $spans[0]->getStatus()->getCode());
        self::assertSame(400, $spans[0]->getAttributes()->get(HttpAttributes::HTTP_RESPONSE_STATUS_CODE));
        self::assertSame('exception', $spans[0]->getEvents()[0]->getName());
    }

    /**
     * Registers the AWS and Guzzle instrumentation, exporting to memory, within an active parent span
     *
     * @return array{InMemoryExporter, ScopeInterface, ScopeInterface}
     */
    private function traceWithInstrumentation(): array
    {
        $exporter = new InMemoryExporter();
        $sdkScope = Sdk::builder()
            ->setTracerProvider(new TracerProvider(new SimpleSpanProcessor($exporter)))
            ->buildAndRegisterGlobal();

        Aws::register();
        Guzzle::register();

        $rootScope = Span::wrap(
            SpanContext::create(str_repeat('a', 32), str_repeat('b', 16), TraceFlags::SAMPLED),
        )
            ->storeInContext(Context::getCurrent())
            ->activate();

        return [
            $exporter,
            $sdkScope,
            $rootScope,
        ];
    }

    /**
     * Creates a DynamoDB client that sends its HTTP requests through a mocked Guzzle client, as SdkFactory configures
     */
    private function dynamoDbClient(Response $response): DynamoDbClient
    {
        $guzzle = new Client(['handler' => HandlerStack::create(new GuzzleMockHandler([$response]))]);

        return new DynamoDbClient([
            'region'       => 'eu-west-1',
            'version'      => 'latest',
            'credentials'  => [
                'key'    => 'key',
                'secret' => 'secret',
            ],
            'retries'      => 0,
            'http_handler' => new GuzzleHandler($guzzle),
        ]);
    }
}
