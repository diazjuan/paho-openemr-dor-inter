<?php

/**
 * Template variables for "Importar elementos del IPS" (spec F3 step 5, D5).
 * public/import-ips/index.php stays thin and calls these methods.
 *
 * Every request checks, in order: the setting ips_item_import, the chart's
 * national identifier, that the document was listed for this chart as an IPS,
 * then retrieves the document again (ITI-68). Failures are shown per spec
 * "Errors" and audited; refusals create nothing.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentIdResolver;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRetrieveService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentsFactory;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentSeenRepository;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentTypes;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPage;

final class ImportIpsPage
{
    /** Audit action of a confirm (spec "Module-Owned Tables", paio_dor_audit). */
    public const AUDIT_ACTION = 'ips_import';

    /**
     * @param Page   $page       Current page.
     * @param int    $pid        Chart the document was listed for.
     * @param string $documentId Mediator retrieval id.
     * @return array Variables for import-ips/review.html.twig.
     */
    public static function review(Page $page, int $pid, string $documentId): array
    {
        $vars = self::baseVars($page, $pid, $documentId);
        $context = self::context($page, $pid, $documentId, $vars);
        if ($context === null) {
            return $vars;
        }
        try {
            $review = self::service($page)->review($context['patient'], $documentId, $context['bundle']);
        } catch (\UnexpectedValueException | \RuntimeException | \InvalidArgumentException $e) {
            $vars['error'] = DocumentsPage::failure($page, $e, self::AUDIT_ACTION, $pid, $documentId);
            return $vars;
        }
        return self::reviewVars($vars, $review, $context['patient']);
    }

    /**
     * Import the ticked items, then show the review again with the result.
     *
     * @param Page         $page        Current page.
     * @param int          $pid         Chart.
     * @param string       $documentId  Mediator retrieval id.
     * @param list<string> $selectedIds Posted resource ids.
     * @param array{user_id: int, username: string, groupname: string} $actor Logged-in user.
     * @return array Variables for import-ips/review.html.twig, with result or refusal.
     */
    public static function confirm(Page $page, int $pid, string $documentId, array $selectedIds, array $actor): array
    {
        $vars = self::baseVars($page, $pid, $documentId);
        $context = self::context($page, $pid, $documentId, $vars);
        if ($context === null) {
            return $vars;
        }
        $service = self::service($page);
        try {
            $result = $service->import($context['patient'], $documentId, $context['bundle'], $selectedIds, $actor);
        } catch (ImportIpsException $e) {
            AuditService::record(self::AUDIT_ACTION, AuditService::OUTCOME_ERROR, $page->userId(), $pid, $documentId, 'Refused: ' . $e->reason);
            $vars['refusal'] = self::refusalText($e->reason);
        } catch (\UnexpectedValueException | \RuntimeException | \InvalidArgumentException $e) {
            $vars['error'] = DocumentsPage::failure($page, $e, self::AUDIT_ACTION, $pid, $documentId);
            return $vars;
        }
        if (isset($result)) {
            $vars['result'] = self::audit($page, $pid, $documentId, $result);
        }
        try {
            $review = $service->review($context['patient'], $documentId, $context['bundle']);
        } catch (\UnexpectedValueException | \RuntimeException | \InvalidArgumentException $e) {
            $vars['error'] = DocumentsPage::failure($page, $e, self::AUDIT_ACTION, $pid, $documentId);
            return $vars;
        }
        return self::reviewVars($vars, $review, $context['patient']);
    }

    /**
     * Spanish text (through xl) of a refusal.
     *
     * @param string $reason ImportIpsException reason.
     * @return string Message for the clinician.
     */
    public static function refusalText(string $reason): string
    {
        return match ($reason) {
            ImportIpsException::PATIENT_MISMATCH => xl('The patient identifier in the document does not match this PAIO patient. Nothing was imported.'),
            ImportIpsException::NOTHING_SELECTED => xl('Tick at least one item to import.'),
            ImportIpsException::UNKNOWN_ITEM => xl('The selection does not match the document. Open the review again. Nothing was imported.'),
            ImportIpsException::NOT_IPS => xl('Only IPS documents listed for this patient can be imported. Open the list again.'),
            ImportIpsException::DISABLED => xl('Importing IPS items is turned off in Configuration (Receiving).'),
            default => xl('Unexpected error'),
        };
    }

    /**
     * FHIR system => OpenEMR code type used for lists.diagnosis. The ATC
     * system comes from setting atc_system (07-atc).
     *
     * @param string $atcSystem Setting atc_system.
     * @return array<string, string>
     */
    public static function codeTypes(string $atcSystem): array
    {
        $types = [];
        foreach (IpsCodes::CODE_SYSTEMS as $type => $system) {
            $types[$system] = $types[$system] ?? $type;
        }
        $types[$atcSystem !== '' ? $atcSystem : 'http://www.whocc.no/atc'] = 'ATC';
        return $types;
    }

    /**
     * Chart, listed document and retrieved Bundle; on failure fills $vars and returns null.
     *
     * @return array{patient: array, bundle: array}|null
     */
    private static function context(Page $page, int $pid, string $documentId, array &$vars): ?array
    {
        $settings = $page->services()->settings();
        $factory = new DocumentsFactory($page->services());
        $patient = $factory->patients()->find($pid);
        $vars['patient'] = $patient;
        $refusal = match (true) {
            !$settings->get('ips_item_import') => ImportIpsException::DISABLED,
            $patient === null, !DocumentIdResolver::isValid($documentId) => ImportIpsException::NOT_IPS,
            default => null,
        };
        $seen = $refusal === null ? (new DocumentSeenRepository())->find($pid, $documentId) : null;
        if ($refusal === null && ($seen === null || (string)$seen['type_code'] !== DocumentTypes::CODES['IPS'])) {
            $refusal = ImportIpsException::NOT_IPS;
        }
        if ($refusal !== null) {
            AuditService::record(self::AUDIT_ACTION, AuditService::OUTCOME_ERROR, $page->userId(), $pid > 0 ? $pid : null, $documentId !== '' ? mb_substr($documentId, 0, 128) : null, 'Refused: ' . $refusal);
            $vars['refusal'] = self::refusalText($refusal);
            return null;
        }
        try {
            $bundle = (new DocumentRetrieveService($page->services()->httpClient()))->retrieve($documentId);
        } catch (DorClientException | DocumentException | \InvalidArgumentException $e) {
            $vars['error'] = DocumentsPage::failure($page, $e, self::AUDIT_ACTION, $pid, $documentId);
            return null;
        }
        $vars['organization'] = (string)($seen['issuing_org'] ?? '');
        return ['patient' => $patient, 'bundle' => $bundle];
    }

    private static function service(Page $page): IpsImportService
    {
        $settings = $page->services()->settings();
        $vitals = (bool)$settings->get('ips_import_vitals');
        return new IpsImportService(
            new ChartIssueStore(),
            new ImportItemRepository(),
            new IpsItemExtractor(self::codeTypes((string)$settings->get('atc_system')), $vitals),
            new ChartEquivalence((string)$settings->get('ips_import_match')),
            $vitals ? new ChartVitalsStore((string)$settings->get('ips_import_vitals_category'), (string)$settings->get('ips_import_vitals_class')) : null
        );
    }

    /** Audit one confirm and shape the result banner. */
    private static function audit(Page $page, int $pid, string $documentId, array $result): array
    {
        $byType = ['medical_problem' => 0, 'allergy' => 0, 'medication' => 0, VitalSignsMap::LIST_TYPE => 0];
        foreach ($result['created'] as $created) {
            $byType[$created['list_type']]++;
        }
        $message = sprintf('%d item(s) imported (problems %d, allergies %d, medications %d, vital signs %d); %d already imported; %d failed',
            count($result['created']), $byType['medical_problem'], $byType['allergy'], $byType['medication'], $byType[VitalSignsMap::LIST_TYPE],
            count($result['skipped']), count($result['failed']));
        $outcome = $result['failed'] === [] ? AuditService::OUTCOME_OK : AuditService::OUTCOME_ERROR;
        AuditService::record(self::AUDIT_ACTION, $outcome, $page->userId(), $pid, $documentId, $message);
        return ['created' => count($result['created']), 'skipped' => count($result['skipped']), 'failed' => count($result['failed']),
            'problems' => $byType['medical_problem'], 'allergies' => $byType['allergy'], 'medications' => $byType['medication'],
            'vitals' => $byType[VitalSignsMap::LIST_TYPE]];
    }

    private static function reviewVars(array $vars, array $review, array $patient): array
    {
        foreach ($review['groups'] as $g => $group) {
            foreach ($group['items'] as $i => $item) {
                $review['groups'][$g]['items'][$i]['begdate_shown'] = $item['begdate'] !== '' ? DocumentsPage::formatDate($item['begdate']) : '';
                $review['groups'][$g]['items'][$i]['enddate_shown'] = $item['enddate'] !== '' ? DocumentsPage::formatDate($item['enddate']) : '';
            }
        }
        $vars['review'] = $review;
        $vars['organization'] = $review['organization'] !== '' ? $review['organization'] : $vars['organization'];
        $vars['document_date'] = $review['document_date'] !== '' ? DocumentsPage::formatDate($review['document_date']) : '';
        $vars['chart_url'] = MpiPage::chartUrl((int)$patient['pid']);
        if (!$review['patient_ok'] && !isset($vars['refusal'])) {
            $vars['refusal'] = self::refusalText(ImportIpsException::PATIENT_MISMATCH);
        }
        return $vars;
    }

    private static function baseVars(Page $page, int $pid, string $documentId): array
    {
        return [
            'pid' => $pid, 'document_id' => $documentId, 'patient' => null, 'review' => null, 'result' => null,
            'refusal' => null, 'error' => null, 'organization' => '', 'document_date' => '', 'chart_url' => '',
            'vitals_on' => (bool)$page->services()->settings()->get('ips_import_vitals'),
            'form_url' => $page->url('import-ips/index.php'),
            'back_url' => $page->url('documents/index.php') . '?pid=' . $pid,
            'view_url' => $page->url('documents/view.php') . '?pid=' . $pid . '&document_id=' . rawurlencode($documentId),
        ];
    }
}
