<?php

/**
 * PDF carried by a received document (BundleLabDO Binary or an inline
 * DiagnosticReport.presentedForm). Requires patients/med.
 *
 * GET: pid, document_id, pdf (locator such as "b4"), download=1 for a file
 * download. Runs ITI-68 again (no document is stored) and sends the bytes
 * with Content-Type application/pdf and Content-Disposition, never as HTML
 * (spec "Security"). Fails with 404 text when the document was not listed
 * for this chart or holds no such PDF, 502 when the platform call fails.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentsFactory;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentsPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');

$pid = max(0, (int)($_GET['pid'] ?? 0));
$documentId = is_string($_GET['document_id'] ?? null) ? $_GET['document_id'] : '';
$locator = is_string($_GET['pdf'] ?? null) ? $_GET['pdf'] : '';
$download = ($_GET['download'] ?? '') === '1';

$pdf = null;
$status = 404;
if (preg_match('/^(b\d{1,4}|f\d{1,4}-\d{1,2})$/', $locator) === 1) {
    try {
        $pdf = (new DocumentsFactory($page->services()))->documents()->pdf($pid, $documentId, $locator);
    } catch (DorClientException | DocumentException $e) {
        DocumentsPage::failure($page, $e, 'document_pdf', $pid, $documentId);
        $status = 502;
    } catch (\InvalidArgumentException $e) {
        DocumentsPage::failure($page, $e, 'document_pdf', $pid, $documentId);
    }
}
if ($pdf === null) {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $status === 502 ? xl('The document could not be retrieved from the platform.') : xl('PDF not found in this document.');
    exit;
}

AuditService::record('document_pdf', AuditService::OUTCOME_OK, $page->userId(), $pid, $documentId, ($download ? 'download ' : 'inline ') . $locator);
$name = preg_replace('/[^A-Za-z0-9._-]/', '_', $pdf['title'] !== '' ? $pdf['title'] : $documentId . '.pdf');
if (!str_ends_with(strtolower($name), '.pdf')) {
    $name .= '.pdf';
}
header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf['bytes']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $pdf['bytes'];
