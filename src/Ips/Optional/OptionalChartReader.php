<?php

/**
 * Reads the chart data of the optional IPS sections that are on: immunizations,
 * procedure results and vitals. A section that is off is not read and its key
 * is absent from the result, so the document stays as without this feature.
 * Read only; bound parameters only. The mapping is in OptionalChartAssembler.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

final class OptionalChartReader
{
    /** Immunization rows read; a chart with more is cut to the most recent. */
    public const MAX_IMMUNIZATIONS = 200;

    private const IMMUNIZATION_SQL = 'SELECT i.id, i.administered_date, i.cvx_code, i.lot_number, i.note, i.completion_status,'
        . " (SELECT c.code_text_short FROM codes c JOIN code_types t ON t.ct_id = c.code_type WHERE t.ct_key = 'CVX' AND c.code = i.cvx_code LIMIT 1) AS cvx_short,"
        . " (SELECT c.code_text FROM codes c JOIN code_types t ON t.ct_id = c.code_type WHERE t.ct_key = 'CVX' AND c.code = i.cvx_code LIMIT 1) AS cvx_text,"
        . " (SELECT lo.title FROM list_options lo WHERE lo.list_id = 'immunizations' AND lo.option_id = i.immunization_id LIMIT 1) AS legacy_title"
        . ' FROM immunizations i WHERE i.patient_id = ? AND (i.added_erroneously IS NULL OR i.added_erroneously = 0)'
        . ' ORDER BY i.administered_date DESC, i.id DESC LIMIT ';

    private const RESULT_SQL = 'SELECT r.procedure_result_id, r.result_code, r.result_text, r.result, r.units, r.`range`, r.abnormal,'
        . ' r.result_status, r.date, r.comments, rp.date_collected, rp.date_report'
        . ' FROM procedure_result r JOIN procedure_report rp ON rp.procedure_report_id = r.procedure_report_id'
        . ' JOIN procedure_order o ON o.procedure_order_id = rp.procedure_order_id'
        . ' WHERE o.patient_id = ? AND o.activity = 1'
        . ' ORDER BY COALESCE(r.date, rp.date_collected, rp.date_report) DESC, r.procedure_result_id DESC LIMIT ';

    private const VITALS_SQL = 'SELECT v.id, v.date, v.bps, v.bpd, v.weight, v.height, v.temperature, v.pulse, v.respiration,'
        . ' v.oxygen_saturation, v.BMI, v.head_circ FROM form_vitals v'
        . " JOIN forms f ON f.form_id = v.id AND f.formdir = 'vitals' AND f.deleted = 0 AND f.pid = v.pid"
        . ' WHERE v.pid = ? AND v.activity = 1'
        // Vitals imported from a received document (issue 23) are another facility's data: never sent again.
        . " AND NOT EXISTS (SELECT 1 FROM paio_dor_import_item i WHERE i.list_type = 'vitals' AND i.list_id = v.id AND i.pid = v.pid)"
        . ' ORDER BY v.date DESC, v.id DESC LIMIT ';

    /**
     * @param int              $pid      patient_data.pid.
     * @param OptionalSections $sections Which sections are on and their limits.
     * @param \DateTimeZone    $tz       Time zone of the stored datetimes.
     * @return array<string, list<array>> Section key => items, only for sections that are on.
     * @throws \InvalidArgumentException When $pid is not positive.
     */
    public function read(int $pid, OptionalSections $sections, \DateTimeZone $tz): array
    {
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid must be positive');
        }
        $chart = [];
        if ($sections->immunizations) {
            $rows = self::rows(self::IMMUNIZATION_SQL . self::MAX_IMMUNIZATIONS, $pid, self::MAX_IMMUNIZATIONS);
            $chart[OptionalSections::IMMUNIZATIONS] = OptionalChartAssembler::immunizations($rows, $tz);
        }
        if ($sections->results) {
            $rows = self::rows(self::RESULT_SQL . $sections->resultsMax, $pid, $sections->resultsMax);
            $chart[OptionalSections::RESULTS] = OptionalChartAssembler::results($rows, $tz);
        }
        if ($sections->vitalSigns) {
            $rows = self::rows(self::VITALS_SQL . $sections->vitalSignsEntries, $pid, $sections->vitalSignsEntries);
            $chart[OptionalSections::VITAL_SIGNS] = OptionalChartAssembler::vitals($rows, $tz);
        }
        return $chart;
    }

    /**
     * @param string $sql   Statement ending with LIMIT <int>, one bound pid.
     * @param int    $pid   Patient.
     * @param int    $limit Same bound as the LIMIT; caps the fetch loop.
     */
    private static function rows(string $sql, int $pid, int $limit): array
    {
        $result = sqlStatement($sql, [$pid]);
        $rows = [];
        for ($i = 0; $i < $limit; $i++) {
            $row = sqlFetchArray($result);
            if (!is_array($row)) {
                break;
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
