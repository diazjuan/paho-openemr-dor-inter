<?php

/**
 * Document types and statuses of the national network (context section 7,
 * ITI-67): the LOINC code behind each value of setting
 * received_document_types, and the status values behind setting status_filter.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class DocumentTypes
{
    public const LOINC_SYSTEM = 'http://loinc.org';

    /** Setting value => LOINC code of DocumentReference.type (national guide 0.2.2). */
    public const CODES = ['IPS' => '60591-5', 'LAB' => '11502-2', 'ECR' => '68991-9', 'ONCO' => '115562-1'];

    /** LOINC code => English source of the label shown in the list. */
    public const LABELS = [
        '60591-5' => 'Patient summary (IPS)',
        '11502-2' => 'Laboratory report (LAB)',
        '68991-9' => 'Epidemiological notification (ECR)',
        '115562-1' => 'Oncology summary (ONCO)',
    ];

    /** DocumentReference.status => English source of the label. */
    public const STATUS_LABELS = ['current' => 'In force', 'superseded' => 'Replaced', 'entered-in-error' => 'Entered in error'];

    /**
     * ITI-67 type parameter: one system|code per enabled type, joined with a
     * comma (FHIR OR). The DR mediator rejects a repeated type parameter but
     * accepts the comma form (checked 2026-12-08).
     *
     * @param list<string> $keys Values of setting received_document_types, for example ['IPS', 'LAB'].
     * @return string For example "http://loinc.org|60591-5,http://loinc.org|11502-2".
     * @throws \InvalidArgumentException When no known type is enabled.
     */
    public static function typeFilter(array $keys): string
    {
        $tokens = [];
        foreach (self::CODES as $key => $code) {
            if (in_array($key, $keys, true)) {
                $tokens[] = self::LOINC_SYSTEM . '|' . $code;
            }
        }
        if ($tokens === []) {
            throw new \InvalidArgumentException('No document type enabled');
        }
        return implode(',', $tokens);
    }

    /**
     * Status values to ask for, one ITI-67 request each. The DR mediator
     * rejects "current,superseded" in one parameter (HTTP 400, checked
     * 2026-12-08), so "all" becomes two requests.
     *
     * @param string $filter Setting status_filter: current, superseded or all.
     * @return list<string>
     * @throws \InvalidArgumentException For any other value.
     */
    public static function statuses(string $filter): array
    {
        return match ($filter) {
            'current' => ['current'],
            'superseded' => ['superseded'],
            'all' => ['current', 'superseded'],
            default => throw new \InvalidArgumentException('Unknown status filter'),
        };
    }

    /**
     * @param string $code    LOINC code.
     * @param string $display Display sent by the platform, used for unknown codes.
     * @return string Translated label.
     */
    public static function label(string $code, string $display): string
    {
        if (isset(self::LABELS[$code])) {
            return xl(self::LABELS[$code]);
        }
        return trim($display . ' (' . $code . ')');
    }

    /**
     * @param string $status DocumentReference.status.
     * @return string Translated label, or the code itself when unknown.
     */
    public static function statusLabel(string $status): string
    {
        return isset(self::STATUS_LABELS[$status]) ? xl(self::STATUS_LABELS[$status]) : $status;
    }
}
