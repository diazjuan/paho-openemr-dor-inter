<?php

/**
 * Writes setting national_id_label into the two data rows that name the ss
 * field on patient screens (issue 20):
 *
 *   layout   layout_options form DEM field ss (Demographics, new patient,
 *            edit form), OpenEMR default "S.S."; edited in Administration >
 *            Forms > Layouts.
 *   finder   list_options list ptlistcols option ss (column of the Patient
 *            Finder), OpenEMR default "SSN"; edited in Administration > Lists.
 *
 * No core code changes: both titles are data shown through xl(), so
 * "National ID" renders as "Identificación nacional" in Spanish.
 *
 * Ownership rule: a title is changed only while it is still the OpenEMR
 * default or the last title this module wrote there (kept per target in a
 * paio_dor_sys_* globals row). A title a hospital typed is kept. An empty
 * setting changes nothing.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\NationalId;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;

final class NationalIdLabel
{
    public const TARGET_LAYOUT = 'layout';
    public const TARGET_FINDER = 'finder';

    /**
     * Rows the label is written to. Table and WHERE are constants, never input.
     * core: title OpenEMR ships; applied: globals row with the last module value.
     */
    private const TARGETS = [
        self::TARGET_LAYOUT => [
            'table' => 'layout_options',
            'where' => "form_id = 'DEM' AND field_id = 'ss'",
            'core' => 'S.S.',
            'applied' => ModuleInfo::GLOBAL_PREFIX . 'sys_national_id_title',
        ],
        self::TARGET_FINDER => [
            'table' => 'list_options',
            'where' => "list_id = 'ptlistcols' AND option_id = 'ss'",
            'core' => 'SSN',
            'applied' => ModuleInfo::GLOBAL_PREFIX . 'sys_national_id_finder',
        ],
    ];

    public const RESULT_APPLIED = 'applied';
    public const RESULT_CURRENT = 'current';
    public const RESULT_KEPT = 'kept';
    public const RESULT_EMPTY = 'empty';
    public const RESULT_NO_FIELD = 'no_field';

    /** Same cap as the setting (max_length 64 in features/20-national-id/settings.php). */
    public const MAX_LENGTH = 64;

    /**
     * Apply the label to the Demographics layout title of ss.
     *
     * @param string $label Setting national_id_label; surrounding spaces are ignored.
     * @return string One of the RESULT_* constants.
     * @throws \InvalidArgumentException When the label is longer than MAX_LENGTH.
     * @throws \RuntimeException When a statement fails.
     */
    public static function apply(string $label): string
    {
        return self::applyTo(self::TARGET_LAYOUT, $label);
    }

    /**
     * Apply the label to one target when the ownership rule allows it.
     *
     * @param string $target TARGET_LAYOUT or TARGET_FINDER.
     * @param string $label  Setting national_id_label; surrounding spaces are ignored.
     * @return string One of the RESULT_* constants.
     * @throws \InvalidArgumentException For an unknown target or a label longer than MAX_LENGTH.
     * @throws \RuntimeException When a statement fails.
     */
    public static function applyTo(string $target, string $label): string
    {
        if (!isset(self::TARGETS[$target])) {
            throw new \InvalidArgumentException('Unknown National ID target');
        }
        $label = trim($label);
        if ($label === '') {
            return self::RESULT_EMPTY;
        }
        if (mb_strlen($label) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException('National ID label too long');
        }
        $spec = self::TARGETS[$target];
        $row = sqlQuery('SELECT title FROM ' . $spec['table'] . ' WHERE ' . $spec['where'] . ' LIMIT 1');
        if (!is_array($row) || !array_key_exists('title', $row)) {
            return self::RESULT_NO_FIELD;
        }
        $current = (string)$row['title'];
        if ($current === $label) {
            self::remember($spec['applied'], $label);
            return self::RESULT_CURRENT;
        }
        $applied = self::applied($spec['applied']);
        if ($current !== $spec['core'] && ($applied === '' || $current !== $applied)) {
            return self::RESULT_KEPT;
        }
        // The condition on the old title keeps a concurrent edit made in Administration.
        $ok = sqlStatement('UPDATE ' . $spec['table'] . ' SET title = ? WHERE ' . $spec['where'] . ' AND title = ?', [$label, $current]);
        if ($ok === false) {
            throw new \RuntimeException('National ID title update failed');
        }
        self::remember($spec['applied'], $label);
        return self::RESULT_APPLIED;
    }

    /** @return string Last title the module wrote to the target; empty when none. */
    private static function applied(string $global): string
    {
        $row = sqlQuery('SELECT gl_value FROM globals WHERE gl_name = ? AND gl_index = 0', [$global]);
        return is_array($row) ? (string)($row['gl_value'] ?? '') : '';
    }

    private static function remember(string $global, string $label): void
    {
        $ok = sqlStatement('REPLACE INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?)', [$global, $label]);
        if ($ok === false) {
            throw new \RuntimeException('National ID title could not be recorded');
        }
    }
}
