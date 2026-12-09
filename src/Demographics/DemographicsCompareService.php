<?php

/**
 * Field by field comparison of an MPI patient with a PAIO chart (spec F2
 * step 4, D1), and the patient_data values for the fields the user checked.
 *
 * Pure: no database, no network. The caller passes the patient_data row and
 * the second surname from paio_dor_patient_link.
 *
 * Rules:
 * - Text is compared after trimming, collapsing spaces and lowering case, so
 *   "Distrito  Nacional" and "distrito nacional" are equal. Accents count.
 * - Phone is compared by digits only, so formatting alone is not a difference.
 * - A value the MPI does not have (status missing_mpi) is never offered: the
 *   update only brings MPI data in, it never clears PAIO data.
 * - Second surname is compared only when the chart has a link row (D12); a
 *   chart created by hand has nowhere to keep it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Demographics;

use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatient;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientImportService;

final class DemographicsCompareService
{
    public const STATUS_EQUAL = 'equal';
    public const STATUS_DIFFERENT = 'different';
    public const STATUS_MISSING_PAIO = 'missing_paio';
    public const STATUS_MISSING_MPI = 'missing_mpi';

    /** Compared fields in display order: key => English label (xl() source). */
    public const FIELDS = [
        'given' => 'Given names',
        'family' => 'First surname',
        'second_surname' => 'Second surname',
        'gender' => 'Sex',
        'birth_date' => 'Birth date',
        'state' => 'Province',
        'city' => 'City',
        'country' => 'Country',
        'phone' => 'Phone',
        'email' => 'Email address',
    ];

    /** patient_data columns the compare reads; also the only columns updateData() may write. */
    public const PATIENT_COLUMNS = ['fname', 'mname', 'lname', 'sex', 'DOB', 'city', 'state', 'country_code', 'phone_home', 'phone_cell', 'email'];

    /** Field key => kind of normalisation before the compare. */
    private const KINDS = [
        'given' => 'text', 'family' => 'text', 'second_surname' => 'text', 'gender' => 'exact',
        'birth_date' => 'exact', 'state' => 'text', 'city' => 'text', 'country' => 'text',
        'phone' => 'phone', 'email' => 'email',
    ];

    /**
     * @param MpiPatient  $mpi           Patient read from the MPI.
     * @param array       $row           patient_data row with PATIENT_COLUMNS (missing keys read as '').
     * @param string|null $secondSurname Link table value; null when the chart has no link row.
     * @return list<array{key: string, label: string, mpi: string, paio: string, status: string, updatable: bool}>
     *         One entry per compared field, in FIELDS order. mpi and paio are raw values.
     */
    public static function compare(MpiPatient $mpi, array $row, ?string $secondSurname): array
    {
        $mpiValues = self::mpiValues($mpi);
        $paioValues = self::paioValues($row, $secondSurname, $mpi->phoneUse);
        $out = [];
        foreach (self::FIELDS as $key => $label) {
            if (!array_key_exists($key, $paioValues)) {
                continue;
            }
            $status = self::status(self::KINDS[$key], $mpiValues[$key], $paioValues[$key]);
            $out[] = [
                'key' => $key,
                'label' => $label,
                'mpi' => $mpiValues[$key],
                'paio' => $paioValues[$key],
                'status' => $status,
                'updatable' => $status !== self::STATUS_EQUAL && $status !== self::STATUS_MISSING_MPI && self::writable($key, $mpiValues[$key]),
            ];
        }
        return $out;
    }

    /**
     * @param list<array> $comparison Result of compare().
     * @return list<array> Entries the panel lists: different or missing in PAIO.
     */
    public static function differences(array $comparison): array
    {
        return array_values(array_filter(
            $comparison,
            static fn(array $f): bool => $f['status'] === self::STATUS_DIFFERENT || $f['status'] === self::STATUS_MISSING_PAIO
        ));
    }

    /**
     * Values to write for the checked fields. Unchecked fields, equal fields
     * and fields that cannot be written are left out.
     *
     * @param MpiPatient   $mpi        Patient read from the MPI right before the call.
     * @param list<array>  $comparison Result of compare() for the same patient and chart.
     * @param list<string> $checked    Field keys the user checked.
     * @return array{patient: array<string, string>, second_surname: string|null, fields: list<string>}
     *         patient: patient_data column => value; second_surname: null when not changed;
     *         fields: keys that will change, in FIELDS order.
     */
    public static function updateData(MpiPatient $mpi, array $comparison, array $checked): array
    {
        $result = ['patient' => [], 'second_surname' => null, 'fields' => []];
        foreach ($comparison as $field) {
            if (!$field['updatable'] || !in_array($field['key'], $checked, true)) {
                continue;
            }
            $result['fields'][] = $field['key'];
            if ($field['key'] === 'second_surname') {
                $result['second_surname'] = $mpi->secondSurname;
                continue;
            }
            $result['patient'] += self::columns($field['key'], $mpi);
        }
        return $result;
    }

    /**
     * @return string Digits of a phone number, for example "18095556789" for "+1-809-555-6789".
     */
    public static function phoneDigits(string $phone): string
    {
        return (string)preg_replace('/\D+/', '', $phone);
    }

    /** @return array<string, string> Field key => MPI value as stored in PAIO terms. */
    private static function mpiValues(MpiPatient $mpi): array
    {
        return [
            'given' => $mpi->givenNames(),
            'family' => $mpi->family,
            'second_surname' => $mpi->secondSurname,
            'gender' => PatientImportService::GENDER_MAP[$mpi->gender] ?? '',
            'birth_date' => $mpi->birthDate,
            'state' => $mpi->address['state'],
            'city' => $mpi->address['city'],
            'country' => $mpi->address['country'],
            'phone' => $mpi->phone,
            'email' => $mpi->email,
        ];
    }

    /** @return array<string, string> Field key => PAIO value; second_surname absent when no link row. */
    private static function paioValues(array $row, ?string $secondSurname, string $phoneUse): array
    {
        $col = static fn(string $name): string => trim((string)($row[$name] ?? ''));
        $dob = $col('DOB');
        $values = [
            'given' => trim($col('fname') . ' ' . $col('mname')),
            'family' => $col('lname'),
            'gender' => $col('sex'),
            'birth_date' => ($dob === '0000-00-00') ? '' : $dob,
            'state' => $col('state'),
            'city' => $col('city'),
            'country' => $col('country_code'),
            'phone' => self::paioPhone($row, $phoneUse),
            'email' => $col('email'),
        ];
        if ($secondSurname !== null) {
            $values['second_surname'] = trim($secondSurname);
        }
        return $values;
    }

    /** The column the MPI phone use points at; the other one when that is empty. */
    private static function paioPhone(array $row, string $phoneUse): string
    {
        [$first, $second] = $phoneUse === 'mobile' ? ['phone_cell', 'phone_home'] : ['phone_home', 'phone_cell'];
        $value = trim((string)($row[$first] ?? ''));
        return $value !== '' ? $value : trim((string)($row[$second] ?? ''));
    }

    private static function status(string $kind, string $mpi, string $paio): string
    {
        $a = self::normalise($kind, $mpi);
        $b = self::normalise($kind, $paio);
        return match (true) {
            $a === $b => self::STATUS_EQUAL,
            $a === '' => self::STATUS_MISSING_MPI,
            $b === '' => self::STATUS_MISSING_PAIO,
            default => self::STATUS_DIFFERENT,
        };
    }

    private static function normalise(string $kind, string $value): string
    {
        return match ($kind) {
            'text' => mb_strtolower((string)preg_replace('/\s+/u', ' ', trim($value))),
            'phone' => self::phoneDigits($value),
            'email' => mb_strtolower(trim($value)),
            default => trim($value),
        };
    }

    /** OpenEMR rejects an incomplete date or a malformed email, so those are shown but not offered. */
    private static function writable(string $key, string $mpiValue): bool
    {
        return match ($key) {
            'birth_date' => \DateTime::createFromFormat('!Y-m-d', $mpiValue) !== false && strlen($mpiValue) === 10,
            'email' => filter_var($mpiValue, FILTER_VALIDATE_EMAIL) !== false,
            default => true,
        };
    }

    /** @return array<string, string> patient_data columns for one field, same mapping as the import. */
    private static function columns(string $key, MpiPatient $mpi): array
    {
        $given = $mpi->given;
        return match ($key) {
            'given' => ['fname' => (string)array_shift($given), 'mname' => implode(' ', $given)],
            'family' => ['lname' => $mpi->family],
            'gender' => ['sex' => PatientImportService::GENDER_MAP[$mpi->gender]],
            'birth_date' => ['DOB' => $mpi->birthDate],
            'state' => ['state' => $mpi->address['state']],
            'city' => ['city' => $mpi->address['city']],
            'country' => ['country_code' => $mpi->address['country']],
            'phone' => [($mpi->phoneUse === 'mobile' ? 'phone_cell' : 'phone_home') => $mpi->phone],
            'email' => ['email' => $mpi->email],
            default => throw new \InvalidArgumentException('Unknown demographics field ' . $key),
        };
    }
}
