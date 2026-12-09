<?php

/**
 * Adds the chart PDFs to the IPS document (D3a): one BinaryDO entry per
 * file (contentType application/pdf, base64 data, securityContext to the
 * Patient, as in the guide laboratory documents) and one Composition
 * section with the code and title of the settings, a narrative and an entry
 * per Binary. With no PDF nothing is added and no UUID is drawn, so the
 * document is the one of issues 10 and 12.
 *
 * Attachment shape (chart key "pdf_attachment"): code, title,
 * files (list of PdfAttachmentLoader files).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ResourceFactory;

final class PdfSectionBuilder
{
    public const CHART_KEY = 'pdf_attachment';
    public const PREVIEW_KEY = 'pdf';
    public const PROFILE_BINARY = 'BinaryDO';
    public const CONTENT_TYPE = 'application/pdf';

    /** Narrative lead, Spanish because it travels inside the document. */
    public const NARRATIVE_LEAD = 'Documentos PDF de la historia clínica adjuntos';

    /**
     * @param list<array>      $files   PdfAttachmentLoader::load() files.
     * @param PdfAttachOptions $options Section code and title.
     * @return array|null Attachment for the chart; null when there is no file.
     */
    public static function attachment(array $files, PdfAttachOptions $options): ?array
    {
        if ($files === []) {
            return null;
        }
        return ['code' => $options->sectionCode, 'title' => $options->sectionTitle, 'files' => array_values($files)];
    }

    /**
     * @param array|null $attachment attachment() result or null.
     * @param string     $patientRef urn:uuid of the Patient entry.
     * @param IpsOptions $options    Profile base of the national guide.
     * @param \Closure   $urn        fn(): string returning a new urn:uuid.
     * @param array      $entries    Bundle entries [fullUrl, resource]; Binary resources are appended.
     * @return array|null Composition section, null when nothing is attached.
     * @throws \InvalidArgumentException When a file has no bytes.
     */
    public static function addEntries(?array $attachment, string $patientRef, IpsOptions $options, \Closure $urn, array &$entries): ?array
    {
        $files = is_array($attachment['files'] ?? null) ? $attachment['files'] : [];
        if ($files === []) {
            return null;
        }
        $refs = [];
        $names = [];
        foreach ($files as $file) {
            if (!is_string($file['bytes'] ?? null) || $file['bytes'] === '') {
                throw new \InvalidArgumentException('PDF attachment without content');
            }
            $ref = $urn();
            $entries[] = [$ref, self::binary($file['bytes'], $patientRef, $options)];
            $refs[] = ['reference' => $ref];
            $names[] = self::label($file);
        }
        return [
            'title' => (string)$attachment['title'],
            'code' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, (string)$attachment['code'])]],
            'text' => ResourceFactory::narrative(self::NARRATIVE_LEAD . ': ' . implode('; ', $names) . '.'),
            'entry' => $refs,
        ];
    }

    /**
     * @param string     $bytes      PDF content.
     * @param string     $patientRef urn:uuid of the Patient.
     * @param IpsOptions $options    Profile base.
     * @return array BinaryDO resource.
     */
    public static function binary(string $bytes, string $patientRef, IpsOptions $options): array
    {
        return [
            'resourceType' => 'Binary',
            'meta' => ['profile' => [$options->profile(self::PROFILE_BINARY)]],
            'contentType' => self::CONTENT_TYPE,
            'securityContext' => ['reference' => $patientRef],
            'data' => base64_encode($bytes),
        ];
    }

    /**
     * @param array|null $attachment attachment() result or null.
     * @return array|null Preview section in the IpsPreview::sections() shape (optional = true), null when none.
     */
    public static function previewSection(?array $attachment): ?array
    {
        $files = is_array($attachment['files'] ?? null) ? $attachment['files'] : [];
        if ($files === []) {
            return null;
        }
        $items = array_map(static fn(array $f): array => [
            'label' => $f['name'], 'codes' => self::CONTENT_TYPE, 'value' => PdfAttachmentLoader::kb((int)$f['size']),
            'date' => $f['date'], 'status' => '', 'sources' => [], 'dosage' => '',
        ], $files);
        return ['key' => self::PREVIEW_KEY, 'code' => (string)$attachment['code'], 'title' => (string)$attachment['title'], 'optional' => true, 'items' => $items];
    }

    private static function label(array $file): string
    {
        $date = substr((string)($file['date'] ?? ''), 0, 10);
        return (string)$file['name'] . ($date !== '' ? ' (' . $date . ')' : '');
    }
}
