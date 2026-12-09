<?php

/**
 * MPI queries through DorHttpClient (spec F2 steps 1 and 6).
 *
 * A search by national identifier sends only
 * identifier={patient system}|{value}; a search by the other fields sends
 * the parameters built by MpiSearchCriteria (issue 04). A read builds
 * {base}{fhir path}/Patient/{id} from settings; URLs returned by the platform
 * are never followed.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;

final class MpiSearchService
{
    /** Accepted national identifier: letters and digits after removing spaces and dashes, 1 to 64 characters. */
    public const IDENTIFIER_PATTERN = '/^[A-Za-z0-9]{1,64}$/';

    private DorHttpClient $client;
    private MpiPatientParser $parser;
    private string $identifierSystem;

    /**
     * @param DorHttpClient    $client           The platform client.
     * @param MpiPatientParser $parser           Configured with the same identifier system.
     * @param string           $identifierSystem Setting patient_identifier_system.
     * @throws \InvalidArgumentException When the system is empty.
     */
    public function __construct(DorHttpClient $client, MpiPatientParser $parser, string $identifierSystem)
    {
        if (trim($identifierSystem) === '') {
            throw new \InvalidArgumentException('Patient identifier system is required');
        }
        $this->client = $client;
        $this->parser = $parser;
        $this->identifierSystem = trim($identifierSystem);
    }

    /**
     * Normalise a typed cédula: "402-6941832-7" becomes "40269418327".
     *
     * @param string $input Value typed by the user.
     * @return string|null The value to search, null when it is not a valid identifier.
     */
    public static function normaliseIdentifier(string $input): ?string
    {
        $value = str_replace([' ', '-', "\t"], '', trim($input));
        return preg_match(self::IDENTIFIER_PATTERN, $value) === 1 ? $value : null;
    }

    /**
     * @param string $system Identifier system.
     * @param string $value  Normalised identifier value.
     * @return array<string, string> Query for GET {fhir}/Patient.
     */
    public static function identifierQuery(string $system, string $value): array
    {
        return ['identifier' => $system . '|' . $value];
    }

    /**
     * GET {fhir}/Patient?identifier={system}|{value}.
     *
     * @param string $value Normalised identifier (see normaliseIdentifier()).
     * @return list<MpiPatient> Empty for an empty searchset ("Sin resultados" is not an error).
     * @throws \InvalidArgumentException When $value is not a valid identifier.
     * @throws MpiException       On a non-2xx answer or a body that is not a searchset.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function searchByIdentifier(string $value): array
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $value) !== 1) {
            throw new \InvalidArgumentException('Invalid identifier value');
        }
        return $this->runSearch(self::identifierQuery($this->identifierSystem, $value));
    }

    /**
     * GET {fhir}/Patient with the parameters of the form (cédula alone, or
     * the filled fields combined with AND by the MPI).
     *
     * @param MpiSearchCriteria $criteria Valid criteria; the caller applies the minimum fields rule first.
     * @return list<MpiPatient> Empty for an empty searchset.
     * @throws \LogicException   When the criteria hold errors or no field.
     * @throws MpiException       On a non-2xx answer or a body that is not a searchset.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function searchByCriteria(MpiSearchCriteria $criteria): array
    {
        return $this->runSearch($criteria->query($this->identifierSystem));
    }

    /**
     * @param array $query Name => value or list of name and value pairs.
     * @return list<MpiPatient>
     * @throws MpiException|DorClientException See searchByCriteria().
     */
    private function runSearch(array $query): array
    {
        $path = $this->client->settings()->path(ConnectionSettings::FHIR) . '/Patient';
        $response = $this->client->get(ConnectionSettings::FHIR, 'Patient', $query);
        if (!$response->isSuccess()) {
            throw new MpiException('search', $path, $response->status, $response->issues());
        }
        try {
            return $this->parser->parseSearchset($response->json() ?? []);
        } catch (\UnexpectedValueException $e) {
            throw new MpiException('search', $path, $response->status);
        }
    }

    /**
     * GET {fhir}/Patient/{id}, built from settings, never from a returned URL.
     *
     * @param string $mpiId MPI Patient.id.
     * @return MpiPatient
     * @throws \InvalidArgumentException When $mpiId is not a valid FHIR id.
     * @throws MpiException       On a non-2xx answer (404: patient not found) or a body that is not a Patient.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function read(string $mpiId): MpiPatient
    {
        if (preg_match(MpiPatientParser::ID_PATTERN, $mpiId) !== 1) {
            throw new \InvalidArgumentException('Invalid MPI patient id');
        }
        $path = $this->client->settings()->path(ConnectionSettings::FHIR) . '/Patient/' . $mpiId;
        $response = $this->client->get(ConnectionSettings::FHIR, 'Patient/' . $mpiId);
        if (!$response->isSuccess()) {
            throw new MpiException('read', $path, $response->status, $response->issues());
        }
        $patient = $this->parser->parsePatient($response->json() ?? []);
        if ($patient === null || $patient->mpiId !== $mpiId) {
            throw new MpiException('read', $path, $response->status);
        }
        return $patient;
    }
}
