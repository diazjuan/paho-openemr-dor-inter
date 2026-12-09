<?php

/**
 * Builds the network document services from the module settings for one
 * request. Only pages use it; tests build the services directly with fakes.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleServices;

final class DocumentsFactory
{
    private ModuleServices $services;

    public function __construct(ModuleServices $services)
    {
        $this->services = $services;
    }

    public function patients(): DocumentPatients
    {
        $settings = $this->services->settings();
        return new DocumentPatients((string)$settings->get('patient_identifier_system'), (string)$settings->get('patient_cedula_field'));
    }

    public function documents(): NetworkDocumentsService
    {
        $client = $this->services->httpClient();
        return new NetworkDocumentsService(
            new DocumentRegistryService($client, new DocumentReferenceParser()),
            new DocumentRetrieveService($client),
            new DocumentSeenRepository()
        );
    }

    /** Slice 09: "Adjuntar a la historia" with the category and summary format settings. */
    public function attachService(): AttachService
    {
        $settings = $this->services->settings();
        return new AttachService(
            $this->documents(),
            new AttachmentRepository(),
            new DocumentCategoryService(),
            new ChartDocumentStore(),
            new ReceivedSummaryWriter(),
            (string)$settings->get('documents_category'),
            (string)$settings->get('received_summary_format')
        );
    }

    /** @return list<string> Setting received_document_types. */
    public function typeKeys(): array
    {
        return $this->services->settings()->getList('received_document_types');
    }

    public function statusFilter(): string
    {
        return (string)$this->services->settings()->get('status_filter');
    }

    public function orgLookupMax(): int
    {
        return (int)$this->services->settings()->get('documents_org_lookup_max');
    }
}
