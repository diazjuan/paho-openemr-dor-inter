<?php

/**
 * Default author of Publicar IPS when the request names none (issue 22).
 *
 * Setting ips_default_author:
 *   care_team  first active member of the patient's active care team whose
 *              Profesionales profile is complete; else the logged-in user.
 *   logged_in  the logged-in user (behaviour before issue 22).
 * The author dropdown still overrides the default.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\PractitionerProfileService;

final class IpsDefaultAuthor
{
    /** Stored values of the setting ips_default_author (features/22-ips-default-author/settings.php). */
    public const MODE_CARE_TEAM = 'care_team';
    public const MODE_LOGGED_IN = 'logged_in';
    public const MODES = [self::MODE_CARE_TEAM, self::MODE_LOGGED_IN];

    /** Upper bound on care team members read; a patient's team is a handful of people. */
    public const MAX_MEMBERS = 50;

    /**
     * Pick the default author.
     *
     * @param string   $mode        MODE_* constant.
     * @param int      $loggedIn    users.id of the logged-in user, positive.
     * @param int[]    $candidates  Care team users.id in preference order; at most MAX_MEMBERS are read.
     * @param callable $isComplete  fn(int $userId): bool, true when the Profesionales profile is complete.
     * @return int users.id of the chosen author.
     * @throws \InvalidArgumentException When $mode is unknown or $loggedIn is not positive.
     */
    public static function choose(string $mode, int $loggedIn, array $candidates, callable $isComplete): int
    {
        if (!in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException('Unknown default author mode ' . $mode);
        }
        if ($loggedIn <= 0) {
            throw new \InvalidArgumentException('Logged-in user id must be positive');
        }
        if ($mode === self::MODE_LOGGED_IN) {
            return $loggedIn;
        }
        foreach (array_slice(array_values($candidates), 0, self::MAX_MEMBERS) as $userId) {
            if (is_int($userId) && $userId > 0 && $isComplete($userId) === true) {
                return $userId;
            }
        }
        return $loggedIn;
    }

    /**
     * Default author for one patient, reading the care team from OpenEMR.
     *
     * @param string                     $mode          MODE_* constant.
     * @param int                        $pid           patient_data.pid; 0 or less means no patient.
     * @param int                        $loggedIn      users.id of the logged-in user, positive.
     * @param PractitionerProfileService $practitioners Profile reader.
     * @return int users.id of the chosen author.
     * @throws \InvalidArgumentException Same as choose().
     */
    public static function resolve(string $mode, int $pid, int $loggedIn, PractitionerProfileService $practitioners): int
    {
        $candidates = ($mode === self::MODE_CARE_TEAM && $pid > 0) ? self::careTeamUserIds($pid) : [];
        $isComplete = static fn(int $userId): bool => (bool)$practitioners->profile($userId)['complete'];
        return self::choose($mode, $loggedIn, $candidates, $isComplete);
    }

    /**
     * Active user members of the patient's active care teams, oldest membership first.
     * Returns [] when the OpenEMR instance has no care team tables (before 7.0.3).
     *
     * @param int $pid patient_data.pid, positive.
     * @return int[] users.id, at most MAX_MEMBERS.
     */
    private static function careTeamUserIds(int $pid): array
    {
        $table = sqlQuery("SHOW TABLES LIKE 'care_team_member'");
        if (!is_array($table) || $table === []) {
            return [];
        }
        $result = sqlStatement(
            'SELECT m.user_id FROM care_team_member m'
            . ' JOIN care_teams t ON t.id = m.care_team_id'
            . ' JOIN users u ON u.id = m.user_id'
            . " WHERE t.pid = ? AND t.status = 'active' AND m.status = 'active'"
            . ' AND u.authorized = 1 AND u.active = 1'
            . ' ORDER BY m.id LIMIT ' . self::MAX_MEMBERS,
            [$pid]
        );
        $ids = [];
        for ($i = 0; $i < self::MAX_MEMBERS; $i++) {
            $row = sqlFetchArray($result);
            if (!is_array($row)) {
                break;
            }
            $ids[] = (int)$row['user_id'];
        }
        return $ids;
    }
}
