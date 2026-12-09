<?php

/**
 * ITI-67 Find Document References through DorHttpClient (spec F3 step 1).
 *
 * Sends GET {base}{search path}?patient.identifier={system}|{value}
 * &status={status}&type={loinc types}. One request per status value (see
 * DocumentTypes::statuses()). The searchset paging links are never followed:
 * they point at the internal registry on port 8080.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiSearchService;

final class DocumentRegistryService
{
    private DorHttpClient $client;
    private DocumentReferenceParser $parser;

    public function __construct(DorHttpClient $client, DocumentReferenceParser $parser)
    {
        $this->client = $client;
        $this->parser = $parser;
    }

    /**
     * @param string       $system       National identifier system.
     * @param string       $value        National identifier value (letters and digits).
     * @param list<string> $typeKeys     Setting received_document_types, for example ['IPS', 'LAB'].
     * @param string       $statusFilter Setting status_filter.
     * @return array<int|string, array{0: string, 1: string}> Query pairs for one status, in the order of the spec.
     * @throws \InvalidArgumentException On an empty system, an invalid value, no type or an unknown filter.
     */
    public static function queries(string $system, string $value, array $typeKeys, string $statusFilter): array
    {
        if (trim($system) === '' || preg_match(MpiSearchService::IDENTIFIER_PATTERN, $value) !== 1) {
            throw new \InvalidArgumentException('Invalid national identifier');
        }
        $type = DocumentTypes::typeFilter($typeKeys);
        $queries = [];
        foreach (DocumentTypes::statuses($statusFilter) as $status) {
            $queries[] = [['patient.identifier', trim($system) . '|' . $value], ['status', $status], ['type', $type]];
        }
        return $queries;
    }

    /**
     * @param string       $system       National identifier system.
     * @param string       $value        National identifier value.
     * @param list<string> $typeKeys     Enabled document types.
     * @param string       $statusFilter current, superseded or all.
     * @return list<NetworkDocument> Newest first, one per index id. Empty searchset gives [] ("Sin resultados").
     * @throws \InvalidArgumentException See queries().
     * @throws DocumentException  On a non-2xx answer or a body that is not a searchset.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function search(string $system, string $value, array $typeKeys, string $statusFilter): array
    {
        $path = $this->client->settings()->path(ConnectionSettings::SEARCH);
        $byIndex = [];
        foreach (self::queries($system, $value, $typeKeys, $statusFilter) as $query) {
            $response = $this->client->get(ConnectionSettings::SEARCH, '', $query);
            if (!$response->isSuccess()) {
                throw new DocumentException('search', $path, $response->status, $response->issues());
            }
            try {
                $documents = $this->parser->parseSearchset($response->json() ?? []);
            } catch (\UnexpectedValueException $e) {
                throw new DocumentException('search', $path, $response->status, $response->issues());
            }
            foreach ($documents as $document) {
                $byIndex[$document->indexId !== '' ? $document->indexId : 'doc:' . $document->documentId] = $document;
            }
        }
        $list = array_values($byIndex);
        usort($list, static fn(NetworkDocument $a, NetworkDocument $b): int => self::time($b->date) <=> self::time($a->date));
        return $list;
    }

    /** @return int Unix time of a FHIR date or instant; 0 when it cannot be read. */
    private static function time(string $date): int
    {
        $time = $date === '' ? false : strtotime($date);
        return $time === false ? 0 : $time;
    }
}
