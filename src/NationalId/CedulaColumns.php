<?php

/**
 * Which patient_data columns hold the cédula of a chart (issue 20).
 *
 * Built from two settings: patient_cedula_field (ss, pubpid or module) and
 * patient_cedula_copy_pubpid. With the copy on and the cédula in ss, the
 * value is also written to pubpid (External ID) and a chart is also found by
 * its pubpid. "Module table only" never touches patient_data, so the copy
 * does not apply there.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\NationalId;

use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;

final class CedulaColumns
{
    /** Column of the copy (External ID). */
    public const COPY_COLUMN = 'pubpid';

    private string $cedulaField;
    private bool $copyPubpid;

    /**
     * @param string $cedulaField Setting patient_cedula_field: ss, pubpid or module.
     * @param bool   $copyPubpid  Setting patient_cedula_copy_pubpid.
     * @throws \InvalidArgumentException For an unknown field value.
     */
    public function __construct(string $cedulaField, bool $copyPubpid)
    {
        $allowed = array_merge(PatientLinkRepository::CEDULA_FIELDS, [PatientLinkRepository::FIELD_MODULE_ONLY]);
        if (!in_array($cedulaField, $allowed, true)) {
            throw new \InvalidArgumentException('Unsupported cédula field');
        }
        $this->cedulaField = $cedulaField;
        $this->copyPubpid = $copyPubpid;
    }

    /**
     * @return list<string> patient_data columns that receive the cédula, configured field first; empty for module-only.
     */
    public function columns(): array
    {
        if ($this->cedulaField === PatientLinkRepository::FIELD_MODULE_ONLY) {
            return [];
        }
        $columns = [$this->cedulaField];
        if ($this->copyPubpid && $this->cedulaField !== self::COPY_COLUMN) {
            $columns[] = self::COPY_COLUMN;
        }
        return $columns;
    }

    /** @return bool True when pubpid receives a copy of the cédula held in another column. */
    public function copies(): bool
    {
        return count($this->columns()) > 1;
    }

    /**
     * @param string $value Cédula; empty gives no columns.
     * @return array<string, string> Column => cédula for every column of columns().
     */
    public function values(string $value): array
    {
        if ($value === '') {
            return [];
        }
        return array_fill_keys($this->columns(), $value);
    }

    /**
     * Columns of a chart that do not hold the cédula yet.
     *
     * @param array<string, mixed> $row   patient_data row with the columns of columns().
     * @param string               $value Cédula.
     * @return array<string, string> Column => cédula to write; empty when the chart is current.
     */
    public function pending(array $row, string $value): array
    {
        return array_filter(
            $this->values($value),
            static fn(string $v, string $column): bool => (string)($row[$column] ?? '') !== $v,
            ARRAY_FILTER_USE_BOTH
        );
    }
}
