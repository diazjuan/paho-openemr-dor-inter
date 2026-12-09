<?php

/**
 * Settings of the PDF attachment of the IPS (D3a, D14), read once per
 * request. Immutable.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class PdfAttachOptions
{
    /** Bounds of the settings in features/14-attach-pdf-to-ips/settings.php. */
    public const MAX_FILES_LIMIT = 20;
    public const MAX_FILE_KB_LIMIT = 20480;
    public const MAX_TOTAL_KB_LIMIT = 51200;

    /**
     * @param bool   $allowed        pdf_attach_allowed: show the checkbox and accept a selection.
     * @param bool   $defaultChecked pdf_attach_default: checkbox state when the page opens.
     * @param string $sectionCode    pdf_section_code: LOINC code of the PDF section.
     * @param string $sectionTitle   pdf_section_title.
     * @param int    $maxFiles       pdf_max_files, 1 to MAX_FILES_LIMIT.
     * @param int    $maxFileKb      pdf_max_file_kb, KB (1024 bytes), 1 to MAX_FILE_KB_LIMIT.
     * @param int    $maxTotalKb     pdf_max_total_kb, KB, 1 to MAX_TOTAL_KB_LIMIT.
     * @throws \InvalidArgumentException When a code, title or limit is out of range.
     */
    public function __construct(
        public readonly bool $allowed = true,
        public readonly bool $defaultChecked = false,
        public readonly string $sectionCode = '99999-9',
        public readonly string $sectionTitle = 'Documento PDF',
        public readonly int $maxFiles = 5,
        public readonly int $maxFileKb = 2048,
        public readonly int $maxTotalKb = 5120
    ) {
        if (preg_match('/^[0-9]{1,8}-[0-9]$/', $sectionCode) !== 1) {
            throw new \InvalidArgumentException('PDF section code must be a LOINC code');
        }
        if (trim($sectionTitle) === '') {
            throw new \InvalidArgumentException('PDF section title is empty');
        }
        if ($maxFiles < 1 || $maxFiles > self::MAX_FILES_LIMIT) {
            throw new \InvalidArgumentException('Maximum PDFs out of range');
        }
        if ($maxFileKb < 1 || $maxFileKb > self::MAX_FILE_KB_LIMIT || $maxTotalKb < 1 || $maxTotalKb > self::MAX_TOTAL_KB_LIMIT) {
            throw new \InvalidArgumentException('PDF size limit out of range');
        }
    }

    /**
     * @param SettingsService $settings Module settings.
     * @return self
     * @throws \OutOfBoundsException     When a setting is not declared.
     * @throws \InvalidArgumentException When a stored value is out of range.
     */
    public static function fromSettings(SettingsService $settings): self
    {
        return new self(
            (bool)$settings->get('pdf_attach_allowed'),
            (bool)$settings->get('pdf_attach_default'),
            trim((string)$settings->get('pdf_section_code')),
            trim((string)$settings->get('pdf_section_title')),
            (int)$settings->get('pdf_max_files'),
            (int)$settings->get('pdf_max_file_kb'),
            (int)$settings->get('pdf_max_total_kb')
        );
    }

    /** @return int Per file limit in bytes. */
    public function maxFileBytes(): int
    {
        return $this->maxFileKb * 1024;
    }

    /** @return int Per publication limit in bytes. */
    public function maxTotalBytes(): int
    {
        return $this->maxTotalKb * 1024;
    }
}
