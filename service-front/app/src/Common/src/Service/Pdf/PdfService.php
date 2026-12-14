<?php

declare(strict_types=1);

namespace Common\Service\Pdf;

use Common\Entity\CombinedLpa;
use Common\Entity\InstructionsAndPreferences\Images;
use Common\Entity\Lpa;
use Common\Exception\ApiException;
use Common\Service\Log\EventCodes;
use Dom\HTMLDocument;
use Fig\Http\Message\StatusCodeInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Uri;
use Mezzio\Template\TemplateRendererInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

class PdfService
{
    /**
     * Gotenberg Chromium options matching the output of the previous PDF service.
     */
    private const array RENDER_OPTIONS = [
        'paperWidth'        => '210mm',
        'paperHeight'       => '297.2mm',
        'marginTop'         => '0',
        'marginBottom'      => '0',
        'marginLeft'        => '0',
        'marginRight'       => '0',
        'preferCssPageSize' => 'false',
        'printBackground'   => 'true',
        'emulatedMediaType' => 'screen',
    ];

    public function __construct(
        private TemplateRendererInterface $renderer,
        private ClientInterface $httpClient,
        private StylesService $styles,
        private LoggerInterface $logger,
        private string $apiBaseUri,
    ) {
    }

    public function getLpaAsPdf(Lpa|CombinedLpa $lpa, ?Images $images = null): StreamInterface
    {
        $renderedLpa = $this->renderLpaAsHtml($lpa, $images);

        return $this->requestPdfFromService($renderedLpa);
    }

    private function renderLpaAsHtml(Lpa|CombinedLpa $lpa, ?Images $images): string
    {
        $renderData = [
            'lpa'       => $lpa,
            'pdfStyles' => ($this->styles)(),
        ];

        if ($images !== null) {
            $renderData['iap_images'] = $images;
        }

        $template = 'viewer::download-lpa-combined-lpa';
        if ($lpa instanceof Lpa) {
            $template = 'viewer::download-lpa';
        }

        return $this->renderer->render(
            $template,
            $renderData,
        );
    }

    /**
     * Links are not usable in a downloaded PDF so their targets are removed before rendering.
     */
    private function stripAnchorHrefs(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        foreach ($document->querySelectorAll('a[href]') as $anchor) {
            $anchor->removeAttribute('href');
        }

        return $document->saveHtml();
    }

    /**
     * @throws ApiException
     */
    private function requestPdfFromService(string $htmlToRender): StreamInterface
    {
        $parts = [
            [
                'name'     => 'files',
                'filename' => 'index.html',
                'contents' => $this->stripAnchorHrefs($htmlToRender),
            ],
        ];

        foreach (self::RENDER_OPTIONS as $name => $contents) {
            $parts[] = [
                'name'     => $name,
                'contents' => $contents,
            ];
        }

        $body = new MultipartStream($parts);

        $request = new Request(
            'POST',
            new Uri($this->apiBaseUri . '/forms/chromium/convert/html'),
            ['Content-Type' => sprintf('multipart/form-data; boundary="%s"', $body->getBoundary())],
            $body,
        );

        try {
            $response = $this->httpClient->sendRequest($request);

            switch ($response->getStatusCode()) {
                case StatusCodeInterface::STATUS_OK:
                    $this->logger->notice(
                        'Successfully generated PDF and presented for download {code}',
                        [
                            'event_code' => EventCodes::DOWNLOAD_SUMMARY,
                            'code'       => $response->getStatusCode(),
                        ]
                    );

                    return $response->getBody();
                default:
                    throw ApiException::create(null, $response);
            }
        } catch (ClientExceptionInterface $ex) {
            $response = $ex instanceof BadResponseException ? $ex->getResponse() : null;

            $this->logger->error(
                'Failed to generate PDF from service {code} {response}',
                [
                    'code'     => $ex->getCode(),
                    'response' => $response,
                ]
            );

            throw ApiException::create('Error whilst making http POST request to PDF Service', $response, $ex);
        }
    }
}
