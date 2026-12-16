<?php

/**
 * Database access for paio_dor_publication: one row per publication attempt
 * (spec "Module-Owned Tables"). Bound parameters only; column names come from
 * constants. Messages and issues are scrubbed with AuditService::scrub() so a
 * token or secret echoed by the platform is never stored.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;

class PublicationRepository
{
    public const TABLE = 'paio_dor_publication';
    public const STATUS_OK = 'ok';
    public const STATUS_ERROR = 'error';

    /** Column sizes from features/11-publish/schema.sql. */
    public const MAX_MESSAGE = 255;

    /** Values of column doc_type (issue 25): patient summary, case notification, oncology document. */
    public const DOC_TYPES = ['IPS', 'ECR', 'ONCO'];
    public const MAX_ISSUES = 50;
    public const MAX_ISSUES_JSON = 60000;

    /** Columns an attempt may set, in insert order. */
    public const FIELDS = [
        'pid', 'encounter', 'user_id', 'status', 'http_status', 'index_id', 'bundle_id', 'document_id',
        'document_identifier', 'master_identifier', 'replaced_index_id', 'message', 'outcome_issues', 'request_hash', 'submit_key', 'doc_type',
    ];

    /**
     * @param array $attempt FIELDS keys; outcome_issues is a list of issues (encoded here). Missing keys store NULL.
     * @return int New row id.
     * @throws \InvalidArgumentException When pid is not positive or status is unknown.
     * @throws \RuntimeException         When the insert fails.
     */
    public function insert(array $attempt): int
    {
        if ((int)($attempt['pid'] ?? 0) <= 0) {
            throw new \InvalidArgumentException('pid is required');
        }
        if (!in_array($attempt['status'] ?? '', [self::STATUS_OK, self::STATUS_ERROR], true)) {
            throw new \InvalidArgumentException('status must be ok or error');
        }
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[] = self::value($field, $attempt[$field] ?? null);
        }
        $sql = 'INSERT INTO ' . self::TABLE . ' (' . implode(', ', self::FIELDS) . ', attempted_at) VALUES ('
            . implode(', ', array_fill(0, count(self::FIELDS), '?')) . ', NOW())';
        $id = (int)sqlInsert($sql, $values);
        if ($id <= 0) {
            throw new \RuntimeException('Publication row not written');
        }
        return $id;
    }

    /**
     * Store what Verificar found. Ids are filled only where the row has none.
     *
     * @param int    $id         Row id.
     * @param bool   $ok         Verification result.
     * @param string $message    English summary.
     * @param array  $ids        index_id, bundle_id, document_id learnt; '' leaves the column as is.
     * @return void
     * @throws \RuntimeException When the update fails.
     */
    public function recordVerification(int $id, bool $ok, string $message, array $ids): void
    {
        $sql = 'UPDATE ' . self::TABLE . ' SET verify_status = ?, verify_message = ?, verified_at = NOW(),'
            . ' index_id = COALESCE(index_id, NULLIF(?, \'\')), bundle_id = COALESCE(bundle_id, NULLIF(?, \'\')),'
            . ' document_id = COALESCE(document_id, NULLIF(?, \'\')) WHERE id = ?';
        $params = [
            $ok ? self::STATUS_OK : self::STATUS_ERROR,
            self::text($message),
            (string)($ids['index_id'] ?? ''),
            (string)($ids['bundle_id'] ?? ''),
            (string)($ids['document_id'] ?? ''),
            $id,
        ];
        if (sqlStatement($sql, $params) === false) {
            throw new \RuntimeException('Publication row not updated');
        }
    }

    /**
     * @param int $id  Row id.
     * @param int $pid Expected patient; the row of another chart is not returned.
     * @return array|null Row with outcome_issues decoded, null when absent.
     */
    public function find(int $id, int $pid): ?array
    {
        if ($id <= 0 || $pid <= 0) {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . ' WHERE id = ? AND pid = ?', [$id, $pid]);
        return is_array($row) && isset($row['id']) ? self::decode($row) : null;
    }

    /**
     * @param int $pid   patient_data.pid.
     * @param int          $limit 1 to 100.
     * @param list<string> $types DOC_TYPES values to list; default only the IPS (issue 25).
     * @return list<array> Newest first; empty for no known type.
     */
    public function history(int $pid, int $limit, array $types = ['IPS']): array
    {
        $types = array_values(array_intersect($types, self::DOC_TYPES));
        if ($pid <= 0 || $types === []) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $marks = implode(', ', array_fill(0, count($types), '?'));
        return $this->rows('SELECT * FROM ' . self::TABLE . ' WHERE pid = ? AND doc_type IN (' . $marks . ') ORDER BY attempted_at DESC, id DESC LIMIT ' . $limit, array_merge([$pid], $types));
    }

    /**
     * @param int $limit 1 to 50.
     * @return list<array> Newest attempts of every patient, with fname, lname, ss and pubpid of the chart.
     */
    public function latest(int $limit): array
    {
        $limit = max(1, min(50, $limit));
        $sql = 'SELECT p.*, pd.fname, pd.lname, pd.ss, pd.pubpid, l.identifier_value'
            . ' FROM ' . self::TABLE . ' p JOIN patient_data pd ON pd.pid = p.pid'
            . ' LEFT JOIN paio_dor_patient_link l ON l.pid = p.pid'
            . ' ORDER BY p.attempted_at DESC, p.id DESC LIMIT ' . $limit;
        return $this->rows($sql, []);
    }

    /**
     * @param string $submitKey Key of the Publicar form (32 hex characters).
     * @return array|null The attempt already made with this key, null when none.
     */
    public function findBySubmitKey(string $submitKey): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $submitKey) !== 1) {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . ' WHERE submit_key = ?', [$submitKey]);
        return is_array($row) && isset($row['id']) ? self::decode($row) : null;
    }

    /**
     * Take the per-chart publish lock without waiting (MariaDB named lock,
     * released at the end of the request at the latest).
     *
     * @param int $pid patient_data.pid.
     * @return bool True when this request holds the lock; false when another publish of this chart runs.
     */
    public function lock(int $pid): bool
    {
        $row = sqlQuery('SELECT GET_LOCK(CONCAT(DATABASE(), \'.\', ?), 0) AS got', [self::lockName($pid)]);
        return is_array($row) && (int)($row['got'] ?? 0) === 1;
    }

    /**
     * @param int $pid patient_data.pid.
     * @return void
     */
    public function unlock(int $pid): void
    {
        $row = sqlQuery('SELECT RELEASE_LOCK(CONCAT(DATABASE(), \'.\', ?)) AS released', [self::lockName($pid)]);
        if (!is_array($row) || (int)($row['released'] ?? 0) !== 1) {
            error_log('[PAIO DOR] Publish lock of pid ' . $pid . ' was not held at release');
        }
    }

    private static function lockName(int $pid): string
    {
        return 'paio_dor_publish_' . $pid;
    }

    /**
     * Last successful publication of a chart (replace target of slice 13).
     *
     * @param int $pid patient_data.pid.
     * @return array|null Row, null when the chart has no ok publication with an index_id.
     */
    public function lastSuccessful(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . " WHERE pid = ? AND status = ? AND index_id IS NOT NULL AND doc_type = 'IPS'"
            . ' ORDER BY attempted_at DESC, id DESC LIMIT 1', [$pid, self::STATUS_OK]);
        return is_array($row) && isset($row['id']) ? self::decode($row) : null;
    }

    private function rows(string $sql, array $params): array
    {
        $result = sqlStatement($sql, $params);
        $rows = [];
        while ($result && ($row = sqlFetchArray($result))) {
            $rows[] = self::decode($row);
        }
        return $rows;
    }

    private static function decode(array $row): array
    {
        $issues = json_decode((string)($row['outcome_issues'] ?? ''), true, 8);
        $row['outcome_issues'] = is_array($issues) ? $issues : [];
        return $row;
    }

    private static function value(string $field, mixed $value): mixed
    {
        return match ($field) {
            'pid', 'user_id', 'http_status' => (int)$value,
            'encounter' => ($value !== null && (int)$value > 0) ? (int)$value : null,
            'message' => self::text((string)$value),
            'doc_type' => in_array($value, self::DOC_TYPES, true) ? $value : 'IPS',
            'outcome_issues' => self::issuesJson(is_array($value) ? $value : []),
            default => ($value === null || $value === '') ? null : mb_substr((string)$value, 0, 128),
        };
    }

    private static function text(string $text): string
    {
        return mb_substr(AuditService::scrub($text), 0, self::MAX_MESSAGE);
    }

    /** @return string|null JSON of at most MAX_ISSUES scrubbed issues; NULL when none. */
    private static function issuesJson(array $issues): ?string
    {
        if ($issues === []) {
            return null;
        }
        $clean = [];
        foreach (array_slice($issues, 0, self::MAX_ISSUES) as $issue) {
            $clean[] = array_map(static fn($v): string => AuditService::scrub((string)$v), array_intersect_key((array)$issue, array_flip(['severity', 'code', 'diagnostics', 'expression'])));
        }
        $json = (string)json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        while (strlen($json) > self::MAX_ISSUES_JSON && count($clean) > 1) {
            array_pop($clean);
            $json = (string)json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return $json;
    }
}
