<?php

declare(strict_types=1);

namespace App\DataAccess\DynamoDb;

use App\DataAccess\Repository\UserLpaActorMapInterface;
use Aws\DynamoDb\DynamoDbClient;
use Aws\DynamoDb\Exception\DynamoDbException;
use Aws\Result;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;

class UserLpaActorMap implements UserLpaActorMapInterface
{
    use DynamoHydrateTrait;

    public function __construct(
        private DynamoDbClient $client,
        private string $userLpaActorTable,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @inheritDoc
     * @throws Exception
     * @throws DynamoDbException
     */
    public function get(string $lpaActorToken): ?array
    {
        return $this->mapFromResult($lpaActorToken, $this->client->getItem($this->getQuery($lpaActorToken)));
    }

    /**
     * @inheritDoc
     */
    public function getAsync(string $lpaActorToken): PromiseInterface
    {
        return $this->client
            ->getItemAsync($this->getQuery($lpaActorToken))
            ->then(fn (Result $result): ?array => $this->mapFromResult($lpaActorToken, $result));
    }

    private function getQuery(string $lpaActorToken): array
    {
        return [
            'TableName' => $this->userLpaActorTable,
            'Key'       => [
                'Id' => [
                    'S' => $lpaActorToken,
                ],
            ],
        ];
    }

    /**
     * @throws Exception
     */
    private function mapFromResult(string $lpaActorToken, Result $result): ?array
    {
        $codeData = $this->getData($result, ['Added']);

        $codeData = !empty($codeData) ? $codeData : null;
        if ($codeData === null) {
            $this->logger->notice(
                'When marshalling the result for {token} an empty array was returned',
                [
                    'token'  => $lpaActorToken,
                    'result' => json_encode($result->toArray()),
                ],
            );
        }

        return $codeData;
    }

    /**
     * @inheritDoc
     * @throws Exception
     * @throws DynamoDbException
     */
    public function create(
        string $userId,
        string $siriusUid,
        ?string $actorId,
        ?DateInterval $expiryInterval = null,
        ?DateInterval $intervalTillDue = null,
        ?string $code = null,
        ?bool $hasPaperVerificationCode = null,
        ?string $source = null,
    ): string {
        $added = new DateTimeImmutable('now', new DateTimeZone('Etc/UTC'));

        $array = [
            'UserId'    => ['S' => $userId],
            'SiriusUid' => ['S' => $siriusUid],
            'Added'     => ['S' => $added->format(DateTimeInterface::ATOM)],
        ];

        if ($actorId !== null) {
            $array['ActorId'] = is_numeric($actorId) ? ['N' => $actorId] : ['S' => $actorId];
        }

        if ($code !== null) {
            $array['ActivationCode'] = ['S' => $code];
        }

        if ($hasPaperVerificationCode) {
            $array['HasPaperVerificationCode'] = ['BOOL' => true];
        }

        // Add ActivateBy field to array if expiry interval is present
        if ($expiryInterval !== null && $intervalTillDue !== null) {
            $expiry              = $added->add($expiryInterval);
            $array['ActivateBy'] = ['N' => (string) $expiry->getTimestamp()];

            $dueBy          = $added->add($intervalTillDue);
            $array['DueBy'] = ['S' => $dueBy->format(DateTimeInterface::ATOM)];
        }

        do {
            $id          = Uuid::uuid4()->toString();
            $array['Id'] = ['S' => $id];

            try {
                $this->client->putItem(
                    [
                        'TableName'           => $this->userLpaActorTable,
                        'Item'                => $array,
                        'ConditionExpression' => 'attribute_not_exists(Id)',
                    ]
                );

                return $id;
            } catch (DynamoDbException $e) {
                if ($e->getAwsErrorCode() === 'ConditionalCheckFailedException') {
                    continue;
                }
                throw $e;
            }
        } while (true);
    }

    /**
     * @inheritDoc
     * @throws Exception
     * @throws DynamoDbException
     */
    public function delete(string $lpaActorToken): array
    {
        $response = $this->client->deleteItem(
            [
                'TableName'                 => $this->userLpaActorTable,
                'Key'                       => [
                    'Id' => [
                        'S' => $lpaActorToken,
                    ],
                ],
                'ConditionExpression'       => 'Id = :id',
                'ExpressionAttributeValues' => [
                    ':id' => [
                        'S' => $lpaActorToken,
                    ],
                ],
                'ReturnValues'              => 'ALL_OLD',
            ]
        );

        return $this->getData($response);
    }

    /**
     * @inheritDoc
     * @throws Exception
     * @throws DynamoDbException
     */
    public function activateRecord(
        string $lpaActorToken,
        string $actorId,
        string $activationCode,
        bool $hasPaperVerificationCode,
    ): array {
        $current       = new DateTimeImmutable('now', new DateTimeZone('Etc/UTC'));
        $activatedTime = $current->format(DateTimeInterface::ATOM);

        $setter = '';
        $attrs  = [
            ':a' => is_numeric($actorId) ? ['N' => $actorId] : ['S' => $actorId],
            ':b' => ['S' => $activationCode],
            ':c' => ['S' => $activatedTime],
        ];

        if ($hasPaperVerificationCode) {
            $setter      = ', :HasPaperVerificationCode = :d';
            $attrs[':d'] = [
                'BOOL' => true,
            ];
        }

        $response = $this->client->updateItem(
            [
                'TableName'                 => $this->userLpaActorTable,
                'Key'                       => [
                    'Id' => [
                        'S' => $lpaActorToken,
                    ],
                ],
                'UpdateExpression'          => 'set ActorId = :a, ActivationCode = :b, ActivatedOn = :c' .
                    $setter . ' remove ActivateBy, DueBy',
                'ExpressionAttributeValues' => $attrs,
                'ReturnValues'              => 'ALL_NEW',
            ]
        );

        return $this->getData($response);
    }

    /**
     * @inheritDoc
     * @throws Exception
     * @throws DynamoDbException
     */
    public function getByUserId(string $userId): array
    {
        $result = $this->client->query(
            [
                'TableName'                 => $this->userLpaActorTable,
                'IndexName'                 => 'UserIndex',
                'KeyConditionExpression'    => 'UserId = :user_id',
                'ExpressionAttributeValues' => [
                    ':user_id' => [
                        'S' => $userId,
                    ],
                ],
            ]
        );

        return $this->getDataCollection($result, ['Added']);
    }

    /**
     * @inheritDoc
     * @throws Exception
     * @throws DynamoDbException
     */
    public function updateRecord(
        string $lpaActorToken,
        DateInterval $expiryInterval,
        DateInterval $intervalTillDue,
        ?string $actorId,
    ): array {
        $now    = new DateTimeImmutable();
        $expiry = $now->add($expiryInterval);
        $dueBy  = $now->add($intervalTillDue);

        $updateRequest = [
            'TableName'                 => $this->userLpaActorTable,
            'Key'                       => [
                'Id' => [
                    'S' => $lpaActorToken,
                ],
            ],
            'UpdateExpression'          => 'set ActivateBy = :a, DueBy = :b',
            'ExpressionAttributeValues' => [
                ':a' => ['N' => (string) $expiry->getTimestamp()],
                ':b' => ['S' => $dueBy->format(DateTimeInterface::ATOM)],
            ],
            'ReturnValues'              => 'ALL_NEW',
        ];

        if ($actorId !== null) {
            $updateRequest['UpdateExpression']                = $updateRequest['UpdateExpression'] . ', ActorId = :c';
            $updateRequest['ExpressionAttributeValues'][':c'] = is_numeric($actorId)
                ? ['N' => $actorId]
                : ['S' => $actorId];
        }

        $response = $this->client->updateItem($updateRequest);
        return $this->getData($response);
    }

    /**
     * @inheritDoc
     */
    public function removePaperVerificationCodeTag(string $lpaActorToken,): array
    {
        $updateRequest = [
            'TableName'        => $this->userLpaActorTable,
            'Key'              => [
                'Id' => [
                    'S' => $lpaActorToken,
                ],
            ],
            'UpdateExpression' => 'remove HasPaperVerificationCode',
            'ReturnValues'     => 'ALL_NEW',
        ];

        $response = $this->client->updateItem($updateRequest);
        return $this->getData($response);
    }
}
