<?php

/**
 * One patient as read from the MPI, reduced to the fields PAIO uses.
 *
 * Built only by MpiPatientParser. Strings are trimmed; a missing value is ''.
 * The national identifier fields hold the identifier of the configured system
 * only; displayIdentifier falls back to the first identifier as returned, so
 * a record holding a UUID (MPI 1673) is still shown as the MPI sent it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class MpiPatient
{
    /**
     * @param string $mpiId             MPI Patient.id.
     * @param list<string> $given       Patient.name.given of the chosen name, in order.
     * @param string $family            Patient.name.family (first surname).
     * @param string $secondSurname     valueString of the SegundoApellidoDO extension (D12).
     * @param string $identifierSystem  Configured national identifier system, '' when the record has none.
     * @param string $identifierValue   Value of that identifier, '' when absent.
     * @param string $identifierType    identifier.type code of that identifier, for example CED.
     * @param string $displayIdentifier Identifier shown in the results table.
     * @param string $gender            FHIR gender code: male, female, other, unknown or ''.
     * @param string $birthDate         FHIR date, YYYY-MM-DD when complete.
     * @param array{street: string, city: string, state: string, postal_code: string, country: string} $address
     * @param string $phone             First telecom with system phone.
     * @param string $phoneUse          Its use (mobile, home, work) or ''.
     * @param string $email             First telecom with system email.
     */
    public function __construct(
        public readonly string $mpiId,
        public readonly array $given,
        public readonly string $family,
        public readonly string $secondSurname,
        public readonly string $identifierSystem,
        public readonly string $identifierValue,
        public readonly string $identifierType,
        public readonly string $displayIdentifier,
        public readonly string $gender,
        public readonly string $birthDate,
        public readonly array $address,
        public readonly string $phone,
        public readonly string $phoneUse,
        public readonly string $email
    ) {
    }

    /** @return bool True when the record carries an identifier of the configured system. */
    public function hasNationalIdentifier(): bool
    {
        return $this->identifierSystem !== '' && $this->identifierValue !== '';
    }

    /** @return string All given names separated by one space. */
    public function givenNames(): string
    {
        return implode(' ', $this->given);
    }
}
