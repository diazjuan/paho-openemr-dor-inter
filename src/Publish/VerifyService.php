<?php

/**
 * "Verificar" of one publication (round trip): ITI-67 for the patient with
 * type 60591-5 and status current, finds the DocumentReference sent (by
 * masterIdentifier, else by index_id), then ITI-68 for its documentId and
 * checks that the retrieved Bundle carries the document identifier sent and
 * the patient's national identifier. Read only on the platform; the ids
 * learnt are written to the publication row.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRegistryService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRetrieveService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NetworkDocument;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsCodes;

final class VerifyService
{
    public const OK = 'Verified: the network returns the document that was sent.';
    public const NOT_LISTED = 'The document is not listed by the document search (ITI-67) yet.';
    public const MISMATCH = 'The retrieved document does not match what was sent.';
    public const NO_DOCUMENT_ID = 'The index entry has no retrieval id; the document cannot be retrieved.';
    public const NOT_PUBLISHED = 'Only a successful publication can be verified.';
    public const NO_IDENTIFIER = 'The patient has no national identifier; the search needs one.';
    public const CALL_FAILED = 'The verification call to the platform failed.';
    public const ALL = [self::OK, self::NOT_LISTED, self::MISMATCH, self::NO_DOCUMENT_ID, self::NOT_PUBLISHED, self::NO_IDENTIFIER, self::CALL_FAILED];

    /** Check labels (English sources for xl()). */
    public const CHECK_LISTED = 'Listed by ITI-67 (type 60591-5, status current)';
    public const CHECK_TYPE = 'Document type';
    public const CHECK_STATUS = 'Index status';
    public const CHECK_RETRIEVED = 'Retrieved by ITI-68';
    public const CHECK_IDENTIFIER = 'Document identifier';
    public const CHECK_PATIENT = 'Patient identifier';
    public const CHECKS = [self::CHECK_LISTED, self::CHECK_TYPE, self::CHECK_STATUS, self::CHECK_RETRIEVED, self::CHECK_IDENTIFIER, self::CHECK_PATIENT];

    private DocumentRegistryService $registry;
    private DocumentRetrieveService $retriever;

    public function __construct(DocumentRegistryService $registry, DocumentRetrieveService $retriever)
    {
        $this->registry = $registry;
        $this->retriever = $retriever;
    }

    /**
     * @param array      $row        paio_dor_publication row.
     * @param array|null $identifier Patient national identifier {system, value}; null when none.
     * @return array{ok: bool, message: string, checks: list<array{label: string, ok: bool, value: string}>,
     *               ids: array{index_id: string, bundle_id: string, document_id: string}}
     * @throws \OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException On a non-2xx answer.
     * @throws \OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException On network, timeout, TLS or token failure.
     */
    public function verify(array $row, ?array $identifier): array
    {
        $ids = ['index_id' => '', 'bundle_id' => '', 'document_id' => ''];
        if (($row['status'] ?? '') !== PublicationRepository::STATUS_OK) {
            return self::result(false, self::NOT_PUBLISHED, [], $ids);
        }
        if ($identifier === null || ($identifier['value'] ?? '') === '') {
            return self::result(false, self::NO_IDENTIFIER, [], $ids);
        }
        $found = self::find($this->registry->search((string)$identifier['system'], (string)$identifier['value'], ['IPS'], 'current'), $row);
        $checks = [self::check(self::CHECK_LISTED, $found !== null, $found?->indexId ?? '')];
        if ($found === null) {
            return self::result(false, self::NOT_LISTED, $checks, $ids);
        }
        $ids['index_id'] = $found->indexId;
        $ids['document_id'] = $found->documentId !== '' ? $found->documentId : (string)($row['document_id'] ?? '');
        $checks[] = self::check(self::CHECK_TYPE, $found->typeCode === IpsCodes::DOCUMENT_TYPE_CODE, $found->typeCode);
        $checks[] = self::check(self::CHECK_STATUS, $found->status === 'current', $found->status);
        if ($ids['document_id'] === '') {
            return self::result(false, self::NO_DOCUMENT_ID, $checks, $ids);
        }
        $bundle = $this->retriever->retrieve($ids['document_id']);
        $ids['bundle_id'] = is_string($bundle['id'] ?? null) ? $bundle['id'] : '';
        $checks[] = self::check(self::CHECK_RETRIEVED, true, $ids['document_id']);
        $sentIdentifier = (string)($row['document_identifier'] ?? '');
        $gotIdentifier = (string)($bundle['identifier']['value'] ?? '');
        $checks[] = self::check(self::CHECK_IDENTIFIER, $sentIdentifier !== '' && $gotIdentifier === $sentIdentifier, $gotIdentifier);
        $checks[] = self::check(self::CHECK_PATIENT, self::hasPatient($bundle, $identifier), (string)$identifier['value']);
        $ok = !in_array(false, array_column($checks, 'ok'), true);
        return self::result($ok, $ok ? self::OK : self::MISMATCH, $checks, $ids);
    }

    /**
     * @param list<NetworkDocument> $documents ITI-67 result.
     * @param array                 $row       Publication row.
     * @return NetworkDocument|null The entry sent: same masterIdentifier, else same index id.
     */
    private static function find(array $documents, array $row): ?NetworkDocument
    {
        $master = (string)($row['master_identifier'] ?? '');
        $index = (string)($row['index_id'] ?? '');
        foreach ($documents as $document) {
            if ($master !== '' && $document->masterIdentifier === $master) {
                return $document;
            }
        }
        foreach ($documents as $document) {
            if ($index !== '' && $document->indexId === $index) {
                return $document;
            }
        }
        return null;
    }

    private static function hasPatient(array $bundle, array $identifier): bool
    {
        foreach ((array)($bundle['entry'] ?? []) as $entry) {
            $resource = is_array($entry) ? ($entry['resource'] ?? null) : null;
            if (!is_array($resource) || ($resource['resourceType'] ?? null) !== 'Patient') {
                continue;
            }
            foreach ((array)($resource['identifier'] ?? []) as $id) {
                if (is_array($id) && ($id['system'] ?? null) === $identifier['system'] && ($id['value'] ?? null) === $identifier['value']) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function check(string $label, bool $ok, string $value): array
    {
        return ['label' => $label, 'ok' => $ok, 'value' => $value];
    }

    private static function result(bool $ok, string $message, array $checks, array $ids): array
    {
        return ['ok' => $ok, 'message' => $message, 'checks' => $checks, 'ids' => $ids];
    }
}
