<?php

/**
 * Reads FHIR Patient resources and searchset Bundles returned by the MPI.
 *
 * Only entry[].resource is read. Bundle.link[].url and entry[].fullUrl point
 * at the internal HAPI server (http://...:8080, context 9b) and are ignored:
 * follow-up calls are built from the configured base URL plus Patient.id
 * (spec F2 step 6).
 *
 * Second surname comes only from the SegundoApellidoDO extension on the name
 * (D12); the last name is never split.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class MpiPatientParser
{
    /** FHIR id rule (R4 "id" datatype): letters, digits, dash and dot, 1 to 64 characters. */
    public const ID_PATTERN = '/^[A-Za-z0-9\-.]{1,64}$/';

    /** Upper bound on entries read from one searchset; the MPI pages long results. */
    public const MAX_ENTRIES = 200;

    /** Upper bound on repeating elements read per patient (names, identifiers, telecoms). */
    private const MAX_ITEMS = 20;

    private string $identifierSystem;
    private string $secondSurnameUrl;

    /**
     * @param string $identifierSystem Setting patient_identifier_system.
     * @param string $secondSurnameUrl Setting second_surname_extension_url.
     * @throws \InvalidArgumentException When either value is empty.
     */
    public function __construct(string $identifierSystem, string $secondSurnameUrl)
    {
        if (trim($identifierSystem) === '' || trim($secondSurnameUrl) === '') {
            throw new \InvalidArgumentException('Identifier system and second surname extension URL are required');
        }
        $this->identifierSystem = trim($identifierSystem);
        $this->secondSurnameUrl = trim($secondSurnameUrl);
    }

    /**
     * @param array $bundle Decoded JSON of a searchset Bundle.
     * @return list<MpiPatient> Patients in response order; entries that are not a valid Patient are skipped.
     * @throws \UnexpectedValueException When $bundle is not a searchset Bundle.
     */
    public function parseSearchset(array $bundle): array
    {
        if (($bundle['resourceType'] ?? null) !== 'Bundle' || ($bundle['type'] ?? null) !== 'searchset') {
            throw new \UnexpectedValueException('MPI response is not a searchset Bundle');
        }
        $patients = [];
        $entries = is_array($bundle['entry'] ?? null) ? array_slice($bundle['entry'], 0, self::MAX_ENTRIES) : [];
        foreach ($entries as $entry) {
            $resource = is_array($entry) ? ($entry['resource'] ?? null) : null;
            $patient = is_array($resource) ? $this->parsePatient($resource) : null;
            if ($patient !== null) {
                $patients[] = $patient;
            }
        }
        return $patients;
    }

    /**
     * @param array $resource Decoded FHIR resource.
     * @return MpiPatient|null Null when it is not a Patient or its id is not a valid FHIR id.
     */
    public function parsePatient(array $resource): ?MpiPatient
    {
        $id = (string)($resource['id'] ?? '');
        if (($resource['resourceType'] ?? null) !== 'Patient' || preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        $name = self::chooseName(self::listOf($resource['name'] ?? null));
        [$idSystem, $idValue, $idType, $display] = $this->identifier(self::listOf($resource['identifier'] ?? null));
        [$phone, $phoneUse] = self::telecom(self::listOf($resource['telecom'] ?? null), 'phone');
        return new MpiPatient(
            $id,
            self::strings($name['given'] ?? null),
            self::str($name['family'] ?? null),
            $this->secondSurname($name),
            $idSystem,
            $idValue,
            $idType,
            $display,
            strtolower(self::str($resource['gender'] ?? null)),
            self::str($resource['birthDate'] ?? null),
            self::address(self::listOf($resource['address'] ?? null)),
            $phone,
            $phoneUse,
            self::telecom(self::listOf($resource['telecom'] ?? null), 'email')[0]
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string} system, value, type code, display value.
     */
    private function identifier(array $identifiers): array
    {
        $display = '';
        foreach ($identifiers as $identifier) {
            $value = self::str($identifier['value'] ?? null);
            if ($display === '') {
                $display = $value;
            }
            if ($value !== '' && self::str($identifier['system'] ?? null) === $this->identifierSystem) {
                $coding = self::listOf($identifier['type']['coding'] ?? null);
                return [$this->identifierSystem, $value, self::str($coding[0]['code'] ?? null), $value];
            }
        }
        return ['', '', '', $display];
    }

    private function secondSurname(array $name): string
    {
        foreach (self::listOf($name['extension'] ?? null) as $extension) {
            if (self::str($extension['url'] ?? null) === $this->secondSurnameUrl) {
                return self::str($extension['valueString'] ?? null);
            }
        }
        return '';
    }

    /** The official name when present, otherwise the first one (PatientDO allows several). */
    private static function chooseName(array $names): array
    {
        foreach ($names as $name) {
            if (($name['use'] ?? null) === 'official') {
                return $name;
            }
        }
        return $names[0] ?? [];
    }

    /** @return array{street: string, city: string, state: string, postal_code: string, country: string} */
    private static function address(array $addresses): array
    {
        $chosen = $addresses[0] ?? [];
        foreach ($addresses as $address) {
            if (($address['use'] ?? null) === 'home') {
                $chosen = $address;
                break;
            }
        }
        return [
            'street' => implode(', ', self::strings($chosen['line'] ?? null)),
            'city' => self::str($chosen['city'] ?? null),
            'state' => self::str($chosen['state'] ?? null),
            'postal_code' => self::str($chosen['postalCode'] ?? null),
            'country' => self::str($chosen['country'] ?? null),
        ];
    }

    /** @return array{0: string, 1: string} value and use of the first telecom of $system. */
    private static function telecom(array $telecoms, string $system): array
    {
        foreach ($telecoms as $telecom) {
            $value = self::str($telecom['value'] ?? null);
            if (($telecom['system'] ?? null) === $system && $value !== '') {
                return [$value, self::str($telecom['use'] ?? null)];
            }
        }
        return ['', ''];
    }

    /** @return list<array> Array elements of a FHIR repeating element, at most MAX_ITEMS. */
    private static function listOf(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter(array_slice($value, 0, self::MAX_ITEMS), 'is_array'));
    }

    /** @return list<string> Non-empty trimmed strings, at most MAX_ITEMS. */
    private static function strings(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach (array_slice($value, 0, self::MAX_ITEMS) as $item) {
            $text = self::str($item);
            if ($text !== '') {
                $out[] = $text;
            }
        }
        return $out;
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
