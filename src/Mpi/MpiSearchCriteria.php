<?php

/**
 * The "Buscar paciente (MPI)" form, checked and turned into FHIR search
 * parameters (spec F2 steps 1 and 5, context 9d).
 *
 * With a cédula the search sends only identifier={system}|{value}. Without
 * it, each filled field becomes one parameter and the MPI combines them with
 * AND: given, family (prefix match), birthdate (YYYY-MM-DD), gender,
 * address-state, phone, email. The minimum number of fields is the setting
 * mpi_min_fields (D14); meetsMinimum() applies it before any request.
 *
 * Text values may not hold the FHIR search separators "," "|" "$" "\", so a
 * typed value cannot turn into an OR list or a system|code pair.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class MpiSearchCriteria
{
    /** Form field => FHIR Patient search parameter, in form order. */
    public const PARAMETERS = [
        'given' => 'given',
        'family' => 'family',
        'birth_date' => 'birthdate',
        'gender' => 'gender',
        'province' => 'address-state',
        'phone' => 'phone',
        'email' => 'email',
    ];

    /** FHIR administrative-gender codes offered in the Sexo list. */
    public const GENDERS = ['female', 'male', 'other', 'unknown'];

    /** Longest name or province accepted; the MPI fields are short free text. */
    public const MAX_TEXT = 100;

    /** RFC 5321 limit for an address. */
    public const MAX_EMAIL = 254;

    /** Letters with accents, digits, space, dot, apostrophe and dash. */
    private const TEXT_PATTERN = '/^[\p{L}\p{M}0-9 .\'\-]+$/u';

    /** E.164 allows 15 digits; local numbers in the MPI have 10. */
    private const PHONE_PATTERN = '/^\+?[0-9]{7,15}$/';

    /** Earliest birth year accepted; older dates are typing mistakes. */
    private const MIN_BIRTH_YEAR = 1880;

    /**
     * @param string                $cedula Normalised cédula, '' when not typed.
     * @param array<string, string> $values Form field => normalised value; only filled fields.
     * @param array<string, string> $typed  Form field (cedula included) => value as typed, for the form.
     * @param array<string, string> $errors Form field => English message (xl() source).
     */
    private function __construct(
        public readonly string $cedula,
        public readonly array $values,
        public readonly array $typed,
        public readonly array $errors
    ) {
    }

    /**
     * Read and check the posted form.
     *
     * @param array  $input POST data; keys cedula and the keys of PARAMETERS; other keys are ignored.
     * @param string $today Today as YYYY-MM-DD; birth dates after it are refused.
     * @return self Never throws; invalid fields are listed in $errors.
     */
    public static function fromInput(array $input, string $today): self
    {
        $typed = ['cedula' => self::typedValue($input, 'cedula')];
        foreach (array_keys(self::PARAMETERS) as $field) {
            $typed[$field] = self::typedValue($input, $field);
        }
        $cedula = '';
        $errors = [];
        if ($typed['cedula'] !== '') {
            $cedula = (string)MpiSearchService::normaliseIdentifier($typed['cedula']);
            if ($cedula === '') {
                $errors['cedula'] = 'Enter the cédula: digits only, dashes allowed.';
            }
        }
        $values = [];
        foreach (array_keys(self::PARAMETERS) as $field) {
            if ($typed[$field] === '') {
                continue;
            }
            [$value, $error] = self::normalise($field, $typed[$field], $today);
            if ($error !== null) {
                $errors[$field] = $error;
                continue;
            }
            $values[$field] = $value;
        }
        return new self($cedula, $values, $typed, $errors);
    }

    /** @return bool True when a valid cédula was typed. */
    public function hasCedula(): bool
    {
        return $this->cedula !== '';
    }

    /** @return int Number of valid fields filled besides the cédula. */
    public function filledCount(): int
    {
        return count($this->values);
    }

    /** @return bool True when nothing was typed at all. */
    public function isEmpty(): bool
    {
        return implode('', $this->typed) === '';
    }

    /**
     * The minimum fields rule: a cédula, or at least $minimum other fields.
     *
     * @param int $minimum Setting mpi_min_fields, 1 to 7.
     * @return bool
     * @throws \InvalidArgumentException When $minimum is out of range.
     */
    public function meetsMinimum(int $minimum): bool
    {
        if ($minimum < 1 || $minimum > count(self::PARAMETERS)) {
            throw new \InvalidArgumentException('Minimum fields must be between 1 and ' . count(self::PARAMETERS));
        }
        return $this->hasCedula() || $this->filledCount() >= $minimum;
    }

    /**
     * Query for GET {fhir}/Patient. A cédula wins: then no other parameter is sent.
     *
     * @param string $identifierSystem Setting patient_identifier_system.
     * @return list<array{0: string, 1: string}> Name and value pairs, in form order.
     * @throws \LogicException When the criteria hold errors or no field at all.
     */
    public function query(string $identifierSystem): array
    {
        if ($this->errors !== [] || ($this->cedula === '' && $this->values === [])) {
            throw new \LogicException('Search criteria are not valid');
        }
        if ($this->hasCedula()) {
            return [['identifier', $identifierSystem . '|' . $this->cedula]];
        }
        $query = [];
        foreach ($this->values as $field => $value) {
            $query[] = [self::PARAMETERS[$field], $value];
        }
        return $query;
    }

    /**
     * Criteria shown above the results. The cédula alone when present.
     *
     * @return list<array{field: string, value: string}> Field and normalised value.
     */
    public function used(): array
    {
        if ($this->hasCedula()) {
            return [['field' => 'cedula', 'value' => $this->cedula]];
        }
        $used = [];
        foreach ($this->values as $field => $value) {
            $used[] = ['field' => $field, 'value' => $value];
        }
        return $used;
    }

    /**
     * Birth date typed as dd/mm/yyyy (also d/m/yyyy, dd-mm-yyyy or YYYY-MM-DD).
     *
     * @param string $typed Value from the form.
     * @return string|null YYYY-MM-DD, or null when it is not a real calendar date.
     */
    public static function parseBirthDate(string $typed): ?string
    {
        $text = trim($typed);
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $text, $m) === 1) {
            [$day, $month, $year] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) === 1) {
            [$year, $month, $day] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        } else {
            return null;
        }
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * @return array{0: string, 1: ?string} Normalised value and the English error, null when valid.
     */
    private static function normalise(string $field, string $typed, string $today): array
    {
        return match ($field) {
            'birth_date' => self::birthDate($typed, $today),
            'gender' => in_array($typed, self::GENDERS, true) ? [$typed, null] : ['', 'Choose a sex from the list.'],
            'phone' => self::phone($typed),
            'email' => self::email($typed),
            default => self::text($typed),
        };
    }

    /** @return array{0: string, 1: ?string} */
    private static function birthDate(string $typed, string $today): array
    {
        $date = self::parseBirthDate($typed);
        if ($date === null || (int)substr($date, 0, 4) < self::MIN_BIRTH_YEAR) {
            return ['', 'Enter the birth date as dd/mm/yyyy.'];
        }
        if ($date > $today) {
            return ['', 'The birth date cannot be in the future.'];
        }
        return [$date, null];
    }

    /** @return array{0: string, 1: ?string} */
    private static function phone(string $typed): array
    {
        $digits = str_replace([' ', '-', '(', ')', '.'], '', $typed);
        if (preg_match(self::PHONE_PATTERN, $digits) !== 1) {
            return ['', 'Enter the phone with digits only, 7 to 15 digits.'];
        }
        return [$digits, null];
    }

    /** @return array{0: string, 1: ?string} */
    private static function email(string $typed): array
    {
        if (strlen($typed) > self::MAX_EMAIL || filter_var($typed, FILTER_VALIDATE_EMAIL) === false || strpbrk($typed, ',|$\\') !== false) {
            return ['', 'Enter a valid email address.'];
        }
        return [$typed, null];
    }

    /** @return array{0: string, 1: ?string} */
    private static function text(string $typed): array
    {
        $value = (string)preg_replace('/\s+/u', ' ', $typed);
        if (mb_strlen($value) > self::MAX_TEXT || preg_match(self::TEXT_PATTERN, $value) !== 1) {
            return ['', 'Use letters, digits, spaces, dots, apostrophes or dashes only.'];
        }
        return [$value, null];
    }

    private static function typedValue(array $input, string $field): string
    {
        $value = $input[$field] ?? '';
        return is_string($value) ? trim($value) : '';
    }
}
