<?php

declare(strict_types=1);

namespace App\Handler;

use App\Service\Lpa\LpaManagerInterface;
use Exception;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class LpasCollectionHandler implements RequestHandlerInterface
{
    public function __construct(
        private LpaManagerInterface $lpaManager,
    ) {
    }

    /**
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     * @throws Exception
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $user            = $request->getAttribute('actor-id');
        $withViewerCodes = filter_var(
            $request->getQueryParams()['withViewerCodes'] ?? false,
            FILTER_VALIDATE_BOOL,
        );

        $result = $this->lpaManager->getAllActiveForUser(
            $user,
            $request->getAttribute('actor-session'),
            $withViewerCodes,
        );

        return new JsonResponse($result);
    }
}
