<?php

/**
 * Appends rows to paio_dor_audit: who did what, on which patient, with what
 * outcome (spec "Errors": every failure writes an audit row).
 *
 * Messages are scrubbed before storage: bearer tokens, JWT-shaped strings and
 * "client_secret" values are replaced, so a careless caller cannot leak a
 * credential into the table. Callers must still never pass secrets.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit;

final class AuditService
{
    public const TABLE = 'paio_dor_audit';

    public const OUTCOME_OK = 'ok';
    public const OUTCOME_ERROR = 'error';

    /** Column sizes from features/01-base/schema.sql. */
    public const MAX_ACTION = 64;
    public const MAX_TARGET = 128;
    public const MAX_MESSAGE = 255;

    /** Rows deleted per purge call, so one page load never runs a long delete. */
    public const PURGE_BATCH = 5000;

    /**
     * Record one action.
     *
     * @param string      $action   Short verb, for example "connection_test", "settings_save".
     * @param string      $outcome  OUTCOME_OK or OUTCOME_ERROR.
     * @param int|null    $userId   users.id of the actor, null for system actions.
     * @param int|null    $pid      Patient, when the action concerns one.
     * @param string|null $targetId Platform id involved (index_id, document_id...), never a token.
     * @param string      $message  Short English or Spanish note.
     * @return int New row id, 0 when the insert failed (logged, never thrown, so
     *             an audit failure does not hide the user's real result).
     * @throws \InvalidArgumentException When action or outcome is invalid.
     */
    public static function record(string $action, string $outcome, ?int $userId, ?int $pid = null, ?string $targetId = null, string $message = ''): int
    {
        if ($action === '' || strlen($action) > self::MAX_ACTION) {
            throw new \InvalidArgumentException('Audit action must be 1 to 64 characters');
        }
        if (!in_array($outcome, [self::OUTCOME_OK, self::OUTCOME_ERROR], true)) {
            throw new \InvalidArgumentException('Audit outcome must be ok or error');
        }
        try {
            return (int)sqlInsert(
                'INSERT INTO ' . self::TABLE . ' (user_id, action, pid, target_id, outcome, message) VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    $action,
                    ($pid !== null && $pid > 0) ? $pid : null,
                    $targetId === null ? null : mb_substr(self::scrub($targetId), 0, self::MAX_TARGET),
                    $outcome,
                    mb_substr(self::scrub($message), 0, self::MAX_MESSAGE),
                ]
            );
        } catch (\Throwable $e) {
            error_log('[PAIO DOR] Audit insert failed for action ' . $action . ': ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Delete rows older than the retention period, at most PURGE_BATCH per call.
     *
     * @param int $retentionDays Setting audit_retention_days; values below 1 disable purging.
     * @return bool True when the statement ran (or purging is disabled).
     */
    public static function purgeExpired(int $retentionDays): bool
    {
        if ($retentionDays < 1) {
            return true;
        }
        try {
            sqlStatement(
                'DELETE FROM ' . self::TABLE . ' WHERE created_at < (NOW() - INTERVAL ? DAY) LIMIT ' . self::PURGE_BATCH,
                [$retentionDays]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[PAIO DOR] Audit purge failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Replace credential-shaped substrings.
     *
     * @param string $text Any text.
     * @return string Text with tokens and secrets masked.
     */
    public static function scrub(string $text): string
    {
        $patterns = [
            '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer [masked]',
            '/eyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]*/' => '[masked-jwt]',
            '/("?(client_secret|access_token)"?\s*[:=]\s*)"?[^",\s}]+"?/i' => '$1[masked]',
        ];
        $result = preg_replace(array_keys($patterns), array_values($patterns), $text);
        return $result ?? '';
    }
}
