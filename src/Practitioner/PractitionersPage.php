<?php

/**
 * Profesionales screen (spec "Screens", D11): one row per authorized active
 * user, edited inline and saved one row at a time.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Practitioner;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

final class PractitionersPage
{
    /** Page path under public/. */
    public const PATH = 'practitioner/index.php';

    /**
     * Save one submitted row.
     *
     * @param Page  $page Current page; ACL and CSRF already checked.
     * @param array $post $_POST: user_id plus PractitionerValidator::FIELDS.
     * @return array{user_id: int, errors: array<string, string>, submitted: array<string, string>}
     *         errors is empty on success. A storage failure is logged, audited and
     *         returned as an error on the "row" key.
     */
    public static function handlePost(Page $page, array $post): array
    {
        $userId = (int)($post['user_id'] ?? 0);
        $submitted = [];
        foreach (PractitionerValidator::FIELDS as $field) {
            $submitted[$field] = is_string($post[$field] ?? null) ? $post[$field] : '';
        }
        if ($userId <= 0 || $page->userId() <= 0) {
            return ['user_id' => $userId, 'errors' => ['row' => 'The row could not be identified. Reload the page.'], 'submitted' => $submitted];
        }
        $service = new PractitionerProfileService($page->services()->settings());
        try {
            $result = $service->save($userId, $post, $page->userId());
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Practitioner save failed for user ' . $userId . ': ' . $e->getMessage());
            AuditService::record(PractitionerProfileService::AUDIT_ACTION, AuditService::OUTCOME_ERROR, $page->userId(), null, 'user:' . $userId, 'Storage failure');
            return ['user_id' => $userId, 'errors' => ['row' => 'The profile could not be saved. Try again or check the server log.'], 'submitted' => $submitted];
        }
        return ['user_id' => $userId, 'errors' => $result['errors'], 'submitted' => $submitted];
    }

    /**
     * Template variables for @paio_dor/practitioner/index.html.twig.
     *
     * @param Page  $page   Current page.
     * @param array $failed Result of handlePost() with errors, to show that row again; [] otherwise.
     * @param int   $saved  users.id of the row just saved, 0 for none.
     * @return array
     */
    public static function vars(Page $page, array $failed = [], int $saved = 0): array
    {
        $service = new PractitionerProfileService($page->services()->settings());
        $rows = $service->listAuthors();
        $failedId = (int)($failed['user_id'] ?? 0);
        $missing = 0;
        foreach ($rows as &$row) {
            // Status reflects the stored row, before a rejected submission is shown again.
            $row['complete'] = $row['has_profile'] && $row['id_type'] !== null && $row['id_value'] !== null;
            $missing += $row['complete'] ? 0 : 1;
            $row['errors'] = [];
            if ($row['user_id'] === $failedId) {
                $row['errors'] = $failed['errors'];
                foreach ($failed['submitted'] as $field => $value) {
                    $row[$field] = $value;
                }
            }
        }
        unset($row);
        $settings = $page->services()->settings();
        $defaultSpecialty = (string)$settings->get(PractitionerCodes::DEFAULT_SPECIALTY_SETTING);
        return [
            'rows' => $rows,
            'missing_count' => $missing,
            'saved_user_id' => $saved,
            'failed_user_id' => $failedId,
            'row_error' => $failed['errors']['row'] ?? '',
            'id_types' => PractitionerCodes::ID_TYPE_LABEL,
            'specialties' => PractitionerCodes::SPECIALTY_LABEL,
            'default_specialty_label' => PractitionerCodes::SPECIALTY_LABEL[$defaultSpecialty] ?? $defaultSpecialty,
            'form_url' => $page->url(self::PATH),
            'settings_url' => $page->url('settings/index.php#group-practitioner'),
        ];
    }
}
