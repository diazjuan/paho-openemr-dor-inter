<?php

/**
 * Saves a file to the patient's OpenEMR Documents through the core document
 * service (Document::createDocument), never by writing to the documents
 * folder. Storage method, encryption and the category link stay those of
 * the installation. Tests replace this class with a fake.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

class ChartDocumentStore
{
    /**
     * @param int    $pid        patient_data.pid.
     * @param int    $categoryId categories.id.
     * @param string $fileName   Name shown in Documents.
     * @param string $mime       application/pdf or text/plain.
     * @param string $bytes      File content.
     * @param int    $ownerId    users.id recorded as the document owner.
     * @return int documents.id of the new document.
     * @throws \RuntimeException When the core service refuses the file.
     */
    public function save(int $pid, int $categoryId, string $fileName, string $mime, string $bytes, int $ownerId): int
    {
        if (!class_exists(\Document::class)) {
            throw new \RuntimeException('OpenEMR document service not loaded');
        }
        $document = new \Document();
        $error = $document->createDocument($pid, $categoryId, $fileName, $mime, $bytes, '', 1, $ownerId);
        $id = (int)$document->get_id();
        if ($error !== '' || $id <= 0) {
            throw new \RuntimeException('Document not saved: ' . mb_substr((string)$error, 0, 120));
        }
        return $id;
    }
}
