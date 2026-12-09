<?php

/**
 * "Documentos en la red" use cases (spec F3 steps 1 to 3): list the network
 * documents of a chart, open one, and take a PDF out of it.
 *
 * Every listed document is recorded in paio_dor_document_seen. A document can
 * be opened only for a chart it was listed for, so a request cannot pull an
 * arbitrary documentId into another chart.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;

final class NetworkDocumentsService
{
    private DocumentRegistryService $registry;
    private DocumentRetrieveService $retriever;
    private DocumentSeenRepository $seen;

    public function __construct(DocumentRegistryService $registry, DocumentRetrieveService $retriever, DocumentSeenRepository $seen)
    {
        $this->registry = $registry;
        $this->retriever = $retriever;
        $this->seen = $seen;
    }

    /**
     * ITI-67 for one chart, then the issuing organization of each document:
     * from the index, else from a previous visit, else by reading the document
     * (ITI-68), at most $orgLookupMax reads.
     *
     * @param array{pid: int, system: string, value: string} $patient      From DocumentPatients::find().
     * @param list<string>                                  $typeKeys     Setting received_document_types.
     * @param string                                        $statusFilter Setting status_filter.
     * @param int                                           $orgLookupMax Setting documents_org_lookup_max, 0 to 50.
     * @return list<NetworkDocument> Newest first.
     * @throws \InvalidArgumentException See DocumentRegistryService::queries().
     * @throws DocumentException  On an ITI-67 failure.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     * @throws \RuntimeException  When a seen row cannot be written.
     */
    public function listForPatient(array $patient, array $typeKeys, string $statusFilter, int $orgLookupMax): array
    {
        $pid = (int)($patient['pid'] ?? 0);
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid is required');
        }
        $documents = $this->registry->search((string)$patient['system'], (string)$patient['value'], $typeKeys, $statusFilter);
        $known = $this->seen->organizations($pid);
        $lookups = 0;
        $bundleIds = [];
        foreach ($documents as $i => $document) {
            if ($document->organization !== '' || $document->documentId === '') {
                continue;
            }
            if (isset($known[$document->documentId])) {
                $documents[$i] = $document->withOrganization($known[$document->documentId]);
                continue;
            }
            if ($lookups >= max(0, $orgLookupMax)) {
                continue;
            }
            $lookups++;
            $found = $this->organizationFromDocument($document->documentId);
            if ($found !== null) {
                $documents[$i] = $document->withOrganization($found['organization']);
                $bundleIds[$document->documentId] = $found['bundle_id'];
            }
        }
        $this->recordAll($pid, $documents, $bundleIds);
        return $documents;
    }

    /**
     * ITI-68 for a document listed for this chart.
     *
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @return array{seen: array, document: array} The seen row (index_id, type...) and the parsed view model.
     * @throws \InvalidArgumentException When the document was not listed for this chart.
     * @throws DocumentException  On an ITI-68 failure or a Bundle without Composition.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function open(int $pid, string $documentId): array
    {
        $seen = $this->requireListed($pid, $documentId);
        $bundle = $this->retriever->retrieve($documentId);
        try {
            $document = (new ReceivedDocumentParser())->parse($bundle);
        } catch (\UnexpectedValueException $e) {
            throw new DocumentException('retrieve', 'Composition', 200);
        }
        $this->seen->rememberRetrieved($pid, $documentId, $document['bundle_id'], ReceivedDocumentParser::organizationName($bundle));
        return ['seen' => $seen, 'document' => $document];
    }

    /**
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @param string $locator    PDF locator from the view model.
     * @return array{bytes: string, title: string}|null Null when the document holds no such PDF.
     * @throws \InvalidArgumentException When the document was not listed for this chart.
     * @throws DocumentException  On an ITI-68 failure.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function pdf(int $pid, string $documentId, string $locator): ?array
    {
        $this->requireListed($pid, $documentId);
        return ReceivedDocumentParser::pdf($this->retriever->retrieve($documentId), $locator);
    }

    /**
     * ITI-68 for a document listed for this chart, returning the Bundle as
     * received (slice 09 takes PDF bytes or builds a summary from it).
     *
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @return array{seen: array, bundle: array} The seen row and the document Bundle.
     * @throws \InvalidArgumentException When the document was not listed for this chart.
     * @throws DocumentException  On an ITI-68 failure.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function retrieveListed(int $pid, string $documentId): array
    {
        $seen = $this->requireListed($pid, $documentId);
        return ['seen' => $seen, 'bundle' => $this->retriever->retrieve($documentId)];
    }

    private function requireListed(int $pid, string $documentId): array
    {
        if (!DocumentIdResolver::isValid($documentId)) {
            throw new \InvalidArgumentException('Invalid document id');
        }
        $seen = $this->seen->find($pid, $documentId);
        if ($seen === null) {
            throw new \InvalidArgumentException('Document not listed for this chart');
        }
        return $seen;
    }

    /** @return array{organization: string, bundle_id: string}|null Null when the read fails or names no organization. */
    private function organizationFromDocument(string $documentId): ?array
    {
        try {
            $bundle = $this->retriever->retrieve($documentId);
        } catch (DocumentException | DorClientException | \InvalidArgumentException $e) {
            // The list stays usable without the organization; the failure is logged, not hidden.
            error_log('[PAIO DOR] organization lookup ' . $documentId . ': ' . $e->getMessage());
            return null;
        }
        $name = ReceivedDocumentParser::organizationName($bundle);
        return $name === '' ? null : ['organization' => $name, 'bundle_id' => FhirText::str($bundle['id'] ?? '')];
    }

    /** @param array<string, string> $bundleIds documentId => Bundle.id learnt during the organization lookup. */
    private function recordAll(int $pid, array $documents, array $bundleIds): void
    {
        foreach ($documents as $document) {
            if ($document->documentId === '') {
                continue;
            }
            $this->seen->record($pid, $document);
            if (isset($bundleIds[$document->documentId])) {
                $this->seen->rememberRetrieved($pid, $document->documentId, $bundleIds[$document->documentId], $document->organization);
            }
        }
    }
}
