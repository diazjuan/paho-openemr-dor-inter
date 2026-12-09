<?php

/**
 * Feature 09-attach: "Adjuntar a la historia" with recorded ITI-68
 * responses. Covers the duplicate guard (pid, document_id, kind), the PDF
 * saved with its original bytes, the summary fallback for a document
 * without PDF (text and escaped PDF HTML), the "Nuevo" marker logic, and the
 * security rules of the schema, endpoint and audit message.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Documents/AttachTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\AttachmentRepository;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\AttachService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\ChartDocumentStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentCategoryService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentReferenceParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRegistryService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRetrieveService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NetworkDocument;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NetworkDocumentsService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NewDocumentsMarker;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\ReceivedSummaryWriter;

require_once __DIR__ . '/../bootstrap.php';

const LAB_ID = 'cdbf8eb209f027dd2148220777af1fc7db995ebe';
const IPS_ID = '5fa1d69ab1721c977145bfb6292a91cba323013f';

/** paio_dor_attachment in memory, with the same unique key as the table. */
final class MemoryAttachments extends AttachmentRepository
{
    /** @var array<string, array> "pid|documentId|kind" => row */
    public array $rows = [];

    public function claim(int $pid, string $documentId, string $kind, int $userId): ?int
    {
        $key = $pid . '|' . $documentId . '|' . $kind;
        if (isset($this->rows[$key])) {
            return null;
        }
        $id = count($this->rows) + 1;
        $this->rows[$key] = ['id' => $id, 'pid' => $pid, 'document_id' => $documentId, 'kind' => $kind, 'user_id' => $userId,
            'openemr_document_id' => null, 'created_at' => '2026-12-08 10:00:00', 'user_name' => 'Ana Medina', 'username' => 'amedina'];
        return $id;
    }

    public function complete(int $id, int $openemrDocumentId, int $categoryId, string $fileName): void
    {
        foreach ($this->rows as $key => $row) {
            if ($row['id'] === $id) {
                $this->rows[$key] += ['category_id' => $categoryId, 'file_name' => $fileName];
                $this->rows[$key]['openemr_document_id'] = $openemrDocumentId;
            }
        }
    }

    public function release(int $id): void
    {
        foreach ($this->rows as $key => $row) {
            if ($row['id'] === $id && $row['openemr_document_id'] === null) {
                unset($this->rows[$key]);
            }
        }
    }

    public function find(int $pid, string $documentId, string $kind): ?array
    {
        return $this->rows[$pid . '|' . $documentId . '|' . $kind] ?? null;
    }
}

final class FakeCategories extends DocumentCategoryService
{
    public array $names = [];

    public function ensure(string $name): int
    {
        $this->names[] = $name;
        return 99;
    }
}

final class FakeStore extends ChartDocumentStore
{
    public array $saved = [];
    public bool $fail = false;

    public function save(int $pid, int $categoryId, string $fileName, string $mime, string $bytes, int $ownerId): int
    {
        if ($this->fail) {
            throw new \RuntimeException('Document not saved: disk full');
        }
        $this->saved[] = compact('pid', 'categoryId', 'fileName', 'mime', 'bytes', 'ownerId');
        return 500 + count($this->saved);
    }
}

/** Keeps the HTML instead of calling mPDF, so the escaping can be checked. */
final class HtmlPdfWriter extends ReceivedSummaryWriter
{
    public string $html = '';

    protected function pdf(string $html): string
    {
        $this->html = $html;
        return '%PDF-1.4 fake';
    }
}

function client(FakeTransport $transport): DorHttpClient
{
    $settings = new ConnectionSettings(
        'https://169.58.127.30:5000',
        ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
        'client-a',
        'secret-a',
        false,
        10,
        30
    );
    return new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
}

function listed(MemoryDocumentSeenRepository $seen, int $pid, string $id, string $type): void
{
    $seen->record($pid, new NetworkDocument('1413', $id, $type, '', 'current', '2026-11-30T13:54:49+00:00', '', 'urn:uuid:x', 'application/fhir+json'));
}

/** @return array{0: AttachService, 1: FakeTransport, 2: MemoryAttachments, 3: FakeStore, 4: FakeCategories} */
function service(string $format = 'text', ?ReceivedSummaryWriter $writer = null): array
{
    $transport = new FakeTransport();
    $transport->queue(HttpResult::response(200, json_encode(['access_token' => 'fake-token', 'token_type' => 'Bearer', 'expires_in' => 900])));
    $seen = new MemoryDocumentSeenRepository();
    listed($seen, 101, LAB_ID, '11502-2');
    listed($seen, 102, IPS_ID, '60591-5');
    $http = client($transport);
    $documents = new NetworkDocumentsService(new DocumentRegistryService($http, new DocumentReferenceParser()), new DocumentRetrieveService($http), $seen);
    $attachments = new MemoryAttachments();
    $store = new FakeStore();
    $categories = new FakeCategories();
    $service = new AttachService($documents, $attachments, $categories, $store, $writer ?? new ReceivedSummaryWriter(), 'Red Nacional', $format);
    return [$service, $transport, $attachments, $store, $categories];
}

