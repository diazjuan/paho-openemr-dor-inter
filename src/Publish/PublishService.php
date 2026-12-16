<?php

/**
 * ITI-65 Provide Document Bundle (spec F5 steps 5 and 6): wraps the
 * previewed document in the transaction, posts it to {base}{publish path}
 * through DorHttpClient (fresh token; one refresh and retry on 401), reads
 * the answer and stores one paio_dor_publication row per attempt, success
 * or error, plus one audit row.
 *
 * Double submit: a form key already used returns the earlier attempt, and a
 * per-chart named lock refuses a second publish while one is running.
 * Nothing secret is stored: no token, no body, only a SHA-256 of the body.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;

final class PublishService
{
    public const AUDIT_ACTION = 'ips_publish';

    /** Outcomes of publish(). */
    public const DONE = 'done';
    public const DUPLICATE = 'duplicate';
    public const BUSY = 'busy';

    private DorHttpClient $client;
    private PublicationRepository $repository;
    private TransactionBuilder $builder;

    public function __construct(DorHttpClient $client, PublicationRepository $repository, TransactionBuilder $builder)
    {
        $this->client = $client;
        $this->repository = $repository;
        $this->builder = $builder;
    }

    /**
     * @param array $attempt pid (int > 0), user_id (int), encounter (?int), document (BundleNPSDO array),
     *                       can_publish (bool, from IpsPreview), submit_key (32 hex), timestamp (ISO 8601),
     *                       republish_mode (RepublishPolicy mode; missing means add, issue 13),
     *                       doc_type (issue 25: null or missing is the IPS; otherwise profile, code, display
     *                       and key of the DocumentReference type, never replaced).
     * @return array{outcome: string, id: int, ok: bool} id of the stored (or earlier) attempt; 0 when BUSY.
     * @throws \InvalidArgumentException When pid is not positive or submit_key is malformed.
     * @throws \RuntimeException         When the row cannot be written.
     */
    public function publish(array $attempt): array
    {
        $pid = (int)($attempt['pid'] ?? 0);
        $key = (string)($attempt['submit_key'] ?? '');
        if ($pid <= 0 || preg_match('/^[a-f0-9]{32}$/', $key) !== 1) {
            throw new \InvalidArgumentException('pid and a 32 character submit key are required');
        }
        $earlier = $this->repository->findBySubmitKey($key);
        if ($earlier !== null) {
            return ['outcome' => self::DUPLICATE, 'id' => (int)$earlier['id'], 'ok' => $earlier['status'] === PublicationRepository::STATUS_OK];
        }
        if (!$this->repository->lock($pid)) {
            return ['outcome' => self::BUSY, 'id' => 0, 'ok' => false];
        }
        try {
            // Read under the lock so two publications of one chart cannot replace the same document.
            // Only an IPS replaces an earlier IPS; notifications and oncology documents stand alone (guide).
            $attempt['replaces_index_id'] = RepublishPolicy::replaceTarget(
                is_array($attempt['doc_type'] ?? null) ? RepublishPolicy::MODE_ADD : (string)($attempt['republish_mode'] ?? RepublishPolicy::MODE_ADD),
                $this->repository,
                $pid
            );
            $row = $this->attempt($attempt);
            $row['doc_type'] = is_array($attempt['doc_type'] ?? null) ? (string)$attempt['doc_type']['key'] : 'IPS';
            $row += ['pid' => $pid, 'user_id' => (int)($attempt['user_id'] ?? 0), 'encounter' => $attempt['encounter'] ?? null, 'submit_key' => $key];
            $id = $this->repository->insert($row);
        } finally {
            $this->repository->unlock($pid);
        }
        $ok = $row['status'] === PublicationRepository::STATUS_OK;
        AuditService::record(
            self::AUDIT_ACTION,
            $ok ? AuditService::OUTCOME_OK : AuditService::OUTCOME_ERROR,
            (int)($attempt['user_id'] ?? 0),
            $pid,
            ($row['index_id'] ?? '') !== '' ? (string)$row['index_id'] : null,
            'HTTP ' . (int)$row['http_status'] . ' ' . $row['message'] . ' (publication ' . $id . ')'
        );
        return ['outcome' => self::DONE, 'id' => $id, 'ok' => $ok];
    }

    /**
     * @return array Row values without pid, user_id, encounter and submit_key.
     */
    private function attempt(array $attempt): array
    {
        $document = is_array($attempt['document'] ?? null) ? $attempt['document'] : [];
        $base = ['document_identifier' => (string)($document['identifier']['value'] ?? '')];
        if (empty($attempt['can_publish'])) {
            return $base + self::error(PublishMessages::BLOCKED, 0, []);
        }
        try {
            $docType = is_array($attempt['doc_type'] ?? null) ? $attempt['doc_type'] : null;
            $transaction = $this->builder->build($document, (string)$attempt['timestamp'], $docType === null ? ($attempt['replaces_index_id'] ?? null) : null, $docType);
        } catch (\InvalidArgumentException $e) {
            $message = $this->builder->hasSender() ? PublishMessages::INVALID_DOCUMENT : PublishMessages::NO_SENDER;
            return $base + self::error($message, 0, [['severity' => 'error', 'code' => 'invalid', 'diagnostics' => $e->getMessage(), 'expression' => '']]);
        }
        $body = (string)json_encode($transaction['bundle'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $base['master_identifier'] = $transaction['master_identifier'];
        $base['document_identifier'] = $transaction['document_identifier'];
        $base['replaced_index_id'] = $attempt['replaces_index_id'] ?? null;
        $base['request_hash'] = hash('sha256', $body);
        try {
            $response = $this->client->post(ConnectionSettings::PUBLISH, $body);
        } catch (DorClientException $e) {
            error_log('[PAIO DOR] Publish failed: ' . AuditService::scrub($e->getMessage()));
            $text = PublishMessages::forClientError($e);
            return $base + self::error($text['message'], $e->httpStatus, $text['issues']);
        }
        $parsed = TransactionResponseParser::parse($response->status, $response->body);
        return $base + [
            'status' => $parsed['ok'] ? PublicationRepository::STATUS_OK : PublicationRepository::STATUS_ERROR,
            'http_status' => $response->status,
            'index_id' => $parsed['index_id'],
            'bundle_id' => $parsed['bundle_id'],
            'document_id' => $parsed['document_id'],
            'message' => PublishMessages::forResponse($parsed),
            'outcome_issues' => $parsed['issues'],
        ];
    }

    private static function error(string $message, int $httpStatus, array $issues): array
    {
        return [
            'status' => PublicationRepository::STATUS_ERROR,
            'http_status' => $httpStatus,
            'message' => $message,
            'outcome_issues' => $issues,
        ];
    }
}
