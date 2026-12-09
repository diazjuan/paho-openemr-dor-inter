<?php

/**
 * Configuración: shows every settings group declared by the features and
 * saves them (spec F1, "Screens").
 *
 * Secrets are write-only: the form shows only whether one is set; a blank
 * field keeps it, the "clear" box removes it. Saved values are never logged;
 * the audit row lists only the changed keys.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Settings;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\NationalIdSync;

final class SettingsPage
{
    /**
     * Validate and store a submitted form.
     *
     * @param Page  $page Current page (ACL and CSRF already checked).
     * @param array $post $_POST.
     * @return array{errors: array<string, string>, changed: list<string>, submitted: array<string, string>}
     * @throws \RuntimeException When storage fails.
     */
    public static function handlePost(Page $page, array $post): array
    {
        $submitted = self::submittedValues($post);
        $clear = array_values(array_filter((array)($post['clear_secret'] ?? []), 'is_string'));
        $settings = $page->services()->settings();
        $result = $settings->saveForm($submitted, $clear);
        $outcome = $result['errors'] === [] ? AuditService::OUTCOME_OK : AuditService::OUTCOME_ERROR;
        $message = $result['errors'] === []
            ? 'Changed: ' . (implode(', ', $result['changed']) ?: 'none')
            : 'Invalid: ' . implode(', ', array_keys($result['errors']));
        AuditService::record('settings_save', $outcome, $page->userId(), null, null, $message);
        if (array_intersect($result['changed'], NationalIdSync::SETTING_KEYS) !== []) {
            NationalIdSync::apply($settings, $page->userId());
        }
        return $result + ['submitted' => $submitted];
    }

    /**
     * Put one group back to the guide defaults and record it in the audit
     * table (issue 02). Secrets are kept; see SettingsService::restoreDefaults().
     *
     * @param Page   $page    Current page (ACL and CSRF already checked).
     * @param string $groupId Posted group id.
     * @return bool True when the group exists and was restored.
     * @throws \RuntimeException When storage fails.
     */
    public static function handleRestore(Page $page, string $groupId): bool
    {
        return self::restoreGroup($page->services()->settings(), $page->userId(), $groupId);
    }

    /**
     * Restore one group and write the audit row. Split from handleRestore()
     * so the test harness can run it without a session.
     *
     * @param SettingsService $settings Settings of the current request.
     * @param int             $userId   users.id of the actor.
     * @param string          $groupId  Posted group id.
     * @return bool True when the group exists and was restored.
     * @throws \RuntimeException When storage fails.
     */
    public static function restoreGroup(SettingsService $settings, int $userId, string $groupId): bool
    {
        if (!isset($settings->catalogue()->groups()[$groupId])) {
            AuditService::record('settings_restore_defaults', AuditService::OUTCOME_ERROR, $userId, null, null, 'Unknown group');
            return false;
        }
        // Issue 21: the restore button sits on the Configuración page, so settings hidden from it are kept.
        $changed = $settings->restoreDefaults($groupId, true);
        if (array_intersect($changed, NationalIdSync::SETTING_KEYS) !== []) {
            NationalIdSync::apply($settings, $userId);
        }
        AuditService::record(
            'settings_restore_defaults',
            AuditService::OUTCOME_OK,
            $userId,
            null,
            $groupId,
            'Group ' . $groupId . '. Changed: ' . (implode(', ', $changed) ?: 'none')
        );
        return true;
    }

    /**
     * Template variables for @paio_dor/settings/index.html.twig.
     *
     * @param Page  $page      Current page.
     * @param array $errors    Setting key => English error message.
     * @param array $submitted Values to show again after a failed save (secrets excluded).
     * @param bool  $saved     Show the "saved" notice.
     * @param string $restored Group id whose defaults were just restored, "" for none.
     * @return array
     */
    public static function vars(Page $page, array $errors = [], array $submitted = [], bool $saved = false, string $restored = ''): array
    {
        $model = $page->services()->settings()->formModel();
        foreach ($model as &$group) {
            foreach ($group['settings'] as &$setting) {
                $key = $setting['key'];
                if ($setting['type'] !== 'secret' && array_key_exists($key, $submitted)) {
                    $setting['value'] = $setting['type'] === 'bool' ? ($submitted[$key] === '1') : $submitted[$key];
                }
                $setting['error'] = $errors[$key] ?? '';
                $setting['default_display'] = self::defaultDisplay($setting);
                if ($setting['type'] === 'multiselect') {
                    $setting['selected'] = $setting['value'] === '' ? [] : explode(SettingsCatalogue::LIST_SEPARATOR, (string)$setting['value']);
                }
            }
            unset($setting);
        }
        unset($group);
        // Issue 21: an error on a setting hidden from the page has no field to show it; list its label instead.
        $catalogue = $page->services()->settings()->catalogue();
        $hiddenErrors = [];
        foreach (array_keys($errors) as $key) {
            if ($catalogue->has((string)$key) && $catalogue->definition((string)$key)['hidden']) {
                $hiddenErrors[] = ['label' => $catalogue->definition((string)$key)['label'], 'error' => $errors[$key]];
            }
        }
        return [
            'groups' => $model,
            'hidden_errors' => $hiddenErrors,
            'saved' => $saved,
            'restored' => $restored,
            'has_errors' => $errors !== [],
            'form_url' => $page->url('settings/index.php'),
            'test_url' => $page->url('settings/test_connection.php'),
            'practitioners_url' => $page->url('practitioner/index.php'),
        ];
    }

    /**
     * Posted settings[] values as strings. A multiselect posts a list of
     * checkbox values; it is joined into the stored form. Anything else that
     * is not a string is dropped and later reported as required or invalid.
     *
     * @param array $post $_POST.
     * @return array<string, string>
     */
    private static function submittedValues(array $post): array
    {
        $submitted = [];
        foreach ((array)($post['settings'] ?? []) as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (is_array($value)) {
                $items = array_filter($value, static fn($v): bool => is_string($v) && $v !== '');
                $submitted[$key] = implode(SettingsCatalogue::LIST_SEPARATOR, $items);
            } elseif (is_string($value)) {
                $submitted[$key] = $value;
            }
        }
        return $submitted;
    }

    /**
     * Default as shown next to a field: the option label for lists, Yes/No
     * for bools, the raw value otherwise. Translated here because option
     * labels are English sources.
     *
     * @param array $setting Normalised definition.
     * @return string "" when there is nothing to show (secrets, empty defaults).
     */
    private static function defaultDisplay(array $setting): string
    {
        $default = $setting['default'];
        return match ($setting['type']) {
            'secret' => '',
            'bool' => $default ? xl('Yes') : xl('No'),
            'select' => xl((string)($setting['options'][(string)$default] ?? $default)),
            'multiselect' => implode(', ', array_map(
                static fn(string $v): string => xl((string)($setting['options'][$v] ?? $v)),
                $default === '' ? [] : explode(SettingsCatalogue::LIST_SEPARATOR, (string)$default)
            )),
            default => (string)$default,
        };
    }
}
