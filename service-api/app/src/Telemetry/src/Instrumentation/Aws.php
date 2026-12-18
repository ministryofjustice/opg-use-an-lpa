<?php

declare(strict_types=1);

namespace Telemetry\Instrumentation;

use Aws\AwsClient;
use Aws\CommandInterface;
use Aws\DynamoDb\DynamoDbClient;
use Aws\EventBridge\EventBridgeClient;
use Aws\Exception\AwsException;
use Aws\ResultInterface;
use GuzzleHttp\Promise\PromiseInterface;
use OpenTelemetry\API\Instrumentation\CachedInstrumentation;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\ContextInterface;
use OpenTelemetry\Contrib\Aws\Xray\Propagator;
use OpenTelemetry\SDK\Sdk;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use Psr\Http\Message\RequestInterface;
use Telemetry\Suppression;
use Throwable;

use function OpenTelemetry\Instrumentation\hook;

/**
 * Creates a client span for every AWS SDK operation and propagates it in EventBridge event entries.
 *
 * Both synchronous and asynchronous operations pass through AwsClient::executeAsync(). The span ends when the
 * operation's promise settles, and HTTP calls made by the SDK on its behalf (which may happen later, whilst the
 * promise is being waited on) run within its context so that they are not traced twice.
 */
final class Aws
{
    public const string NAME = 'aws';

    private const string SIGN_MIDDLEWARE    = 'otel-aws-sign-context';
    private const string ATTEMPT_MIDDLEWARE = 'otel-aws-attempt-context';

    private static CachedInstrumentation $instrumentation;

    public static function register(): void
    {
        if (Sdk::isInstrumentationDisabled(self::NAME)) {
            return;
        }

        self::$instrumentation = new CachedInstrumentation(
            'uk.gov.opg.use-an-lpa.aws',
            null,
            'https://opentelemetry.io/schemas/1.38.0',
        );

        hook(AwsClient::class, 'executeAsync', pre: self::pre(...), post: self::post(...));
    }

    private static function pre(AwsClient $client, array $params): void
    {
        $command = $params[0] ?? null;
        if (!$command instanceof CommandInterface || Suppression::isActive()) {
            return;
        }

        $parentContext = Context::getCurrent();
        $serviceName   = $client->getApi()->getServiceName();

        $spanBuilder = self::$instrumentation->tracer()
            ->spanBuilder($serviceName ?: 'UnknownAWSService')
            ->setParent($parentContext)
            ->setSpanKind(SpanKind::KIND_CLIENT)
            ->setAttributes([
                'rpc.method'  => $command->getName(),
                'rpc.service' => $serviceName,
                'rpc.system'  => 'aws-api',
                'aws.region'  => $client->getRegion(),
            ]);

        if ($client instanceof DynamoDbClient && isset($command['TableName'])) {
            $spanBuilder->setAttribute('aws.dynamodb.table_names', [$command['TableName']]);
        }

        $span    = $spanBuilder->startSpan();
        $context = Suppression::apply($span->storeInContext($parentContext));

        // The SDK makes its HTTP calls via Guzzle; this span already represents that work. Signing (which may fetch
        // credentials) and each HTTP attempt can run after executeAsync() has returned, so they restore this context.
        $handlerList = $command->getHandlerList();
        $handlerList->remove(self::SIGN_MIDDLEWARE);
        $handlerList->remove(self::ATTEMPT_MIDDLEWARE);
        $handlerList->prependSign(self::withContext($context), self::SIGN_MIDDLEWARE);
        $handlerList->appendAttempt(self::withContext($context), self::ATTEMPT_MIDDLEWARE);

        OwnedScope::attach(self::NAME, $context, $client);

        if ($client instanceof EventBridgeClient && strtolower($command->getName()) === 'putevents') {
            self::propagateEventEntries($command);
        }
    }

    private static function withContext(ContextInterface $context): callable
    {
        return static fn (callable $handler): callable => static function (
            CommandInterface $command,
            ?RequestInterface $request = null,
        ) use (
            $handler,
            $context,
        ): mixed {
            $scope = $context->activate();

            try {
                return $handler($command, $request);
            } finally {
                $scope->detach();
            }
        };
    }

    private static function propagateEventEntries(CommandInterface $command): void
    {
        $headers = [];
        (new Propagator())->inject($headers);

        $entries = $command['Entries'] ?? null;
        if (!isset($headers['x-amzn-trace-id']) || !is_array($entries)) {
            return;
        }

        foreach ($entries as $index => $entry) {
            if (is_array($entry)) {
                $entries[$index]['TraceHeader'] = $headers['x-amzn-trace-id'];
            }
        }

        $command['Entries'] = $entries;
    }

    private static function post(AwsClient $client, array $params, mixed $result, ?Throwable $exception): void
    {
        $span = OwnedScope::detach(self::NAME, $client);
        if ($span === null) {
            return;
        }

        if ($exception !== null || !$result instanceof PromiseInterface) {
            self::endWithError($span, $exception);

            return;
        }

        $result->then(
            static function (mixed $result) use ($span): void {
                if ($result instanceof ResultInterface && isset($result['@metadata']['statusCode'])) {
                    $span->setAttribute(
                        HttpAttributes::HTTP_RESPONSE_STATUS_CODE,
                        $result['@metadata']['statusCode'],
                    );
                }

                $span->end();
            },
            static function (mixed $reason) use ($span): void {
                self::endWithError($span, $reason instanceof Throwable ? $reason : null);
            },
        );
    }

    private static function endWithError(SpanInterface $span, ?Throwable $exception): void
    {
        if ($exception instanceof AwsException && $exception->getStatusCode() !== null) {
            $span->setAttribute(HttpAttributes::HTTP_RESPONSE_STATUS_CODE, $exception->getStatusCode());
        }

        if ($exception !== null) {
            $span->recordException($exception);
        }

        $span->setStatus(StatusCode::STATUS_ERROR, $exception?->getMessage());
        $span->end();
    }
}
