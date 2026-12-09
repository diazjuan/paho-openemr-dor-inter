<?php

/**
 * Template variables for the result of "Adjuntar a la historia"
 * (public/documents/attach.php). Every outcome writes one audit row
 * document_attach: who (user id), what (document id, kind, OpenEMR document
 * id, category), when (row time). Never a token, a secret or document
 * content.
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

final class AttachPage
{
    public const ACTION = 'document_attach';

    /**
     * @param Page   $page       Current page.
     * @param int    $pid        Posted chart id.
     * @param string $documentId Posted mediator retrieval id.
     * @param string $request    Posted AttachService::REQUEST_AUTO or REQUEST_SUMMARY.
     * @return array Variables for documents/attach.html.twig.
     */
    public static function attach(Page $page, int $pid, string $documentId, string $request): array
    {
        $vars = [
            'state' => 'error', 'error' => null, 'kind' => '', 'file_name' => '', 'category' => '', 'attached' => null,
            'list_url' => $page->url('documents/index.php'), 'pid' => $pid,
            'view_url' => $page->url('documents/view.php') . '?pid=' . $pid . '&document_id=' . rawurlencode($documentId),
            'chart_documents_url' => self::chartDocumentsUrl($pid),
        ];
        try {
            $result = (new DocumentsFactory($page->services()))->attachService()->attach($pid, $documentId, $request, $page->userId());
        } catch (DorClientException | DocumentException | \InvalidArgumentException | \RuntimeException $e) {
            $vars['error'] = DocumentsPage::failure($page, $e, self::ACTION, $pid > 0 ? $pid : null, $documentId === '' ? null : mb_substr($documentId, 0, 128));
            $vars['error']['title'] = xl('The document was not attached to the chart.') . ' ' . $vars['error']['title'];
            return $vars;
        }
        $vars['kind'] = $result['kind'];
        $vars['attached'] = self::attachedInfo($result['attachment']);
        if ($result['status'] === AttachService::STATUS_DUPLICATE) {
            AuditService::record(self::ACTION, AuditService::OUTCOME_ERROR, $page->userId(), $pid, $documentId, 'refused: already attached, kind ' . $result['kind']);
            $vars['state'] = 'duplicate';
            return $vars;
        }
        AuditService::record(self::ACTION, AuditService::OUTCOME_OK, $page->userId(), $pid, $documentId, sprintf(
            'kind %s, OpenEMR document %d, category %s',
            $result['kind'],
            $result['openemr_document_id'],
            $result['category']
        ));
        $vars['state'] = 'attached';
        $vars['file_name'] = $result['file_name'];
        $vars['category'] = $result['category'];
        return $vars;
    }

    /**
     * "Ya adjuntado" text parts for a list or view row.
     *
     * @param array|null $row paio_dor_attachment row with user_name and username.
     * @return array{kind: string, date: string, user: string}|null
     */
    public static function attachedInfo(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        $user = trim((string)($row['user_name'] ?? ''));
        return [
            'kind' => (string)$row['kind'],
            'date' => DocumentsPage::formatDate((string)($row['created_at'] ?? '')),
            'user' => $user !== '' ? $user : (string)($row['username'] ?? ''),
        ];
    }

    /** Core patient Documents screen, the same URL the chart menu opens. */
    public static function chartDocumentsUrl(int $pid): string
    {
        return ($GLOBALS['webroot'] ?? '') . '/controller.php?document&list&patient_id=' . $pid;
    }
}
