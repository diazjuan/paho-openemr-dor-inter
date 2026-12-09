<?php

/**
 * "Adjuntar a la historia" (spec F3 step 4, D2, D3b): saves a received
 * document to the patient's OpenEMR Documents, once per chart, document and
 * kind. The PDF the document carries is saved as received; a document
 * without a PDF (an IPS) is saved as a generated summary.
 *
 * The attachment row is claimed before the file is written, so the unique
 * key (pid, document_id, kind) refuses a second attach even when two clicks
 * arrive together. A failed save frees the claim.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;

class AttachService
{
    /** "auto": the PDF when the document carries one, else a summary. */
    public const REQUEST_AUTO = 'auto';
    /** "summary": a generated summary even when a PDF exists (D2, the user chooses). */
    public const REQUEST_SUMMARY = 'summary';

    public const STATUS_ATTACHED = 'attached';
    public const STATUS_DUPLICATE = 'duplicate';

    public function __construct(
        private readonly NetworkDocumentsService $documents,
        private readonly AttachmentRepository $attachments,
        private readonly DocumentCategoryService $categories,
        private readonly ChartDocumentStore $store,
        private readonly ReceivedSummaryWriter $writer,
        private readonly string $categoryName,
        private readonly string $summaryFormat
    ) {
    }

    /**
     * @param int    $pid        patient_data.pid the document was listed for.
     * @param string $documentId Mediator retrieval id.
     * @param string $request    REQUEST_AUTO or REQUEST_SUMMARY.
     * @param int    $userId     users.id of the clinician.
     * @return array{status: string, kind: string, attachment: array|null, openemr_document_id: int, file_name: string, category: string}
     *         STATUS_DUPLICATE carries the existing row (who and when) in attachment.
     * @throws \InvalidArgumentException On an unknown request or a document not listed for this chart.
     * @throws DocumentException  On an ITI-68 failure or a Bundle without Composition.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     * @throws \RuntimeException  When the category, the file or the attachment row cannot be written.
     */
    public function attach(int $pid, string $documentId, string $request, int $userId): array
    {
        if (!in_array($request, [self::REQUEST_AUTO, self::REQUEST_SUMMARY], true)) {
            throw new \InvalidArgumentException('Unknown attach request');
        }
        $existing = $this->existing($pid, $documentId, $request);
        if ($existing !== null) {
            return self::result(self::STATUS_DUPLICATE, $existing['kind'], $existing, 0, '');
        }
        $listed = $this->documents->retrieveListed($pid, $documentId);
        $file = $this->file($listed['bundle'], (string)($listed['seen']['type_code'] ?? ''), $documentId, $request);
        $categoryId = $this->categories->ensure($this->categoryName);
        $claim = $this->attachments->claim($pid, $documentId, $file['kind'], $userId);
        if ($claim === null) {
            return self::result(self::STATUS_DUPLICATE, $file['kind'], $this->attachments->find($pid, $documentId, $file['kind']), 0, '');
        }
        try {
            $openemrId = $this->store->save($pid, $categoryId, $file['name'], $file['mime'], $file['bytes'], $userId);
            $this->attachments->complete($claim, $openemrId, $categoryId, $file['name']);
        } catch (\RuntimeException $e) {
            $this->attachments->release($claim);
            throw $e;
        }
        $result = self::result(self::STATUS_ATTACHED, $file['kind'], $this->attachments->find($pid, $documentId, $file['kind']), $openemrId, $file['name']);
        $result['category'] = $this->categoryName;
        return $result;
    }

    /**
     * File to save, chosen from the received Bundle.
     *
     * @return array{kind: string, name: string, mime: string, bytes: string}
     * @throws DocumentException When the Bundle has no Composition.
     */
    public function file(array $bundle, string $typeCode, string $documentId, string $request): array
    {
        try {
            $doc = (new ReceivedDocumentParser())->parse($bundle);
        } catch (\UnexpectedValueException $e) {
            throw new DocumentException('retrieve', 'Composition', 200);
        }
        $base = self::baseName($typeCode, (string)($doc['composition']['date'] ?? ''), $documentId);
        if ($request === self::REQUEST_AUTO) {
            foreach ((array)$doc['pdfs'] as $source) {
                $pdf = ReceivedDocumentParser::pdf($bundle, (string)$source['locator']);
                if ($pdf !== null) {
                    return ['kind' => AttachmentRepository::KIND_PDF, 'name' => $base . '.pdf', 'mime' => 'application/pdf', 'bytes' => $pdf['bytes']];
                }
            }
        }
        $summary = $this->writer->write($doc, DocumentTypes::label($typeCode, ''), $this->summaryFormat);
        return ['kind' => AttachmentRepository::KIND_SUMMARY, 'name' => $base . '-resumen.' . $summary['extension'],
            'mime' => $summary['mime'], 'bytes' => $summary['bytes']];
    }

    /**
     * File name without extension, for example "LAB-20261130-cdbf8eb2". Only
     * [A-Za-z0-9-] so nothing from the document shapes a path.
     */
    public static function baseName(string $typeCode, string $date, string $documentId): string
    {
        $type = array_search($typeCode, DocumentTypes::CODES, true);
        $time = $date === '' ? false : strtotime($date);
        $id = preg_replace('/[^A-Za-z0-9]/', '', substr($documentId, 0, 8));
        return ($type === false ? 'DOC' : $type) . '-' . ($time === false ? 'sinfecha' : date('Ymd', $time)) . '-' . $id;
    }

    /** Existing attachment that makes this request a duplicate: any kind for "auto", the summary for "summary". */
    private function existing(int $pid, string $documentId, string $request): ?array
    {
        if ($request === self::REQUEST_SUMMARY) {
            return $this->attachments->find($pid, $documentId, AttachmentRepository::KIND_SUMMARY);
        }
        return $this->attachments->find($pid, $documentId, AttachmentRepository::KIND_PDF)
            ?? $this->attachments->find($pid, $documentId, AttachmentRepository::KIND_SUMMARY);
    }

    private static function result(string $status, string $kind, ?array $row, int $openemrId, string $name): array
    {
        return ['status' => $status, 'kind' => $kind, 'attachment' => $row, 'openemr_document_id' => $openemrId, 'file_name' => $name, 'category' => ''];
    }
}
