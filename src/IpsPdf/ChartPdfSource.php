<?php

/**
 * Where the chart PDFs come from. ChartPdfRepository reads OpenEMR
 * Documents; tests pass an in-memory source.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

interface ChartPdfSource
{
    /**
     * @param int $pid   patient_data.pid, > 0.
     * @param int $limit Most recent rows returned, 1 or more.
     * @return list<array{id: int, name: string, date: string, size: int}> PDFs of the chart the user may
     *         open, newest first. size is the stored size in bytes, 0 when unknown.
     */
    public function listPdfs(int $pid, int $limit): array;

    /**
     * @param int $pid        patient_data.pid.
     * @param int $documentId documents.id.
     * @return array{id: int, name: string, date: string, size: int}|null The PDF when it belongs to
     *         the chart, is application/pdf, not deleted and the user may open it; null otherwise.
     */
    public function find(int $pid, int $documentId): ?array;

    /**
     * @param int $documentId documents.id already checked with find().
     * @return string File bytes, decrypted when the installation encrypts documents.
     * @throws \RuntimeException When the file cannot be read.
     */
    public function bytes(int $documentId): string;
}
