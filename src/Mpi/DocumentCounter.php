<?php

/**
 * Count of network documents for one MPI result: the optional "Documentos"
 * column of the search page (spec F2 step 2, setting mpi_documents_column).
 *
 * Sends the same ITI-67 search as "Documentos en la red":
 * GET {search}?patient.identifier={system}|{value}&status={status}&type={codes}
 * where the types are the setting received_document_types and the status the
 * setting status_filter. Several codes go in one type parameter separated by
 * commas (FHIR OR); the test platform honours it (checked 2026-12-08: 9
 * current documents for the test patient, 8 when limited to IPS and LAB).
 * The platform ignores _summary=count, so the count is Bundle.total, or the
 * number of entries when total is missing.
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

final class DocumentCounter
{
    /** Document type (setting option) => LOINC code, guide 0.2.2 document profiles. */
    public const TYPE_CODES = ['IPS' => '60591-5', 'LAB' => '11502-2', 'ECR' => '68991-9', 'ONCO' => '115562-1'];

    /** Code system of DocumentReference.type. */
    public const LOINC = 'http://loinc.org';

    /** Setting status_filter value => status parameter. */
    public const STATUS_VALUES = ['current' => 'current', 'superseded' => 'superseded', 'all' => 'current,superseded'];

    private DorHttpClient $client;
    private string $identifierSystem;
    private string $types;
    private string $status;

    /**
     * @param DorHttpClient $client           The platform client.
     * @param string        $identifierSystem Setting patient_identifier_system.
     * @param list<string>  $types            Setting received_document_types, for example ['IPS', 'LAB'].
     * @param string        $statusFilter     Setting status_filter: current, superseded or all.
     * @throws \InvalidArgumentException When the system is empty, no known type is given or the status is unknown.
     */
    public function __construct(DorHttpClient $client, string $identifierSystem, array $types, string $statusFilter)
    {
        $codes = [];
        foreach ($types as $type) {
            if (isset(self::TYPE_CODES[$type])) {
                $codes[] = self::LOINC . '|' . self::TYPE_CODES[$type];
            }
        }
        if (trim($identifierSystem) === '' || $codes === [] || !isset(self::STATUS_VALUES[$statusFilter])) {
            throw new \InvalidArgumentException('Identifier system, document types and status filter are required');
        }
        $this->client = $client;
        $this->identifierSystem = trim($identifierSystem);
        $this->types = implode(',', $codes);
        $this->status = self::STATUS_VALUES[$statusFilter];
    }

    /**
     * @param MpiPatient $patient One search result.
     * @return array Query pairs for the ITI-67 search of this patient.
     * @throws \InvalidArgumentException When the patient has no identifier of the configured system.
     */
    public function query(MpiPatient $patient): array
    {
        if (!$patient->hasNationalIdentifier()) {
            throw new \InvalidArgumentException('Patient has no national identifier');
        }
        return [
            ['patient.identifier', $this->identifierSystem . '|' . $patient->identifierValue],
            ['status', $this->status],
            ['type', $this->types],
        ];
    }

    /**
     * @param MpiPatient $patient One search result.
     * @return int|null Number of documents; null when the patient has no national identifier (documents are indexed by it).
     * @throws MpiException       On a non-2xx answer or a body that is not a searchset.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function count(MpiPatient $patient): ?int
    {
        if (!$patient->hasNationalIdentifier()) {
            return null;
        }
        $response = $this->client->get(ConnectionSettings::SEARCH, '', $this->query($patient));
        $path = $this->client->settings()->path(ConnectionSettings::SEARCH);
        if (!$response->isSuccess()) {
            throw new MpiException('documents', $path, $response->status, $response->issues());
        }
        $bundle = $response->json() ?? [];
        if (($bundle['resourceType'] ?? null) !== 'Bundle' || ($bundle['type'] ?? null) !== 'searchset') {
            throw new MpiException('documents', $path, $response->status);
        }
        if (is_int($bundle['total'] ?? null) && $bundle['total'] >= 0) {
            return $bundle['total'];
        }
        return is_array($bundle['entry'] ?? null) ? count($bundle['entry']) : 0;
    }
}