$root = dirname(__DIR__, 2);
$lab = fixture('documents-iti68-lab-cdbf8eb2.json');
$ips = fixture('documents-iti68-ips-guide-5fa1d69a.json');
$labPdf = '';
foreach (json_decode($lab, true)['entry'] as $entry) {
    if (($entry['resource']['resourceType'] ?? '') === 'Binary') {
        $labPdf = base64_decode($entry['resource']['data'], true);
    }
}
check(str_starts_with($labPdf, '%PDF-'), 'LAB fixture carries a PDF Binary');

// PDF of the Amadita LAB: original bytes, configured category, one attachment row.
[$service, $transport, $attachments, $store, $categories] = service();
$transport->queue(HttpResult::response(200, $lab));
$result = $service->attach(101, LAB_ID, AttachService::REQUEST_AUTO, 7);
check($result['status'] === AttachService::STATUS_ATTACHED && $result['kind'] === 'pdf', 'LAB attaches its PDF');
check(count($store->saved) === 1 && $store->saved[0]['bytes'] === $labPdf, 'saved bytes are the original PDF bytes');
check($store->saved[0]['mime'] === 'application/pdf' && $store->saved[0]['categoryId'] === 99 && $categories->names === ['Red Nacional'], 'saved as application/pdf in the configured category');
check($store->saved[0]['fileName'] === 'LAB-20261130-cdbf8eb2.pdf' && $store->saved[0]['pid'] === 101 && $store->saved[0]['ownerId'] === 7, 'file name, chart and owner');
check($attachments->find(101, LAB_ID, 'pdf')['openemr_document_id'] === 501, 'attachment row keeps the OpenEMR document id');

// Duplicate guard: refused before any platform call, with who and when.
$requests = count($transport->requests);
$again = $service->attach(101, LAB_ID, AttachService::REQUEST_AUTO, 8);
check($again['status'] === AttachService::STATUS_DUPLICATE && count($store->saved) === 1, 'second attach refused, no second file');
check(count($transport->requests) === $requests, 'duplicate refused without calling the platform');
check($again['attachment']['user_name'] === 'Ana Medina' && $again['attachment']['created_at'] === '2026-12-08 10:00:00', 'refusal names who attached it and when');
check($attachments->claim(101, LAB_ID, 'pdf', 9) === null, 'unique key (pid, document_id, kind) refuses a second claim');
check($attachments->claim(102, LAB_ID, 'pdf', 9) !== null, 'same document on another chart is a different slot');

// The user may still add a summary of a document that has a PDF (D2).
$transport->queue(HttpResult::response(200, $lab));
$summary = $service->attach(101, LAB_ID, AttachService::REQUEST_SUMMARY, 7);
check($summary['status'] === AttachService::STATUS_ATTACHED && $summary['kind'] === 'summary', 'summary of a LAB is its own kind');
check($store->saved[1]['mime'] === 'text/plain' && str_ends_with($store->saved[1]['fileName'], '-resumen.txt'), 'text summary file');

// IPS without PDF: generated summary.
[$service, $transport, $attachments, $store] = service();
$transport->queue(HttpResult::response(200, $ips));
$result = $service->attach(102, IPS_ID, AttachService::REQUEST_AUTO, 7);
check($result['kind'] === 'summary' && $store->saved[0]['fileName'] === 'IPS-' . substr($store->saved[0]['fileName'], 4, 8) . '-5fa1d69a-resumen.txt', 'IPS without PDF attaches a summary');
$text = $store->saved[0]['bytes'];
check(str_contains($text, '== ') && str_contains($text, 'Summary generated by PAIO'), 'summary text has sections and the source note');
check(!str_contains($text, '"resourceType"'), 'summary leaves raw JSON out');

// Summary as PDF: every value escaped before rendering.
$writer = new HtmlPdfWriter();
[$service, $transport, , $store] = service('pdf', $writer);
$hostile = json_decode($ips, true);
foreach ($hostile['entry'] as $i => $entry) {
    if (($entry['resource']['resourceType'] ?? '') === 'Composition') {
        $hostile['entry'][$i]['resource']['title'] = '<script>alert(1)</script>';
    }
}
$transport->queue(HttpResult::response(200, json_encode($hostile)));
$service->attach(102, IPS_ID, AttachService::REQUEST_AUTO, 7);
check($store->saved[0]['mime'] === 'application/pdf' && str_ends_with($store->saved[0]['fileName'], '-resumen.pdf'), 'summary format pdf gives a PDF file');
check(!str_contains($writer->html, '<script>') && str_contains($writer->html, '&lt;script&gt;'), 'document text is escaped in the summary PDF');
checkThrows(static fn() => (new ReceivedSummaryWriter())->write([], '', 'docx'), \InvalidArgumentException::class, 'unknown summary format refused');

