<?php

/**
 * Checks one submitted Profesionales row. Pure: no database, no OpenEMR.
 *
 * Rules (spec "Screens", Profesionales; guide PractitionerDO):
 * - id_type is empty or a VSTipoIdentifProfDO code (CED, PAS, EX).
 * - id_value is required when id_type is set, and refused without a type.
 *   CED: a Dominican cédula, 11 digits; dashes and spaces are removed.
 *   PAS and EX: letters, digits, dot, dash and slash, at most 64 characters.
 * - specialty_code is empty (use the default setting) or a CSEspecialidadDO code.
 * - second_surname is optional: letters, spaces, apostrophe, dot and dash, at most 60.
 *
 * Error messages are English sources for xl().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Practitioner;

final class PractitionerValidator
{
    /** Submitted field names, in column order of paio_dor_practitioner. */
    public const FIELDS = ['id_type', 'id_value', 'specialty_code', 'second_surname'];

    /** Column sizes from features/06-profesionales/schema.sql. */
    public const MAX_ID_VALUE = 64;
    public const MAX_SECOND_SURNAME = 60;

    /** Digits in a Dominican cédula (guide example 40269418327). */
    public const CEDULA_DIGITS = 11;

    private const ID_VALUE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9.\/-]{0,63}$/';
    private const SURNAME_PATTERN = '/^\p{L}[\p{L}\p{M} \'.-]{0,59}$/u';

    /**
     * @param array $input Submitted values keyed by FIELDS; missing keys count as empty,
     *                     non-string values are errors.
     * @return array{values: array<string, ?string>, errors: array<string, string>}
     *         values: normalised, '' turned into null; errors: field => English message.
     *         When errors is not empty, values must not be stored.
     */
    public static function check(array $input): array
    {
        $raw = [];
        $errors = [];
        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? '';
            if (!is_string($value)) {
                $errors[$field] = 'Invalid value.';
                $value = '';
            }
            $raw[$field] = trim($value);
        }
        [$type, $idValue] = self::checkIdentifier($raw['id_type'], $raw['id_value'], $errors);
        $specialty = self::checkSpecialty($raw['specialty_code'], $errors);
        $surname = self::checkSurname($raw['second_surname'], $errors);
        return [
            'values' => [
                'id_type' => $type,
                'id_value' => $idValue,
                'specialty_code' => $specialty,
                'second_surname' => $surname,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string} [type, value]
     */
    private static function checkIdentifier(string $type, string $value, array &$errors): array
    {
        if ($type === '') {
            if ($value !== '') {
                $errors['id_type'] = 'Choose the identifier type.';
            }
            return [null, null];
        }
        if (!array_key_exists($type, PractitionerCodes::ID_TYPE_DISPLAY)) {
            $errors['id_type'] = 'Choose one of the listed options.';
            return [null, null];
        }
        if ($value === '') {
            $errors['id_value'] = 'Enter the identifier number for the chosen type.';
            return [$type, null];
        }
        if ($type === 'CED') {
            $digits = str_replace(['-', ' '], '', $value);
            if (preg_match('/^\d{' . self::CEDULA_DIGITS . '}$/', $digits) !== 1) {
                $errors['id_value'] = 'A cédula has 11 digits.';
                return [$type, null];
            }
            return [$type, $digits];
        }
        if (preg_match(self::ID_VALUE_PATTERN, $value) !== 1) {
            $errors['id_value'] = 'Use only letters, digits, dot, dash or slash (at most 64).';
            return [$type, null];
        }
        return [$type, $value];
    }

    private static function checkSpecialty(string $code, array &$errors): ?string
    {
        if ($code === '') {
            return null;
        }
        if (!array_key_exists($code, PractitionerCodes::SPECIALTY_DISPLAY)) {
            $errors['specialty_code'] = 'Choose one of the listed options.';
            return null;
        }
        return $code;
    }

    private static function checkSurname(string $surname, array &$errors): ?string
    {
        if ($surname === '') {
            return null;
        }
        $surname = (string)preg_replace('/\s+/u', ' ', $surname);
        if (preg_match(self::SURNAME_PATTERN, $surname) !== 1) {
            $errors['second_surname'] = 'Use only letters, spaces, apostrophe, dot or dash (at most 60).';
            return null;
        }
        return $surname;
    }
}
