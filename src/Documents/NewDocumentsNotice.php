<?php

/**
 * "N documentos nuevos en la red desde la última atención" on "Abrir" (D2).
 * The compare step of Abrir starts a new care and lists the network
 * documents of the chart (ITI-67); later steps of the same Abrir only count
 * from the database.
 *
 * The notice never blocks opening the chart: a platform failure is audited
 * and reported in the notice, and the chart still opens.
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

final class NewDocumentsNotice
{
    public const ACTION = 'documents_new_check';

    /**
     * @param Page $page      Current page.
     * @param int  $pid       Chart being opened.
     * @param bool $startCare True on the first step of Abrir: start a care and call ITI-67.
     * @return array{count: int, failed: bool, pid: int, list_url: string}|null Null when the setting is
     *         off, the user lacks patients/med, or the chart has no national identifier.
     */
    public static function forOpen(Page $page, int $pid, bool $startCare): ?array
    {
        if ($pid <= 0 || !$page->services()->settings()->get('documents_notice_on_open') || !$page->allowed('patients', 'med')) {
            return null;
        }
        $factory = new DocumentsFactory($page->services());
        $patient = $factory->patients()->find($pid);
        if ($patient === null) {
            return null;
        }
        $notice = ['count' => 0, 'failed' => false, 'pid' => $pid, 'list_url' => $page->url('documents/index.php')];
        $care = new CareStartRepository();
        if (!$startCare) {
            $notice['count'] = $care->newCount($pid);
            return $notice;
        }
        try {
            $boundary = $care->start($pid, $page->userId());
            $documents = $factory->documents()->listForPatient($patient, $factory->typeKeys(), $factory->statusFilter(), $factory->orgLookupMax());
        } catch (DorClientException | DocumentException | \InvalidArgumentException | \RuntimeException $e) {
            DocumentsPage::failure($page, $e, self::ACTION, $pid, null);
            $notice['failed'] = true;
            return $notice;
        }
        $seen = new DocumentSeenRepository();
        $notice['count'] = count(NewDocumentsMarker::newIds($documents, static fn(string $id): ?array => $seen->find($pid, $id), $boundary));
        AuditService::record(self::ACTION, AuditService::OUTCOME_OK, $page->userId(), $pid, null, 'ITI-67, ' . count($documents) . ' document(s), ' . $notice['count'] . ' new');
        return $notice;
    }
}
