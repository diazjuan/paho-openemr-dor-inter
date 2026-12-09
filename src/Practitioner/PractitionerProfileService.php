<?php

/**
 * Practitioner profiles (D11, D12): reads and writes paio_dor_practitioner
 * and gives later slices what PractitionerDO needs.
 *
 * OpenEMR user fields (npi, taxonomy, specialty) are not reused; only
 * users.fname and users.lname are read, for given and family names.
 * A user with no identifier is reported through "problems", never filled
 * with a made-up value. An empty specialty falls back to the default
 * specialty setting and is flagged as defaulted.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Practitioner;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class PractitionerProfileService
{
    public const TABLE = 'paio_dor_practitioner';

    /** Upper bound on listed users; an OpenEMR instance of one hospital stays well below it. */
    public const MAX_USERS = 2000;

    /** Audit action of a save. */
    public const AUDIT_ACTION = 'practitioner_save';

    /** Problem codes returned by profile() and missingProfiles(). */
    public const PROBLEM_UNKNOWN_USER = 'unknown_user';
    public const PROBLEM_NO_PROFILE = 'no_profile';
    public const PROBLEM_NO_IDENTIFIER = 'no_identifier';
    public const PROBLEM_NO_SYSTEM = 'no_system';

    /** Users who can author documents: authorized, active, with a login name. */
    private const AUTHOR_FILTER = "u.authorized = 1 AND u.active = 1 AND u.username IS NOT NULL AND u.username <> ''";

    private SettingsService $settings;

    public function __construct(SettingsService $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Authorized active users with their profile columns, for the Profesionales screen.
     *
     * @return list<array{user_id: int, username: string, fname: string, lname: string,
     *               id_type: ?string, id_value: ?string, specialty_code: ?string,
     *               second_surname: ?string, has_profile: bool, updated_at: ?string}>
     */
    public function listAuthors(): array
    {
        $result = sqlStatement(
            'SELECT u.id, u.username, u.fname, u.lname, p.id AS profile_id, p.id_type, p.id_value, p.specialty_code, p.second_surname, p.updated_at'
            . ' FROM users u LEFT JOIN ' . self::TABLE . ' p ON p.user_id = u.id'
            . ' WHERE ' . self::AUTHOR_FILTER . ' ORDER BY u.lname, u.fname, u.id LIMIT ' . self::MAX_USERS
        );
        $rows = [];
        for ($i = 0; $i < self::MAX_USERS; $i++) {
            $row = sqlFetchArray($result);
            if (!is_array($row)) {
                break;
            }
            $rows[] = [
                'user_id' => (int)$row['id'],
                'username' => (string)$row['username'],
                'fname' => (string)($row['fname'] ?? ''),
                'lname' => (string)($row['lname'] ?? ''),
                'id_type' => self::nullable($row['id_type'] ?? null),
                'id_value' => self::nullable($row['id_value'] ?? null),
                'specialty_code' => self::nullable($row['specialty_code'] ?? null),
                'second_surname' => self::nullable($row['second_surname'] ?? null),
                'has_profile' => !empty($row['profile_id']),
                'updated_at' => self::nullable($row['updated_at'] ?? null),
            ];
        }
        return $rows;
    }

    /**
     * Profile of one user, shaped for PractitionerDO.
     *
     * @param int $userId users.id.
     * @return array{user_id: int, username: string, given: string, family: string,
     *     complete: bool, problems: list<string>,
     *     identifier: ?array{type: string, type_display: string, type_system: string, system: string, value: string},
     *     specialty: ?array{code: string, display: string, system: string, defaulted: bool},
     *     second_surname: ?string}
     *   complete is true only when problems is empty. identifier and specialty are
     *   null when there is no profile row. No exception for missing data.
     * @throws \InvalidArgumentException When $userId is not positive.
     */
    public function profile(int $userId): array
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('User id must be positive');
        }
        $row = sqlQuery(
            'SELECT u.id, u.username, u.fname, u.lname, p.id AS profile_id, p.id_type, p.id_value, p.specialty_code, p.second_surname'
            . ' FROM users u LEFT JOIN ' . self::TABLE . ' p ON p.user_id = u.id WHERE u.id = ?',
            [$userId]
        );
        $profile = [
            'user_id' => $userId, 'username' => '', 'given' => '', 'family' => '',
            'complete' => false, 'problems' => [], 'identifier' => null, 'specialty' => null, 'second_surname' => null,
        ];
        if (!is_array($row) || empty($row['id'])) {
            $profile['problems'][] = self::PROBLEM_UNKNOWN_USER;
            return $profile;
        }
        $profile['username'] = (string)$row['username'];
        $profile['given'] = trim((string)($row['fname'] ?? ''));
        $profile['family'] = trim((string)($row['lname'] ?? ''));
        if (empty($row['profile_id'])) {
            $profile['problems'][] = self::PROBLEM_NO_PROFILE;
            return $profile;
        }
        $profile['identifier'] = $this->identifier(self::nullable($row['id_type']), self::nullable($row['id_value']), $profile['problems']);
        $profile['specialty'] = $this->specialty(self::nullable($row['specialty_code']));
        $profile['second_surname'] = self::nullable($row['second_surname']);
        $profile['complete'] = $profile['problems'] === [];
        return $profile;
    }

    /**
     * Authorized active users whose profile cannot produce a valid PractitionerDO.
     *
     * @return list<array{user_id: int, username: string, name: string, problems: list<string>}>
     */
    public function missingProfiles(): array
    {
        $missing = [];
        foreach ($this->listAuthors() as $row) {
            $problems = [];
            if (!$row['has_profile']) {
                $problems[] = self::PROBLEM_NO_PROFILE;
            } else {
                $this->identifier($row['id_type'], $row['id_value'], $problems);
            }
            if ($problems !== []) {
                $missing[] = [
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'name' => trim($row['fname'] . ' ' . $row['lname']),
                    'problems' => $problems,
                ];
            }
        }
        return $missing;
    }

    /**
     * Validate and store one profile, then write an audit row (ok or error).
     *
     * @param int   $userId  users.id of the practitioner; must be an authorized active user.
     * @param array $input   Fields of PractitionerValidator::FIELDS as submitted.
     * @param int   $actorId users.id of the editor.
     * @return array{errors: array<string, string>, values: array<string, ?string>}
     *         errors: field => English message, empty on success; nothing stored when not empty.
     * @throws \InvalidArgumentException When $userId or $actorId is not positive.
     */
    public function save(int $userId, array $input, int $actorId): array
    {
        if ($userId <= 0 || $actorId <= 0) {
            throw new \InvalidArgumentException('User and actor ids must be positive');
        }
        $checked = PractitionerValidator::check($input);
        if ($checked['errors'] === [] && !$this->isAuthor($userId)) {
            $checked['errors']['user_id'] = 'This user cannot author documents.';
        }
        if ($checked['errors'] !== []) {
            AuditService::record(self::AUDIT_ACTION, AuditService::OUTCOME_ERROR, $actorId, null, 'user:' . $userId,
                'Invalid: ' . implode(', ', array_keys($checked['errors'])));
            return $checked;
        }
        $this->store($userId, $checked['values'], $actorId);
        $values = $checked['values'];
        AuditService::record(self::AUDIT_ACTION, AuditService::OUTCOME_OK, $actorId, null, 'user:' . $userId,
            'Saved: type ' . ($values['id_type'] ?? '-') . ', specialty ' . ($values['specialty_code'] ?? '-'));
        return $checked;
    }

    private function isAuthor(int $userId): bool
    {
        $row = sqlQuery('SELECT u.id FROM users u WHERE u.id = ? AND ' . self::AUTHOR_FILTER, [$userId]);
        return is_array($row) && !empty($row['id']);
    }

    /**
     * Insert or update the single row of the user. The unique key on user_id
     * keeps one row per user even if two saves race.
     */
    private function store(int $userId, array $values, int $actorId): void
    {
        $params = [$values['id_type'], $values['id_value'], $values['specialty_code'], $values['second_surname'], $actorId];
        $existing = sqlQuery('SELECT id FROM ' . self::TABLE . ' WHERE user_id = ?', [$userId]);
        if (is_array($existing) && !empty($existing['id'])) {
            sqlStatement(
                'UPDATE ' . self::TABLE . ' SET id_type = ?, id_value = ?, specialty_code = ?, second_surname = ?, updated_by = ? WHERE user_id = ?',
                array_merge($params, [$userId])
            );
            return;
        }
        sqlInsert(
            'INSERT INTO ' . self::TABLE . ' (id_type, id_value, specialty_code, second_surname, updated_by, user_id) VALUES (?, ?, ?, ?, ?, ?)',
            array_merge($params, [$userId])
        );
    }

    /**
     * @param list<string> $problems Receives NO_IDENTIFIER or NO_SYSTEM.
     */
    private function identifier(?string $type, ?string $value, array &$problems): ?array
    {
        if ($type === null || $value === null || !isset(PractitionerCodes::ID_TYPE_DISPLAY[$type])) {
            $problems[] = self::PROBLEM_NO_IDENTIFIER;
            return null;
        }
        $system = (string)$this->settings->get(PractitionerCodes::ID_TYPE_SYSTEM_SETTING[$type]);
        if ($system === '') {
            $problems[] = self::PROBLEM_NO_SYSTEM;
        }
        return [
            'type' => $type,
            'type_display' => PractitionerCodes::ID_TYPE_DISPLAY[$type],
            'type_system' => PractitionerCodes::ID_TYPE_SYSTEM,
            'system' => $system,
            'value' => $value,
        ];
    }

    private function specialty(?string $code): array
    {
        $defaulted = $code === null || !isset(PractitionerCodes::SPECIALTY_DISPLAY[$code]);
        if ($defaulted) {
            $code = (string)$this->settings->get(PractitionerCodes::DEFAULT_SPECIALTY_SETTING);
        }
        return [
            'code' => $code,
            'display' => PractitionerCodes::SPECIALTY_DISPLAY[$code] ?? $code,
            'system' => PractitionerCodes::SPECIALTY_SYSTEM,
            'defaulted' => $defaulted,
        ];
    }

    private static function nullable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }
}
