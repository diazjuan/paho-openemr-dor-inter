<?php

/**
 * Mapeo ATC screen: list, add, edit and delete rows of paio_dor_atc_map
 * (spec "Screens", D9). The endpoint checks admin/super and CSRF before
 * calling handlePost().
 *
 * Messages are English sources for xl(); the template translates them.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

final class AtcMapPage
{
    public const ACTION_SAVE = 'save';
    public const ACTION_DELETE = 'delete';

    /** Redirect flags after a successful POST, mapped to their English notice. */
    public const NOTICES = [
        'saved' => 'Mapping saved.',
        'deleted' => 'Mapping deleted.',
    ];

    /**
     * Apply a submitted action.
     *
     * @param Page  $page Current page (ACL and CSRF already checked).
     * @param array $post $_POST: action, id, drug_name, atc_code, atc_display.
     * @return array{done: string|null, error: string|null, form: array<string, string>}
     *         done is a NOTICES key on success; error an English message otherwise.
     */
    public static function handlePost(Page $page, array $post): array
    {
        $form = [
            'id' => self::text($post, 'id'),
            'drug_name' => self::text($post, 'drug_name'),
            'atc_code' => self::text($post, 'atc_code'),
            'atc_display' => self::text($post, 'atc_display'),
        ];
        $action = self::text($post, 'action');
        try {
            $done = match ($action) {
                self::ACTION_SAVE => self::save($page, $form),
                self::ACTION_DELETE => self::delete($page, (int)$form['id']),
                default => throw new \InvalidArgumentException('Unknown action.'),
            };
            return ['done' => $done, 'error' => null, 'form' => []];
        } catch (\InvalidArgumentException $e) {
            $audited = in_array($action, [self::ACTION_SAVE, self::ACTION_DELETE], true) ? $action : 'invalid';
            AuditService::record('atc_map_' . $audited, AuditService::OUTCOME_ERROR, $page->userId(), null, null, $e->getMessage());
            return ['done' => null, 'error' => $e->getMessage(), 'form' => $form];
        }
    }

    /**
     * Template variables for @paio_dor/atc/index.html.twig.
     *
     * @param Page        $page   Current page.
     * @param string      $filter Text filter from ?q=.
     * @param int         $editId Row to load into the form (?edit=), 0 for a new row.
     * @param string|null $notice NOTICES key after a redirect.
     * @param string|null $error  English error of a failed POST.
     * @param array       $form   Submitted values to show again after an error.
     * @return array
     */
    public static function vars(Page $page, string $filter, int $editId, ?string $notice, ?string $error, array $form): array
    {
        $repository = new AtcMapRepository();
        $catalogue = new AtcCodeCatalogue();
        if ($form === [] && $editId > 0) {
            $row = $repository->find($editId);
            $form = $row === null ? [] : [
                'id' => (string)$row['id'], 'drug_name' => (string)$row['drug_name'],
                'atc_code' => (string)$row['atc_code'], 'atc_display' => (string)$row['atc_display'],
            ];
        }
        $filterError = null;
        try {
            $rows = $repository->all($filter);
        } catch (\InvalidArgumentException $e) {
            $rows = [];
            $filterError = $e->getMessage();
        }
        $settings = $page->services()->settings();
        return [
            'rows' => $rows,
            'max_rows' => AtcMapRepository::MAX_LIST,
            'codes' => $catalogue->all(),
            'filter' => $filter,
            'form' => $form + ['id' => '', 'drug_name' => '', 'atc_code' => '', 'atc_display' => ''],
            'notice' => $notice !== null ? (self::NOTICES[$notice] ?? null) : null,
            'error' => $error,
            'filter_error' => $filterError,
            'code_type_enabled' => (bool)$settings->get('atc_code_type_enabled'),
            'code_type_active' => $catalogue->codeTypeActive(),
            'unmapped_behaviour' => (string)$settings->get('atc_unmapped_behaviour'),
            'form_url' => $page->url('atc/index.php'),
            'settings_url' => $page->url('settings/index.php#group-atc'),
            'codes_admin_url' => (string)($GLOBALS['webroot'] ?? '') . '/interface/patient_file/encounter/superbill_custom_full.php',
        ];
    }

    private static function save(Page $page, array $form): string
    {
        $code = AtcCode::normalize($form['atc_code']);
        if ($code === null) {
            throw new \InvalidArgumentException('Enter an ATC code of 5 or 7 characters, such as A07CA or R03AC02.');
        }
        $display = $form['atc_display'] !== '' ? $form['atc_display'] : (string)(new AtcCodeCatalogue())->display($code);
        $id = $form['id'] !== '' ? (int)$form['id'] : null;
        if ($id !== null && $id <= 0) {
            throw new \InvalidArgumentException('The row no longer exists.');
        }
        $result = (new AtcMapRepository())->save($id, $form['drug_name'], $code, $display, $page->userId());
        AuditService::record('atc_map_save', AuditService::OUTCOME_OK, $page->userId(), null, (string)$result['id'], ($result['created'] ? 'Added ' : 'Updated ') . $code);
        return 'saved';
    }

    private static function delete(Page $page, int $id): string
    {
        if (!(new AtcMapRepository())->delete($id)) {
            throw new \InvalidArgumentException('The row no longer exists.');
        }
        AuditService::record('atc_map_delete', AuditService::OUTCOME_OK, $page->userId(), null, (string)$id, 'Deleted');
        return 'deleted';
    }

    private static function text(array $post, string $key): string
    {
        $value = $post[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }
}
