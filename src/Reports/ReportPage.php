<?php

/**
 * "Notificar caso o cáncer" screen (issue 25): patient search, kind of
 * document (case notification or cancer registry), diagnosis taken from the
 * chart's active problems, the few fields the guide requires, preview,
 * Validar (local checks and the optional remote $validate), Enviar and the
 * history of this kind of document for the patient.
 *
 * The endpoint checks patients/med and CSRF before calling these methods.
 * Messages are English sources for xl(); the template translates them.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Reports;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\CurlTransport;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ChartReader;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPreview;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsValidator;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\RemoteValidator;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublicationRepository;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishService;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\TransactionBuilder;

final class ReportPage
{
    public const ACTION_VALIDATE = 'validate';
    public const ACTION_SEND = 'send';

    /**
     * Template variables for @paio_dor/reports/index.html.twig.
     *
     * @param Page  $page     Current page.
     * @param array $request  GET or POST fields: pid, q, kind, problem and the ReportInput fields.
     * @param bool  $validate Run the remote $validate as well.
     * @return array
     */
    public static function vars(Page $page, array $request, bool $validate = false): array
    {
        $services = $page->services();
        $options = IpsOptions::fromSettings($services->settings());
        $pid = (int)($request['pid'] ?? 0);
        $query = is_string($request['q'] ?? null) ? trim($request['q']) : '';
        $kind = ($request['kind'] ?? '') === ReportCodes::ONCO ? ReportCodes::ONCO : ReportCodes::ECR;
        $publicationId = (int)($request['publication'] ?? 0);
        $repository = new PublicationRepository();
        $vars = [
            'pid' => $pid, 'query' => $query, 'kind' => $kind, 'kinds' => ReportCodes::KINDS,
            'verifications' => ReportCodes::VERIFICATION,
            'patients' => (new ChartReader())->search($query),
            'form_url' => $page->url('reports/index.php'),
            'settings_url' => $page->url('settings/index.php#group-institution'),
            'chart' => null, 'diagnoses' => [], 'case' => null, 'warnings' => [], 'can_send' => false, 'setup_ok' => false,
            'json' => '', 'validation' => null, 'error' => null,
            'submit_key' => bin2hex(random_bytes(16)),
            'notice' => PublishPage::NOTICES[(string)($request['pub_notice'] ?? '')] ?? null,
            'result' => null, 'history' => [],
        ];
        if ($pid <= 0) {
            return $vars;
        }
        $lookup = AtcLookupService::fromSettings($services->settings());
        $chart = (new ChartReader())->read($pid, $options, \Closure::fromCallable([$lookup, 'lookup']), date('Y-m-d'));
        if ($chart === null) {
            $vars['error'] = 'Patient not found.';
            return $vars;
        }
        $diagnoses = self::diagnoses($chart['problems'], $kind);
        // A fresh form starts from the first diagnosis of the chart; errors show once the doctor acts.
        $touched = isset($request['code']) || isset($request['problem']);
        if (!$touched && $diagnoses !== []) {
            $request['problem'] = $diagnoses[0]['id'];
        }
        $case = ReportInput::fromRequest(self::withProblem($request, $diagnoses), date('Y-m-d'));
        $bundle = (new ReportBuilder($options))->build($kind, $chart['patient'], $case, (new \DateTimeImmutable())->format('Y-m-d\TH:i:sP'));
        $warnings = self::warnings($chart, $case, $options, PublishOptions::fromSettings($services->settings()));
        $shown = $touched ? $warnings : array_values(array_filter($warnings, static fn(array $w): bool => !in_array($w['message'], $case['errors'], true)));
        $found = $publicationId > 0 ? $repository->find($publicationId, $pid) : null;
        $vars = array_merge($vars, [
            'chart' => $chart, 'diagnoses' => $diagnoses, 'case' => $case, 'warnings' => $shown,
            'can_send' => array_filter($warnings, static fn(array $w): bool => $w['blocking']) === [],
            // Form fields are checked again on Enviar, so only setup problems disable the button.
            'setup_ok' => array_filter($warnings, static fn(array $w): bool => $w['blocking'] && !in_array($w['message'], $case['errors'], true)) === [],
            'bundle' => $bundle,
            'json' => (string)json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'result' => $found === null ? null : PublishPage::display($found),
            'history' => array_map([PublishPage::class, 'display'], $repository->history($pid, 20, [$kind])),
        ]);
        if ($validate) {
            $vars['validation'] = self::validation($page, $options, $bundle, $pid);
        }
        return $vars;
    }

    /**
     * Rebuild the document from the chart and the form, then send it (POST action=send).
     *
     * @param Page  $page Current page (ACL and CSRF checked).
     * @param array $post $_POST: pid, kind, submit_key and the ReportInput fields.
     * @return string Relative URL to redirect to (303), showing the result.
     * @throws \InvalidArgumentException When the patient is missing or submit_key is malformed.
     */
    public static function send(Page $page, array $post): string
    {
        $vars = self::vars($page, $post);
        if ($vars['chart'] === null) {
            throw new \InvalidArgumentException('Patient not found');
        }
        if (!$vars['can_send']) {
            // Nothing is sent; the form comes back with its errors.
            return 'reports/index.php?' . http_build_query(self::formFields($vars));
        }
        $services = $page->services();
        $builder = new TransactionBuilder(PublishOptions::fromSettings($services->settings()));
        $service = new PublishService($services->httpClient(), new PublicationRepository(), $builder);
        $outcome = $service->publish([
            'pid' => $vars['pid'],
            'user_id' => $page->userId(),
            'encounter' => null,
            'document' => $vars['bundle'],
            'can_publish' => $vars['can_send'],
            'submit_key' => is_string($post['submit_key'] ?? null) ? $post['submit_key'] : '',
            'timestamp' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:sP'),
            'doc_type' => ReportCodes::docType($vars['kind']),
        ]);
        $query = http_build_query(self::formFields($vars) + ['publication' => $outcome['id']]
            + ($outcome['outcome'] !== PublishService::DONE ? ['pub_notice' => $outcome['outcome']] : []));
        return 'reports/index.php?' . $query;
    }

    /**
     * @param array $vars vars() result.
     * @return array Fields that reopen the same form (pid, kind, code, title, dates, topography).
     */
    public static function formFields(array $vars): array
    {
        $case = $vars['case'] ?? [];
        return ['pid' => $vars['pid'], 'kind' => $vars['kind']] + array_intersect_key($case, array_flip([
            'code', 'title', 'verification', 'recorded', 'onset', 'topography_code', 'topography_display',
        ]));
    }

    /**
     * Active problems that carry an ICD-10 code; for the cancer document only
     * malignant neoplasms (C00 to C97, D00 to D09).
     *
     * @param list<array> $problems ChartAssembler::problems() result.
     * @param string      $kind     ECR or ONCO.
     * @return list<array{id: int, code: string, title: string, onset: string, verification: string}>
     */
    public static function diagnoses(array $problems, string $kind): array
    {
        $out = [];
        foreach ($problems as $problem) {
            foreach ($problem['codes'] as $code) {
                if ($code['type'] !== 'ICD10') {
                    continue;
                }
                $value = ReportInput::icd10($code['code']);
                if ($kind === ReportCodes::ONCO && !str_starts_with($value, 'C') && !str_starts_with($value, 'D0')) {
                    continue;
                }
                $out[] = ['id' => $problem['id'], 'code' => $value, 'title' => $problem['title'],
                    'onset' => (string)($problem['onset'] ?? ''), 'verification' => (string)($problem['verification'] ?? '')];
                break;
            }
        }
        return $out;
    }

    /** A problem chosen in the list fills the fields the form left empty. */
    private static function withProblem(array $request, array $diagnoses): array
    {
        $id = (int)($request['problem'] ?? 0);
        foreach ($diagnoses as $d) {
            if ($d['id'] !== $id) {
                continue;
            }
            $request['code'] = $d['code'];
            $request['title'] = $d['title'];
            $request['onset'] = $d['onset'];
            if ($d['verification'] !== '') {
                $request['verification'] = $d['verification'];
            }
        }
        return $request;
    }

    private static function warnings(array $chart, array $case, IpsOptions $options, PublishOptions $publish): array
    {
        $warnings = [];
        if ($chart['patient']['identifier'] === null) {
            $warnings[] = ['message' => IpsPreview::MSG_NO_CEDULA, 'detail' => '', 'blocking' => true];
        }
        if ($options->orgValue === '') {
            $warnings[] = ['message' => IpsPreview::MSG_NO_ORG_VALUE, 'detail' => '', 'blocking' => true];
        }
        if ($publish->sourceValue === '') {
            $warnings[] = ['message' => 'The sender (sourceId) value is not set in Configuration.', 'detail' => '', 'blocking' => true];
        }
        foreach ($case['errors'] as $error) {
            $warnings[] = ['message' => $error, 'detail' => '', 'blocking' => true];
        }
        return $warnings;
    }

    private static function validation(Page $page, IpsOptions $options, array $bundle, int $pid): array
    {
        $connection = $page->services()->settings()->connection();
        $remote = new RemoteValidator(new CurlTransport(), $options->validateUrl, $connection->verifyTls, $connection->connectTimeout, $connection->readTimeout);
        $result = $remote->isConfigured() ? $remote->validate($bundle) : null;
        $errors = $result === null ? 0 : IpsValidator::errorCount($result['issues']);
        $failed = $errors > 0 || ($result !== null && $result['error'] !== null);
        AuditService::record('report_validate', $failed ? AuditService::OUTCOME_ERROR : AuditService::OUTCOME_OK, $page->userId(), $pid, null,
            'Errors: ' . $errors . ($result === null ? '' : '; remote HTTP ' . $result['status']));
        // Local checks are the blocking warnings already shown; the shared template lists none here.
        return ['local' => [], 'local_enabled' => true, 'remote' => $result, 'remote_url' => $remote->url()];
    }
}
