<?php

/**
 * "Posibles coincidencias": POST {fhir}/$match (spec F2 step 5).
 *
 * The body follows the organizers' Postman collection ("Match de paciente
 * con variables"): a Parameters resource with resourceType = "Patient" as
 * valueString and resource = a PatientDO built from the filled fields. The
 * test MPI answers HTTP 500 (HAPI-0389) when the resourceType parameter is
 * missing, so it is always sent.
 *
 * The answer is a searchset Bundle; each entry carries search.score and the
 * match-grade extension. Only entry[].resource is read; fullUrl and links
 * point at the internal HAPI server and are ignored.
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

final class MpiMatchService
{
    /** Code system of identifier.type in PatientDO (guide 0.2.2, CSIdentificadoresPersona). */
    public const IDENTIFIER_TYPE_SYSTEM = 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona';

    /** FHIR extension on Bundle.entry.search with the MPI's opinion of the match. */
    public const MATCH_GRADE_URL = 'http://hl7.org/fhir/StructureDefinition/match-grade';

    /** Sub path of the operation under the FHIR endpoint. */
    public const OPERATION = '$match';

    private DorHttpClient $client;
    private MpiPatientParser $parser;
    private string $identifierSystem;
    private string $identifierType;
    private string $patientProfile;

    /**
     * @param DorHttpClient    $client           The platform client.
     * @param MpiPatientParser $parser           Configured with the same identifier system.
     * @param string           $identifierSystem Setting patient_identifier_system.
     * @param string           $identifierType   Setting patient_identifier_type, for example CED.
     * @param string           $patientProfile   Canonical URL of PatientDO (setting profile_base_url + "/PatientDO").
     * @throws \InvalidArgumentException When a value is empty.
     */
    public function __construct(DorHttpClient $client, MpiPatientParser $parser, string $identifierSystem, string $identifierType, string $patientProfile)
    {
        if (trim($identifierSystem) === '' || trim($identifierType) === '' || trim($patientProfile) === '') {
            throw new \InvalidArgumentException('Identifier system, identifier type and patient profile are required');
        }
        $this->client = $client;
        $this->parser = $parser;
        $this->identifierSystem = trim($identifierSystem);
        $this->identifierType = trim($identifierType);
        $this->patientProfile = trim($patientProfile);
    }

    /**
     * Parameters body for $match.
     *
     * @param MpiSearchCriteria $criteria Valid criteria; every filled field goes into the Patient.
     * @return array Decoded FHIR Parameters.
     * @throws \LogicException When the criteria hold errors or nothing was filled.
     */
    public function parameters(MpiSearchCriteria $criteria): array
    {
        if ($criteria->errors !== [] || (!$criteria->hasCedula() && $criteria->filledCount() === 0)) {
            throw new \LogicException('Match criteria are not valid');
        }
        return [
            'resourceType' => 'Parameters',
            'parameter' => [
                ['name' => 'resourceType', 'valueString' => 'Patient'],
                ['name' => 'resource', 'resource' => $this->patient($criteria)],
            ],
        ];
    }

    /**
     * POST {fhir}/$match.
     *
     * @param MpiSearchCriteria $criteria See parameters().
     * @return list<MpiMatchCandidate> In the MPI's order (best first); empty when none.
     * @throws \LogicException    See parameters().
     * @throws MpiException       On a non-2xx answer (OperationOutcome issues attached) or a body that is not a searchset.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function match(MpiSearchCriteria $criteria): array
    {
        $body = json_encode($this->parameters($criteria), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $path = $this->client->settings()->path(ConnectionSettings::FHIR) . '/' . self::OPERATION;
        $response = $this->client->post(ConnectionSettings::FHIR, $body, self::OPERATION);
        if (!$response->isSuccess()) {
            throw new MpiException('match', $path, $response->status, $response->issues());
        }
        try {
            return $this->parseCandidates($response->json() ?? []);
        } catch (\UnexpectedValueException $e) {
            throw new MpiException('match', $path, $response->status);
        }
    }

    /**
     * @param array $bundle Decoded $match answer.
     * @return list<MpiMatchCandidate> Entries that are not a valid Patient are skipped.
     * @throws \UnexpectedValueException When $bundle is not a searchset Bundle.
     */
    public function parseCandidates(array $bundle): array
    {
        if (($bundle['resourceType'] ?? null) !== 'Bundle' || ($bundle['type'] ?? null) !== 'searchset') {
            throw new \UnexpectedValueException('$match response is not a searchset Bundle');
        }
        $entries = is_array($bundle['entry'] ?? null) ? array_slice($bundle['entry'], 0, MpiPatientParser::MAX_ENTRIES) : [];
        $candidates = [];
        foreach ($entries as $entry) {
            $resource = is_array($entry) && is_array($entry['resource'] ?? null) ? $entry['resource'] : [];
            $patient = $this->parser->parsePatient($resource);
            if ($patient === null) {
                continue;
            }
            $search = is_array($entry['search'] ?? null) ? $entry['search'] : [];
            $candidates[] = new MpiMatchCandidate($patient, self::score($search), self::grade($search));
        }
        return $candidates;
    }

    /** @return array PatientDO with only the filled fields. */
    private function patient(MpiSearchCriteria $criteria): array
    {
        $values = $criteria->values;
        $patient = ['resourceType' => 'Patient', 'meta' => ['profile' => [$this->patientProfile]]];
        if ($criteria->hasCedula()) {
            $patient['identifier'] = [[
                'type' => ['coding' => [['system' => self::IDENTIFIER_TYPE_SYSTEM, 'code' => $this->identifierType]]],
                'system' => $this->identifierSystem,
                'value' => $criteria->cedula,
            ]];
        }
        $name = array_filter([
            'family' => $values['family'] ?? null,
            // One element as typed: the test MPI scored 1674 at 0.75 with "prueba final" and 0.73 with "prueba", "final".
            'given' => isset($values['given']) ? [$values['given']] : null,
        ]);
        if ($name !== []) {
            $patient['name'] = [$name];
        }
        $patient += array_filter(['gender' => $values['gender'] ?? null, 'birthDate' => $values['birth_date'] ?? null]);
        $telecom = [];
        foreach (['phone' => 'phone', 'email' => 'email'] as $field => $system) {
            if (isset($values[$field])) {
                $telecom[] = ['system' => $system, 'value' => $values[$field]];
            }
        }
        if ($telecom !== []) {
            $patient['telecom'] = $telecom;
        }
        if (isset($values['province'])) {
            $patient['address'] = [['state' => $values['province']]];
        }
        return $patient;
    }

    private static function score(array $search): ?float
    {
        $score = $search['score'] ?? null;
        if (!is_int($score) && !is_float($score)) {
            return null;
        }
        return max(0.0, min(1.0, (float)$score));
    }

    private static function grade(array $search): string
    {
        foreach (is_array($search['extension'] ?? null) ? array_slice($search['extension'], 0, 10) : [] as $extension) {
            if (is_array($extension) && ($extension['url'] ?? null) === self::MATCH_GRADE_URL && is_string($extension['valueCode'] ?? null)) {
                return $extension['valueCode'];
            }
        }
        return '';
    }
}
