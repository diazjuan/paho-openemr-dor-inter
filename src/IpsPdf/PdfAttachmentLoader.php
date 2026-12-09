<?php

/**
 * Loads the selected chart PDFs and applies the limits of the settings
 * before anything is built or sent (D3a, D14). A refused file is never read
 * past its stored size check, and any refusal blocks publishing: the
 * clinician changes the selection instead of sending a document that is
 * not the one they chose.
 *
 * Error shape: message (English source for xl()), detail (file name and
 * sizes, untranslated).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

final class PdfAttachmentLoader
{
    public const MSG_TOO_MANY = 'Too many PDFs selected for one publication.';
    public const MSG_NOT_FOUND = 'The PDF is not in the patient\'s Documents or you cannot open it.';
    public const MSG_FILE_TOO_LARGE = 'The PDF is larger than the limit per file. Nothing is sent until it is removed from the selection.';
    public const MSG_TOTAL_TOO_LARGE = 'The selected PDFs exceed the limit per publication. Nothing is sent until the selection is reduced.';
    public const MSG_UNREADABLE = 'The PDF could not be read from Documents.';
    public const MSG_NOT_PDF = 'The file is not a valid PDF.';

    /** Every PDF file starts with this header (ISO 32000-1, 7.5.2). */
    private const PDF_MAGIC = '%PDF-';

    private ChartPdfSource $source;
    private PdfAttachOptions $options;

    public function __construct(ChartPdfSource $source, PdfAttachOptions $options)
    {
        $this->source = $source;
        $this->options = $options;
    }

    /**
     * @param int          $pid       patient_data.pid.
     * @param PdfSelection $selection Choice of the clinician.
     * @return array{files: list<array{id: int, name: string, date: string, size: int, bytes: string}>,
     *               errors: list<array{message: string, detail: string}>}
     *         files is empty whenever errors is not.
     */
    public function load(int $pid, PdfSelection $selection): array
    {
        $ids = $selection->effectiveIds();
        if ($ids === []) {
            return ['files' => [], 'errors' => []];
        }
        if (count($ids) > $this->options->maxFiles) {
            return ['files' => [], 'errors' => [self::error(self::MSG_TOO_MANY, count($ids) . ' > ' . $this->options->maxFiles)]];
        }
        $files = [];
        $errors = [];
        $total = 0;
        foreach ($ids as $id) {
            $file = $this->loadOne($pid, $id, $errors);
            if ($file !== null) {
                $files[] = $file;
                $total += $file['size'];
            }
        }
        if ($errors === [] && $total > $this->options->maxTotalBytes()) {
            $errors[] = self::error(self::MSG_TOTAL_TOO_LARGE, self::kb($total) . ' > ' . $this->options->maxTotalKb . ' KB');
        }
        return $errors === [] ? ['files' => $files, 'errors' => []] : ['files' => [], 'errors' => $errors];
    }

    /**
     * @param list<array> $errors Collector.
     * @return array|null File with bytes; null when refused (an error was added).
     */
    private function loadOne(int $pid, int $id, array &$errors): ?array
    {
        $row = $this->source->find($pid, $id);
        if ($row === null) {
            $errors[] = self::error(self::MSG_NOT_FOUND, '#' . $id);
            return null;
        }
        $limit = $this->options->maxFileBytes();
        if ($row['size'] > $limit) {
            $errors[] = self::error(self::MSG_FILE_TOO_LARGE, $row['name'] . ' (' . self::kb($row['size']) . ' > ' . $this->options->maxFileKb . ' KB)');
            return null;
        }
        try {
            $bytes = $this->source->bytes($id);
        } catch (\RuntimeException $e) {
            error_log('[PAIO DOR] Chart PDF not read: ' . $e->getMessage());
            $errors[] = self::error(self::MSG_UNREADABLE, $row['name']);
            return null;
        }
        // The stored size can be missing or stale; the bytes decide.
        if (strlen($bytes) > $limit) {
            $errors[] = self::error(self::MSG_FILE_TOO_LARGE, $row['name'] . ' (' . self::kb(strlen($bytes)) . ' > ' . $this->options->maxFileKb . ' KB)');
            return null;
        }
        if (!str_starts_with($bytes, self::PDF_MAGIC)) {
            $errors[] = self::error(self::MSG_NOT_PDF, $row['name']);
            return null;
        }
        return ['id' => $id, 'name' => $row['name'], 'date' => $row['date'], 'size' => strlen($bytes), 'bytes' => $bytes];
    }

    /** @return string Size in KB, rounded up, for messages. */
    public static function kb(int $bytes): string
    {
        return (string)(int)ceil($bytes / 1024) . ' KB';
    }

    private static function error(string $message, string $detail): array
    {
        return ['message' => $message, 'detail' => $detail];
    }
}
