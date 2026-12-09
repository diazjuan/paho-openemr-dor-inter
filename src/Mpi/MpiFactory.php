<?php

/**
 * Builds the MPI search and import services from the module settings for one
 * request. Only pages use it; tests build the services directly with fakes.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleServices;
use OpenEMR\Services\PatientService;

final class MpiFactory
{
    private ModuleServices $services;
    private ?PatientLinkRepository $links = null;

    public function __construct(ModuleServices $services)
    {
        $this->services = $services;
    }

    /** @return string Setting patient_identifier_system. */
    public function identifierSystem(): string
    {
        return (string)$this->services->settings()->get('patient_identifier_system');
    }

    /** @return string Setting patient_cedula_field. */
    public function cedulaField(): string
    {
        return (string)$this->services->settings()->get('patient_cedula_field');
    }

    /** @return bool Setting patient_cedula_copy_pubpid (issue 20). */
    public function copyPubpid(): bool
    {
        return (bool)$this->services->settings()->get('patient_cedula_copy_pubpid');
    }

    public function search(): MpiSearchService
    {
        $parser = new MpiPatientParser($this->identifierSystem(), (string)$this->services->settings()->get('second_surname_extension_url'));
        return new MpiSearchService($this->services->httpClient(), $parser, $this->identifierSystem());
    }

    /**
     * @return MpiMatchService $match with the PatientDO profile from setting profile_base_url.
     * @throws \InvalidArgumentException When a required setting is empty.
     */
    public function matchService(): MpiMatchService
    {
        $settings = $this->services->settings();
        $parser = new MpiPatientParser($this->identifierSystem(), (string)$settings->get('second_surname_extension_url'));
        return new MpiMatchService(
            $this->services->httpClient(),
            $parser,
            $this->identifierSystem(),
            (string)$settings->get('patient_identifier_type'),
            rtrim((string)$settings->get('profile_base_url'), '/') . '/PatientDO'
        );
    }

    /**
     * @return DocumentCounter Uses settings received_document_types and status_filter.
     * @throws \InvalidArgumentException When no known document type is selected.
     */
    public function documentCounter(): DocumentCounter
    {
        $settings = $this->services->settings();
        return new DocumentCounter(
            $this->services->httpClient(),
            $this->identifierSystem(),
            $settings->getList('received_document_types'),
            (string)$settings->get('status_filter')
        );
    }

    public function links(): PatientLinkRepository
    {
        return $this->links ??= new PatientLinkRepository();
    }

    public function matcher(): PatientMatcher
    {
        return new PatientMatcher($this->links(), $this->cedulaField(), $this->copyPubpid());
    }

    /**
     * @return PatientImportService Uses OpenEMR's PatientService to create the chart.
     */
    public function importer(): PatientImportService
    {
        $insert = static function (array $data): int {
            $result = (new PatientService())->insert($data);
            if (!$result->isValid()) {
                $details = [];
                foreach ((array)$result->getValidationMessages() as $field => $messages) {
                    $details[] = $field . ': ' . (is_array($messages) ? implode(', ', array_map('strval', $messages)) : (string)$messages);
                }
                foreach ((array)$result->getInternalErrors() as $error) {
                    $details[] = is_scalar($error) ? (string)$error : json_encode($error);
                }
                throw new ImportException('OpenEMR rejected the patient data.', $details);
            }
            return (int)($result->getData()[0]['pid'] ?? 0);
        };
        return new PatientImportService(
            $this->links(),
            $this->matcher(),
            \Closure::fromCallable($insert),
            $this->cedulaField(),
            (string)$this->services->settings()->get('patient_identifier_type'),
            $this->copyPubpid()
        );
    }
}
