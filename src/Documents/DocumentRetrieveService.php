<?php

/**
 * ITI-68 Retrieve Document through DorHttpClient (spec F3 step 3).
 *
 * Sends GET {base}{retrieve path} with {id} replaced by the documentId. The
 * request URL is always built from the settings, never taken from the
 * DocumentReference.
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

final class DocumentRetrieveService
{
    private DorHttpClient $client;

    public function __construct(DorHttpClient $client)
    {
        $this->client = $client;
    }

    /**
     * @param string $documentId Mediator retrieval id (see DocumentIdResolver).
     * @return array The decoded document Bundle (Bundle.type document).
     * @throws \InvalidArgumentException When $documentId is not a valid id.
     * @throws DocumentException  On a non-2xx answer (404: not found) or a body that is not a document Bundle.
     * @throws DorClientException On missing settings, network, timeout, TLS or token failure.
     */
    public function retrieve(string $documentId): array
    {
        if (!DocumentIdResolver::isValid($documentId)) {
            throw new \InvalidArgumentException('Invalid document id');
        }
        $path = $this->client->settings()->path(ConnectionSettings::RETRIEVE);
        $response = $this->client->get(ConnectionSettings::RETRIEVE, '', [], ['id' => $documentId]);
        if (!$response->isSuccess()) {
            throw new DocumentException('retrieve', $path, $response->status, $response->issues());
        }
        $bundle = $response->json();
        if (!is_array($bundle) || ($bundle['resourceType'] ?? null) !== 'Bundle' || ($bundle['type'] ?? null) !== 'document') {
            throw new DocumentException('retrieve', $path, $response->status, $response->issues());
        }
        return $bundle;
    }
}
