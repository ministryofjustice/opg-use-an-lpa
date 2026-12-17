<?php

declare(strict_types=1);

namespace Actor\Handler;

use Actor\Form\CancelCode;
use Common\Entity\CaseActor;
use Common\Entity\CombinedLpa;
use Common\Entity\Lpa;
use Common\Entity\Person;
use Common\Exception\InvalidRequestException;
use Common\Handler\{AbstractHandler, CsrfGuardAware, SessionAware, Traits\CsrfGuard, Traits\Session};
use Common\Service\Features\FeatureEnabled;
use Common\Service\Lpa\{LpaService, ViewerCodeService};
use Common\Service\Lpa\CheckAccessCodes;
use DateTime;
use Laminas\Diactoros\Response\HtmlResponse;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Log\LoggerInterface;

/**
 * @codeCoverageIgnore
 */
final class CheckAccessCodesHandler extends AbstractHandler implements CsrfGuardAware, SessionAware
{
    use CsrfGuard;
    use Session;

    public function __construct(
        TemplateRendererInterface $renderer,
        UrlHelper $urlHelper,
        LoggerInterface $logger,
        private CheckAccessCodes $checkAccessCodes,
        private LpaService $lpaService,
        private FeatureEnabled $featureEnabled,
    ) {
        parent::__construct($renderer, $urlHelper, $logger);
    }

    /**
     * Handles a request and produces a response
     *
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     * @throws InvalidRequestException
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var string $actorLpaToken */
        $actorLpaToken = $request->getQueryParams()['lpa'];

        if (is_null($actorLpaToken)) {
            throw new InvalidRequestException('No actor-lpa token specified');
        }

        $lpaData = $this->lpaService->getLpaById($actorLpaToken);

        if ($lpaData === null) {
            return $this->redirectToRoute('lpa.dashboard');
        }

        /**
         * @var Lpa $lpa
         * @psalm-suppress UndefinedPropertyFetch # Psalm doesn't like ArrayObjects, and why should it?
         */
        $lpa = $lpaData->lpa;

        $shareCodes = ($this->checkAccessCodes)($actorLpaToken, $lpa);

        foreach ($shareCodes as $key => $code) {
            if (
                new DateTime($code['Expires']) >= (new DateTime('now'))->setTime(23, 59, 59)
                && !array_key_exists('Cancelled', $code)
                && $actorLpaToken === $code['UserLpaActor']
            ) {
                $shareCodes[$key]['form'] = $this->createCancelCodeForm($request, $actorLpaToken, $code);
            }
        }

        $templateName = 'actor::check-access-codes';
        if (($this->featureEnabled)('support_datastore_lpas')) {
            $templateName = 'actor::check-access-codes-combined-lpa';
        }

        return new HtmlResponse($this->renderer->render($templateName, [
            'actorToken' => $actorLpaToken,
            'lpa'        => $lpa,
            'shareCodes' => $shareCodes,
        ]));
    }

    private function createCancelCodeForm(
        ServerRequestInterface $request,
        string $actorLpaToken,
        array $code,
    ): CancelCode {
        $csrfGuard = $this->getCsrfGuard($request);
        if ($csrfGuard === null) {
            throw new InvalidRequestException('CSRF guard is unavailable');
        }

        $form = new CancelCode($csrfGuard);
        $form->setAttribute('action', $this->urlHelper->generate('lpa.confirm-cancel-code'));
        $form->setData([
            'lpa_token'    => $actorLpaToken,
            'viewer_code'  => $code['ViewerCode'],
            'organisation' => $code['Organisation'],
        ]);

        return $form;
    }

}
