<?php

/**
 * Turns raw OpenEMR rows (patient_data, paio_dor_patient_link, lists) into
 * the plain chart arrays the IPS builder reads. No database access, so the
 * mapping is tested with fixed rows.
 *
 * Patient array: given (list), family, second_surname, gender, birth_date,
 * address {line, city, state, postal_code, country}, phone, email,
 * identifier {system, value, type} or null.
 * Problem and allergy arrays: id, title, codes (list of {type, system, code}),
 * onset, recorded, verification, comments; allergies add criticality.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

final class ChartAssembler
{
    /** Codes read from one lists.diagnosis field; the UI stores a handful at most. */
    private const MAX_CODES = 20;

    /** OpenEMR patient_data.sex => FHIR gender. */
    private const GENDER = ['male' => 'male', 'female' => 'female', 'm' => 'male', 'f' => 'female', 'unk' => 'unknown'];

    /**
     * @param array      $row     patient_data row (fname, mname, lname, DOB, sex, street, city, state,
     *                            postal_code, country_code, phone_cell, phone_home, email, ss, pubpid).
     * @param array|null $link    paio_dor_patient_link row, or null when the chart was not imported.
     * @param IpsOptions $options Patient identifier settings.
     * @return array Patient array (see file comment).
     */
    public static function patient(array $row, ?array $link, IpsOptions $options): array
    {
        $secondSurname = self::str($link['second_surname'] ?? '');
        $given = preg_split('/\s+/u', trim(self::str($row['fname'] ?? '') . ' ' . self::str($row['mname'] ?? ''))) ?: [];
        return [
            'given' => array_values(array_filter($given, static fn(string $g): bool => $g !== '')),
            'family' => self::familyWithoutSecond(self::str($row['lname'] ?? ''), $secondSurname),
            'second_surname' => $secondSurname === '' ? null : $secondSurname,
            'gender' => self::GENDER[strtolower(self::str($row['sex'] ?? ''))] ?? 'unknown',
            'birth_date' => self::date($row['DOB'] ?? ''),
            'address' => [
                'line' => self::str($row['street'] ?? ''),
                'city' => self::str($row['city'] ?? ''),
                'state' => self::str($row['state'] ?? ''),
                'postal_code' => self::str($row['postal_code'] ?? ''),
                'country' => self::str($row['country_code'] ?? ''),
            ],
            'phone' => self::str($row['phone_cell'] ?? '') !== '' ? self::str($row['phone_cell']) : self::str($row['phone_home'] ?? ''),
            'email' => self::str($row['email'] ?? ''),
            'identifier' => self::identifier($row, $link, $options),
        ];
    }

    /**
     * The explicit second surname (D12) is sent in its own extension. When the
     * stored last name already ends with it, it is removed from family so the
     * document does not carry it twice. Nothing is ever split by guessing.
     *
     * @param string $lastName      Stored last name.
     * @param string $secondSurname Explicit second surname, may be empty.
     * @return string Family name.
     */
    public static function familyWithoutSecond(string $lastName, string $secondSurname): string
    {
        $lastName = trim($lastName);
        if ($secondSurname === '' || !str_ends_with($lastName, ' ' . $secondSurname)) {
            return $lastName;
        }
        return trim(substr($lastName, 0, -strlen($secondSurname)));
    }

    /**
     * @param list<array> $rows  lists rows of type medical_problem.
     * @param string      $today Y-m-d.
     * @return list<array> Active problems (activity 1, no past end date).
     */
    public static function problems(array $rows, string $today): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (self::isActive($row, $today)) {
                $items[] = self::item($row) + ['verification' => self::code($row['verification'] ?? '', IpsCodes::CONDITION_VERIFICATION_CODES)];
            }
        }
        return $items;
    }

    /**
     * @param list<array> $rows  lists rows of type allergy.
     * @param string      $today Y-m-d.
     * @return list<array> Active allergies with criticality from severity_al.
     */
    public static function allergies(array $rows, string $today): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (!self::isActive($row, $today)) {
                continue;
            }
            $items[] = self::item($row) + [
                'verification' => self::code($row['verification'] ?? '', IpsCodes::ALLERGY_VERIFICATION_CODES),
                'criticality' => IpsCodes::CRITICALITY[self::str($row['severity_al'] ?? '')] ?? null,
            ];
        }
        return $items;
    }

    /**
     * @param array  $row   lists or prescriptions row with activity/active and enddate/end_date.
     * @param string $today Y-m-d.
     * @return bool True when the record is active today.
     */
    public static function isActive(array $row, string $today): bool
    {
        $active = (int)($row['activity'] ?? $row['active'] ?? 0) === 1;
        $end = self::date($row['enddate'] ?? $row['end_date'] ?? '');
        return $active && ($end === '' || $end >= $today);
    }

    /**
     * @param string|null $field lists.diagnosis, for example "ICD10:A97.9;SNOMED-CT:38341003".
     * @return list<array{type: string, system: ?string, code: string}> system is null for unknown types.
     *         Codes have no final dot; an empty code is left out.
     */
    public static function codes(?string $field): array
    {
        $codes = [];
        foreach (array_slice(explode(';', (string)$field), 0, self::MAX_CODES) as $part) {
            $pieces = explode(':', trim($part), 2);
            // A code typed as "I10." is not valid ICD-10: the dot only separates the subcategory.
            $code = rtrim(trim($pieces[1] ?? ''), '. ');
            if ($code === '') {
                continue;
            }
            $type = strtoupper(trim($pieces[0]));
            $codes[] = ['type' => $type, 'system' => IpsCodes::CODE_SYSTEMS[$type] ?? null, 'code' => $code];
        }
        return $codes;
    }

    /**
     * @param mixed $value Date or datetime text.
     * @return string Y-m-d, or "" when empty or a zero date.
     */
    public static function date(mixed $value): string
    {
        $text = substr(self::str($value), 0, 10);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 && $text !== '0000-00-00' ? $text : '';
    }

    private static function item(array $row): array
    {
        return [
            'id' => (int)($row['id'] ?? 0),
            'title' => self::str($row['title'] ?? ''),
            'codes' => self::codes(isset($row['diagnosis']) ? (string)$row['diagnosis'] : null),
            'onset' => self::date($row['begdate'] ?? ''),
            'recorded' => self::date($row['date'] ?? ''),
            'comments' => self::str($row['comments'] ?? ''),
        ];
    }

    private static function identifier(array $row, ?array $link, IpsOptions $options): ?array
    {
        if ($link !== null && self::str($link['identifier_value'] ?? '') !== '') {
            $type = self::str($link['identifier_type'] ?? '');
            return [
                'system' => self::str($link['identifier_system'] ?? '') ?: $options->patientSystem,
                'value' => self::str($link['identifier_value']),
                'type' => $type !== '' ? $type : $options->patientIdType,
            ];
        }
        $field = $options->cedulaField;
        $value = in_array($field, ['ss', 'pubpid'], true) ? self::str($row[$field] ?? '') : '';
        if ($value === '') {
            return null;
        }
        return ['system' => $options->patientSystem, 'value' => $value, 'type' => $options->patientIdType];
    }

    private static function code(mixed $value, array $allowed): ?string
    {
        $code = self::str($value);
        return in_array($code, $allowed, true) ? $code : null;
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
