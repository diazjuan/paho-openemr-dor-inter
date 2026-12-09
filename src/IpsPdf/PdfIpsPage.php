<?php

/**
 * PDF part of the "Publicar IPS" screen (D3a, spec F5 step 3): the checkbox
 * "Adjuntar PDF de la historia", the list of the patient's PDFs, the files
 * that go into the document and the warnings when a file is refused.
 * IpsPage::vars() calls it, so Validar and Publicar build the same document
 * the preview showed.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class PdfIpsPage
{
    /** Chart key the IPS builder reads the attachment from. */
    public const CHART_KEY = PdfSectionBuilder::CHART_KEY;

    public const MSG_NONE_SELECTED = 'Attach PDF is checked but no PDF is selected. The IPS is sent without PDF.';
    public const MSG_NO_PDFS = 'The patient has no PDF in Documents.';

    /** PDFs listed in the picker, newest first. */
    public const LIST_ROWS = 50;

    /** Characters of Binary.data kept in the "Ver JSON" view; the full value is sent. */
    public const JSON_DATA_PREVIEW = 60;

    /**
     * @param SettingsService     $settings Module settings.
     * @param int                 $pid      Selected patient, > 0.
     * @param array               $request  $_GET or $_POST of the request.
     * @param ChartPdfSource|null $source   Null reads OpenEMR Documents.
     * @return array{visible: bool, checked: bool, files: list<array>, selected: list<int>, attachment: ?array,
     *               errors: list<array>, notice: ?string, limits: array{files: int, file_kb: int, total_kb: int}}
     * @throws \InvalidArgumentException When a stored setting is out of range.
     */
    public static function state(SettingsService $settings, int $pid, array $request, ?ChartPdfSource $source = null): array
    {
        $options = PdfAttachOptions::fromSettings($settings);
        return self::stateFor($options, $pid, $request, $source ?? new ChartPdfRepository());
    }

    /**
     * Same as state() with the settings already read; used by the tests.
     */
    public static function stateFor(PdfAttachOptions $options, int $pid, array $request, ChartPdfSource $source): array
    {
        $selection = PdfSelection::fromRequest($request, $options);
        $state = [
            'visible' => $options->allowed, 'checked' => $selection->attach, 'files' => [], 'selected' => $selection->ids,
            'attachment' => null, 'errors' => [], 'notice' => null,
            'limits' => ['files' => $options->maxFiles, 'file_kb' => $options->maxFileKb, 'total_kb' => $options->maxTotalKb],
        ];
        if (!$options->allowed || $pid <= 0) {
            return $state;
        }
        $state['files'] = array_map(static fn(array $f): array => $f + [
            'too_large' => $f['size'] > $options->maxFileBytes(),
            'size_text' => $f['size'] > 0 ? PdfAttachmentLoader::kb($f['size']) : '',
        ], $source->listPdfs($pid, self::LIST_ROWS));
        $loaded = (new PdfAttachmentLoader($source, $options))->load($pid, $selection);
        $state['errors'] = $loaded['errors'];
        $state['attachment'] = PdfSectionBuilder::attachment($loaded['files'], $options);
        if ($selection->attach && $selection->ids === []) {
            $state['notice'] = $state['files'] === [] ? self::MSG_NO_PDFS : self::MSG_NONE_SELECTED;
        }
        return $state;
    }

    /**
     * Adds the PDF section to the preview and turns refused files into
     * blocking warnings, so Publicar stays disabled and PublishService
     * refuses the attempt before sending.
     *
     * @param array $preview IpsPreview::preview() result.
     * @param array $state   state() result.
     * @return array Preview with sections, warnings and can_publish updated.
     */
    public static function decoratePreview(array $preview, array $state): array
    {
        $section = PdfSectionBuilder::previewSection($state['attachment']);
        if ($section !== null) {
            $preview['sections'][] = $section;
        }
        foreach ($state['errors'] as $error) {
            $preview['warnings'][] = ['level' => 'danger', 'message' => $error['message'], 'detail' => $error['detail'], 'blocking' => true];
        }
        if ($state['notice'] !== null) {
            $preview['warnings'][] = ['level' => 'info', 'message' => $state['notice'], 'detail' => '', 'blocking' => false];
        }
        if ($state['errors'] !== []) {
            $preview['can_publish'] = false;
        }
        return $preview;
    }

    /**
     * @param array $bundle Document Bundle.
     * @return array Copy for "Ver JSON" with each Binary.data cut to JSON_DATA_PREVIEW characters
     *               and its full length noted, so a large PDF does not fill the page.
     */
    public static function displayBundle(array $bundle): array
    {
        foreach ($bundle['entry'] ?? [] as $i => $entry) {
            $data = $entry['resource']['data'] ?? null;
            if (($entry['resource']['resourceType'] ?? '') === 'Binary' && is_string($data) && strlen($data) > self::JSON_DATA_PREVIEW) {
                $bundle['entry'][$i]['resource']['data'] = substr($data, 0, self::JSON_DATA_PREVIEW) . '... (' . strlen($data) . ' base64)';
            }
        }
        return $bundle;
    }
}
