<?php

declare(strict_types=1);

namespace App\DataAccess\DynamoDb;

use App\DataAccess\Repository\ViewerCodeActivityInterface;
use Aws\DynamoDb\DynamoDbClient;
use Aws\DynamoDb\Marshaler;
use Aws\Result;
use DateTime;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;

class ViewerCodeActivity implements ViewerCodeActivityInterface
{
    use DynamoHydrateTrait;

    public function __construct(private DynamoDbClient $client, private string $viewerActivityTable)
    {
    }

    /**
     * @inheritDoc
     */
    public function recordSuccessfulLookupActivity(string $activityCode, string $organisation): void
    {
        // The current DateTime, including microseconds
        $now = (new DateTime())->format('Y-m-d\TH:i:s.u\Z');

        $this->client->putItem([
            'TableName' => $this->viewerActivityTable,
            'Item'      => [
                'ViewerCode' => ['S' => $activityCode],
                'Viewed'     => ['S' => $now],
                'ViewedBy'   => ['S' => $organisation],
            ],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getStatusesForViewerCodes(array $viewerCodes): array
    {
        foreach ($viewerCodes as $key => $code) {
            $viewerCodes[$key] = $this->withStatus($code, $this->client->query($this->statusQuery($code)));
        }

        return $viewerCodes;
    }

    /**
     * @inheritDoc
     */
    public function getStatusesForViewerCodesAsync(array $viewerCodes): PromiseInterface
    {
        return Utils::all(
            array_map(
                fn (array $code): PromiseInterface => $this->client
                    ->queryAsync($this->statusQuery($code))
                    ->then(fn (Result $result): array => $this->withStatus($code, $result)),
                $viewerCodes,
            ),
        );
    }

    private function statusQuery(array $viewerCode): array
    {
        $marshaler = new Marshaler();

        return [
            'TableName'                 => $this->viewerActivityTable,
            'KeyConditionExpression'    => 'ViewerCode = :code',
            'ExpressionAttributeValues' => $marshaler->marshalItem([
                ':code' => $viewerCode['ViewerCode'],
            ]),
        ];
    }

    private function withStatus(array $viewerCode, Result $result): array
    {
        $viewerCode['Viewed'] = $result['Count'] === 0 ? false : $this->getDataCollection($result);

        return $viewerCode;
    }
}