// A failed save frees the slot, so the user can try again.
[$service, $transport, $attachments, $store] = service();
$store->fail = true;
$transport->queue(HttpResult::response(200, $lab));
checkThrows(static fn() => $service->attach(101, LAB_ID, AttachService::REQUEST_AUTO, 7), \RuntimeException::class, 'save failure propagates');
check($attachments->rows === [], 'failed save releases the claimed row');

// Requests refused.
[$service] = service();
checkThrows(static fn() => $service->attach(101, 'ffffffffffffffffffffffffffffffffffffffff', AttachService::REQUEST_AUTO, 7), \InvalidArgumentException::class, 'document not listed for this chart refused');
checkThrows(static fn() => $service->attach(102, LAB_ID, AttachService::REQUEST_AUTO, 7), \InvalidArgumentException::class, 'document of another chart refused');
checkThrows(static fn() => $service->attach(101, LAB_ID, 'pdf;drop', 7), \InvalidArgumentException::class, 'unknown request refused');
check(AttachService::baseName('99999-9', '', '../../etc/passwd') === 'DOC-sinfecha-et', 'file name keeps only letters, digits and dashes');

// "Nuevo" marker: first listed at or after the start of the care.
$docs = [];
foreach (['a', 'b', 'c', 'd'] as $id) {
    $docs[] = new NetworkDocument('1', $id, '11502-2', '', 'current', '', '', '', '');
}
$rows = ['a' => '2026-12-08 09:00:00', 'b' => '2026-12-08 10:00:00', 'c' => '2026-12-08 10:00:01'];
$find = static fn(string $id): ?array => isset($rows[$id]) ? ['first_seen_at' => $rows[$id]] : null;
check(NewDocumentsMarker::newIds($docs, $find, '2026-12-08 10:00:00') === ['b' => true, 'c' => true, 'd' => true], 'documents first listed in this care are new, older ones are not');
check(NewDocumentsMarker::newIds($docs, $find, '2026-12-08 08:00:00') === ['a' => true, 'b' => true, 'c' => true, 'd' => true], 'first opening: every document is new');
check(NewDocumentsMarker::newIds($docs, $find, '2026-12-08 11:00:00') === ['d' => true], 'next opening: only documents never listed are new');

// Schema, endpoint and audit rules.
$schema = (string)file_get_contents($root . '/features/09-attach/schema.sql');
check(str_contains($schema, 'UNIQUE KEY `uq_pid_document_kind` (`pid`, `document_id`, `kind`)'), 'unique key on pid, document_id, kind');
check(str_contains($schema, '#IfNotTable paio_dor_attachment') && str_contains($schema, '#IfNotTable paio_dor_care_start'), 'tables created only when missing');
check(str_contains($schema, '#IfNotRow categories name Red Nacional'), 'default category created only when missing');
check(!preg_match('/\bDROP\b|\bTRUNCATE\b/i', $schema), 'schema never drops');
$endpoint = (string)file_get_contents($root . '/public/documents/attach.php');
check(str_contains($endpoint, "requireAcl('patients', 'med')") && str_contains($endpoint, 'requirePostCsrf()'), 'attach endpoint: patients/med and CSRF');
check(strpos($endpoint, 'requirePostCsrf()') < strpos($endpoint, 'AttachPage::attach'), 'CSRF checked before any work');
$page = (string)file_get_contents($root . '/src/Documents/AttachPage.php');
check(!preg_match('/token|secret|bytes|bundle/i', implode("\n", preg_grep('/AuditService::record/', explode("\n", $page)))), 'attach audit calls pass no token, secret or content');
$message = sprintf('kind %s, OpenEMR document %d, category %s', 'pdf', 501, 'Red Nacional');
check(AuditService::scrub($message) === $message, 'attach audit message is plain text');
check(AuditService::scrub('Bearer eyJhbGciOi.eyJzdWIiOiIx.sig') === 'Bearer [masked]', 'a token in a message would be masked');
$store = (string)file_get_contents($root . '/src/Documents/ChartDocumentStore.php');
check(str_contains($store, '->createDocument(') && !preg_match('/file_put_contents|fopen|move_uploaded_file/', $store), 'files go through the core document service only');
