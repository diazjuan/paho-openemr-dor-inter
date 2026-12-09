<?php

/**
 * Database access for paio_dor_document_seen: one row per chart and listed
 * document. Slice 09 reads first_seen_at for the "Nuevo" marker. Bound
 * parameters only; column names come from constants.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

class DocumentSeenRepository
{
    public const TABLE = 'paio_dor_document_seen';

    /** Rows read per chart; matches the searchset bound of DocumentReferenceParser. */
    public const MAX_ROWS = DocumentReferenceParser::MAX_ENTRIES * 2;

    /**
     * Insert the row on the first listing, refresh it on later ones. The
     * organization and bundle id are kept when the new value is empty.
     *
     * @param int             $pid      patient_data.pid.
     * @param NetworkDocument $document Listed document; documentId must be set.
     * @return void
     * @throws \InvalidArgumentException When pid or documentId is missing.
     * @throws \RuntimeException         When the statement fails.
     */
    public function record(int $pid, NetworkDocument $document): void
    {
        if ($pid <= 0 || $document->documentId === '') {
            throw new \InvalidArgumentException('pid and documentId are required');
        }
        $sql = 'INSERT INTO ' . self::TABLE . ' (pid, document_id, index_id, type_code, status, issuing_org, document_date, first_seen_at, last_seen_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
            . ' ON DUPLICATE KEY UPDATE index_id = VALUES(index_id), type_code = VALUES(type_code), status = VALUES(status),'
            . ' issuing_org = COALESCE(NULLIF(VALUES(issuing_org), \'\'), issuing_org), document_date = VALUES(document_date), last_seen_at = NOW()';
        $result = sqlStatement($sql, [
            $pid,
            $document->documentId,
            self::nullIfEmpty($document->indexId),
            self::nullIfEmpty($document->typeCode),
            self::nullIfEmpty($document->status),
            self::nullIfEmpty($document->organization),
            self::serverTime($document->date),
        ]);
        if ($result === false) {
            throw new \RuntimeException('Document seen row not written');
        }
    }

    /**
     * Store what a retrieve learnt: the Bundle id and the organization.
     *
     * @param int    $pid          patient_data.pid.
     * @param string $documentId   Mediator retrieval id.
     * @param string $bundleId     Bundle.id of the retrieved document.
     * @param string $organization Issuing organization name; '' keeps the stored one.
     * @return void
     * @throws \RuntimeException When the statement fails.
     */
    public function rememberRetrieved(int $pid, string $documentId, string $bundleId, string $organization): void
    {
        $sql = 'UPDATE ' . self::TABLE . ' SET bundle_id = COALESCE(NULLIF(?, \'\'), bundle_id),'
            . ' issuing_org = COALESCE(NULLIF(?, \'\'), issuing_org) WHERE pid = ? AND document_id = ?';
        if (sqlStatement($sql, [$bundleId, $organization, $pid, $documentId]) === false) {
            throw new \RuntimeException('Document seen row not updated');
        }
    }

    /**
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @return array|null The row, null when this document was never listed for this chart.
     */
    public function find(int $pid, string $documentId): ?array
    {
        if ($pid <= 0 || $documentId === '') {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . ' WHERE pid = ? AND document_id = ?', [$pid, $documentId]);
        return is_array($row) && !empty($row['id']) ? $row : null;
    }

    /**
     * @param int $pid patient_data.pid.
     * @return array<string, string> documentId => stored organization name (non-empty only).
     */
    public function organizations(int $pid): array
    {
        $map = [];
        if ($pid <= 0) {
            return $map;
        }
        $result = sqlStatement('SELECT document_id, issuing_org FROM ' . self::TABLE . " WHERE pid = ? AND issuing_org IS NOT NULL AND issuing_org <> '' LIMIT " . self::MAX_ROWS, [$pid]);
        while ($result !== false && ($row = sqlFetchArray($result))) {
            $map[(string)$row['document_id']] = (string)$row['issuing_org'];
        }
        return $map;
    }

    /**
     * @param string $date FHIR date or instant.
     * @return string|null "Y-m-d H:i:s" in the server time zone, null when unreadable.
     */
    public static function serverTime(string $date): ?string
    {
        if ($date === '') {
            return null;
        }
        $time = strtotime($date);
        return $time === false ? null : date('Y-m-d H:i:s', $time);
    }

    private static function nullIfEmpty(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
