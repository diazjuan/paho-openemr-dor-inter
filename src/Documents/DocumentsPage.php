<?php

/**
 * Template variables for "Documentos en la red" and "Ver documento".
 * Endpoints in public/documents/ stay thin and call these methods.
 *
 * Every failure is shown per spec "Errors" and written to the audit table,
 * without the national identifier in the message.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

final class DocumentsPage
{
    /**
     * List page. With $pid > 0 and $run true, runs ITI-67 for that chart.
     *
     * @param Page $page Current page.
     * @param int  $pid  Selected chart, 0 for none.
     * @param bool $run  True on the POST that asks for the list.
     * @return array Variables for documents/index.html.twig.
     */
    public static function index(Page $page, int $pid, bool $run): array
    {
        $factory = new DocumentsFactory($page->services());
        $directory = $factory->patients();
        $patient = $directory->find($pid);
        $vars = self::baseVars($page) + [
            'patients' => self::choices($directory, $patient),
            'selected_pid' => $patient['pid'] ?? 0,
            'patient' => $patient,
            'input_error' => ($pid > 0 && $patient === null) ? xl('This patient has no national identifier. Import the patient from the MPI first.') : null,
            'searched' => false, 'rows' => [], 'error' => null,
            'filter_text' => self::filterText($factory),
        ];
        if (!$run || $patient === null) {
            return $vars;
        }
        try {
            // 09-attach: the boundary is read before the listing records first_seen_at.
            $boundary = (new CareStartRepository())->boundary($patient['pid']);
            $documents = $factory->documents()->listForPatient($patient, $factory->typeKeys(), $factory->statusFilter(), $factory->orgLookupMax());
            AuditService::record('documents_list', AuditService::OUTCOME_OK, $page->userId(), $patient['pid'], null, 'ITI-67, ' . count($documents) . ' document(s)');
        } catch (DorClientException | DocumentException | \InvalidArgumentException | \RuntimeException $e) {
            $vars['error'] = self::failure($page, $e, 'documents_list', $patient['pid'], null);
            return $vars;
        }
        $vars['searched'] = true;
        $vars['rows'] = self::rows($page, $patient['pid'], $documents);
        return self::markNewAndAttached($page, $vars, $patient['pid'], $documents, $boundary);
    }

    /**
     * "Ver documento": ITI-68 and the readable view.
     *
     * @param Page   $page       Current page.
     * @param int    $pid        Chart the document was listed for.
     * @param string $documentId Mediator retrieval id.
     * @return array Variables for documents/view.html.twig.
     */
    public static function view(Page $page, int $pid, string $documentId): array
    {
        $factory = new DocumentsFactory($page->services());
        $patient = $factory->patients()->find($pid);
        $vars = self::baseVars($page) + ['patient' => $patient, 'error' => null, 'doc' => null, 'ids' => [], 'type_label' => '',
            'back_url' => $page->url('documents/index.php') . '?pid=' . $pid];
        if ($patient === null) {
            $vars['error'] = ['title' => xl('Invalid request'), 'detail' => xl('This patient has no national identifier. Import the patient from the MPI first.'), 'issues' => [], 'http_status' => 0];
            return $vars;
        }
        try {
            $result = $factory->documents()->open($pid, $documentId);
        } catch (DorClientException | DocumentException | \InvalidArgumentException | \RuntimeException $e) {
            $vars['error'] = self::failure($page, $e, 'document_view', $pid, $documentId);
            return $vars;
        }
        AuditService::record('document_view', AuditService::OUTCOME_OK, $page->userId(), $pid, $documentId, 'ITI-68 ' . $result['document']['profile']);
        $seen = $result['seen'];
        $vars['doc'] = $result['document'];
        $vars['doc']['composition']['date'] = self::formatDate($result['document']['composition']['date']);
        $vars['type_label'] = DocumentTypes::label((string)$seen['type_code'], '');
        $vars['ids'] = [
            'mpi_patient_id' => $patient['mpi_patient_id'],
            'index_id' => (string)($seen['index_id'] ?? ''),
            'bundle_id' => $result['document']['bundle_id'],
            'document_id' => $documentId,
        ];
        $vars['pdf_url'] = $page->url('documents/pdf.php') . '?pid=' . $pid . '&document_id=' . rawurlencode($documentId) . '&pdf=';
        // 09-attach: "Adjuntar a la historia" buttons or who attached it and when.
        $attachments = new AttachmentRepository();
        $vars['attach_url'] = $page->url('documents/attach.php');
        $vars['attached_pdf'] = AttachPage::attachedInfo($attachments->find($pid, $documentId, AttachmentRepository::KIND_PDF));
        $vars['attached_summary'] = AttachPage::attachedInfo($attachments->find($pid, $documentId, AttachmentRepository::KIND_SUMMARY));
        return $vars;
    }

    /**
     * @param string $date FHIR date or instant.
     * @return string Short date in the OpenEMR format, plus HH:MM when the value has a time.
     */
    public static function formatDate(string $date): string
    {
        $time = $date === '' ? false : strtotime($date);
        if ($time === false) {
            return $date;
        }
        $day = date('Y-m-d', $time);
        $shown = function_exists('oeFormatShortDate') ? (string)oeFormatShortDate($day) : $day;
        return strlen($date) > 10 ? $shown . ' ' . date('H:i', $time) : $shown;
    }

    /**
     * Audit and describe a failure.
     *
     * @return array{title: string, detail: string, issues: list<array>, http_status: int}
     */
    public static function failure(Page $page, \Throwable $e, string $action, ?int $pid, ?string $targetId): array
    {
        if (!($e instanceof DorClientException && $e->kind === DorClientException::KIND_CONFIG)) {
            error_log('[PAIO DOR] ' . $action . ': ' . $e->getMessage());
        }
        $status = ($e instanceof DocumentException || $e instanceof DorClientException) ? $e->httpStatus : 0;
        $kind = $e instanceof DorClientException ? $e->kind : (new \ReflectionClass($e))->getShortName();
        AuditService::record($action, AuditService::OUTCOME_ERROR, $page->userId(), $pid, $targetId, $kind . ' HTTP ' . $status . ' ' . mb_substr($e->getMessage(), 0, 150));
        return DocumentMessages::describe($e, $page->services()->settings()->catalogue(), date('Y-m-d H:i:s'));
    }

    /** @param list<NetworkDocument> $documents */
    private static function rows(Page $page, int $pid, array $documents): array
    {
        $rows = [];
        foreach ($documents as $document) {
            $rows[] = [
                'index_id' => $document->indexId,
                'document_id' => $document->documentId,
                'type_code' => $document->typeCode,
                'type_label' => DocumentTypes::label($document->typeCode, $document->typeDisplay),
                'date' => self::formatDate($document->date),
                'organization' => $document->organization,
                'status' => $document->status,
                'status_label' => DocumentTypes::statusLabel($document->status),
                'view_url' => $document->documentId === '' ? '' : $page->url('documents/view.php') . '?pid=' . $pid . '&document_id=' . rawurlencode($document->documentId),
            ];
        }
        return $rows;
    }

    /**
     * 09-attach: "Nuevo" marker, new documents notice and "Adjuntar a la
     * historia" state of each row.
     *
     * @param list<NetworkDocument> $documents Listed documents, same order as $vars['rows'].
     */
    private static function markNewAndAttached(Page $page, array $vars, int $pid, array $documents, string $boundary): array
    {
        $seen = new DocumentSeenRepository();
        $newIds = NewDocumentsMarker::newIds($documents, static fn(string $id): ?array => $seen->find($pid, $id), $boundary);
        $attachments = (new AttachmentRepository())->forPatient($pid);
        foreach ($vars['rows'] as $i => $row) {
            $id = $row['document_id'];
            $vars['rows'][$i]['is_new'] = isset($newIds[$id]);
            $vars['rows'][$i]['attached'] = AttachPage::attachedInfo($attachments[$id][0] ?? null);
        }
        $vars['new_documents'] = ['count' => count($newIds), 'failed' => false, 'pid' => $pid, 'list_url' => ''];
        $vars['attach_url'] = $page->url('documents/attach.php');
        return $vars;
    }

    /** Linked charts, plus the requested chart when it is not linked but has an identifier. */
    private static function choices(DocumentPatients $directory, ?array $patient): array
    {
        $choices = $directory->linked();
        if ($patient !== null && !in_array($patient['pid'], array_column($choices, 'pid'), true)) {
            array_unshift($choices, ['pid' => $patient['pid'], 'name' => $patient['name'], 'identifier' => $patient['value']]);
        }
        return $choices;
    }

    private static function filterText(DocumentsFactory $factory): string
    {
        $types = [];
        foreach ($factory->typeKeys() as $key) {
            $types[] = $key . ' ' . (DocumentTypes::CODES[$key] ?? '');
        }
        $statuses = array_map([DocumentTypes::class, 'statusLabel'], DocumentTypes::statuses($factory->statusFilter()));
        return sprintf(xl('Types: %s. Status: %s.'), implode(', ', $types), implode(', ', $statuses));
    }

    private static function baseVars(Page $page): array
    {
        return [
            'list_url' => $page->url('documents/index.php'),
            // 15-import-ips: "Importar elementos" on IPS rows; '' hides it (setting ips_item_import off).
            'ips_import_url' => $page->services()->settings()->get('ips_item_import') ? $page->url('import-ips/index.php') : '',
        ];
    }
}
