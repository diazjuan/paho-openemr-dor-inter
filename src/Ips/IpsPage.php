<?php

/**
 * "Publicar IPS" screen (spec "Screens", F5 steps 1, 2 and 4): patient
 * selector, author selector, preview by section with warnings, inline ATC
 * picker, Validar (local rules and the optional remote $validate) and
 * Ver JSON. Nothing is published here (issue 11).
 *
 * The endpoint checks patients/med and CSRF before calling these methods.
 * Messages are English sources for xl(); the template translates them.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCode;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCodeCatalogue;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupService;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcMapRepository;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\CurlTransport;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\PdfIpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\PractitionerProfileService;

final class IpsPage
{
    public const ACTION_VALIDATE = 'validate';
    public const ACTION_ATC = 'atc_map';

    public const NOTICES = ['atc_saved' => 'ATC code saved in the mapping table. The preview was updated.'];

    /**
     * Template variables for @paio_dor/ips/index.html.twig.
     *
     * @param Page        $page       Current page.
     * @param int         $pid        Selected patient, 0 for none.
     * @param string      $query      Patient search text.
     * @param int         $authorId   users.id of the author; 0 uses IpsDefaultAuthor (setting ips_default_author).
     * @param bool        $validate   Run Validar (local rules and remote $validate).
     * @param string|null $notice     NOTICES key after a redirect.
     * @param string|null $error      English error of a failed POST.
     * @param array       $pdfRequest Request fields of the PDF picker (issue 14: pdf_form, pdf_attach,
     *                                pdf_ids); empty takes the default of the settings.
     * @return array
     */
    public static function vars(Page $page, int $pid, string $query, int $authorId, bool $validate, ?string $notice, ?string $error, array $pdfRequest = []): array
    {
        $services = $page->services();
        $options = IpsOptions::fromSettings($services->settings());
        $practitioners = new PractitionerProfileService($services->settings());
        $authorId = $authorId > 0 ? $authorId : IpsDefaultAuthor::resolve(
            trim((string)$services->settings()->get('ips_default_author')),
            $pid,
            $page->userId(),
            $practitioners
        );
        $vars = [
            'pid' => $pid, 'query' => $query, 'author_id' => $authorId,
            'authors' => $practitioners->listAuthors(),
            'patients' => (new ChartReader())->search($query),
            'notice' => $notice !== null ? (self::NOTICES[$notice] ?? null) : null,
            'error' => $error,
            'form_url' => $page->url('ips/index.php'),
            'profesionales_url' => $page->url('practitioner/index.php'),
            'settings_url' => $page->url('settings/index.php#group-ips'),
            'options' => [
                'composition_profile' => $options->compositionProfile, 'author_mode' => $options->authorMode,
                'medications_source' => $options->medicationsSource, 'unmapped' => $options->unmappedBehaviour,
                'local_validation' => $options->localValidation, 'validate_url' => $options->validateUrl,
            ],
            'chart' => null, 'preview' => null, 'json' => '', 'validation' => null, 'pdf' => null,
            'atc_codes' => (new AtcCodeCatalogue())->all(),
        ];
        if ($pid <= 0) {
            return $vars;
        }
        $lookup = AtcLookupService::fromSettings($services->settings());
        $today = date('Y-m-d');
        $chart = (new ChartReader())->read($pid, $options, \Closure::fromCallable([$lookup, 'lookup']), $today);
        if ($chart === null) {
            $vars['error'] = 'Patient not found.';
            return $vars;
        }
        $author = $authorId > 0 ? $practitioners->profile($authorId) : null;
        // Issue 14: chart PDFs chosen on this screen (D3a); refused files block publishing.
        $pdf = PdfIpsPage::state($services->settings(), $pid, $pdfRequest);
        $chart[PdfIpsPage::CHART_KEY] = $pdf['attachment'];
        $preview = (new IpsPreview($options, new IpsBuilder($options)))->preview($chart, $author, (new \DateTimeImmutable())->format('Y-m-d\TH:i:sP'));
        $preview = PdfIpsPage::decoratePreview($preview, $pdf);
        unset($pdf['attachment']);
        $vars['pdf'] = $pdf;
        $vars['chart'] = $chart;
        $vars['preview'] = $preview;
        $vars['json'] = (string)json_encode(PdfIpsPage::displayBundle($preview['bundle']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($validate) {
            $vars['validation'] = self::validation($page, $options, $preview, $pid);
        }
        return $vars;
    }

    /**
     * Save the ATC code chosen in the inline picker to the mapping table (D9).
     *
     * @param Page  $page Current page (ACL and CSRF already checked).
     * @param array $post $_POST: drug_name, atc_code, atc_display (optional).
     * @return string|null English error, null on success.
     */
    public static function saveAtc(Page $page, array $post): ?string
    {
        $name = is_string($post['drug_name'] ?? null) ? trim($post['drug_name']) : '';
        $code = AtcCode::normalize(is_string($post['atc_code'] ?? null) ? $post['atc_code'] : '');
        $display = is_string($post['atc_display'] ?? null) ? trim($post['atc_display']) : '';
        try {
            if ($code === null) {
                throw new \InvalidArgumentException('Enter an ATC code of 5 or 7 characters, such as A07CA or R03AC02.');
            }
            if ($display === '') {
                $display = (string)(new AtcCodeCatalogue())->display($code);
            }
            if ($display === '') {
                throw new \InvalidArgumentException('Enter the ATC name; the code is not in the ATC list.');
            }
            $result = (new AtcMapRepository())->save(null, $name, $code, $display, $page->userId());
        } catch (\InvalidArgumentException $e) {
            AuditService::record('ips_atc_map_save', AuditService::OUTCOME_ERROR, $page->userId(), null, null, $e->getMessage());
            return $e->getMessage();
        }
        AuditService::record('ips_atc_map_save', AuditService::OUTCOME_OK, $page->userId(), null, (string)$result['id'], 'Added ' . $code . ' from Publicar IPS');
        return null;
    }

    /**
     * @return array{local: list<array>, local_enabled: bool, remote: ?array, remote_url: string}
     */
    private static function validation(Page $page, IpsOptions $options, array $preview, int $pid): array
    {
        $connection = $page->services()->settings()->connection();
        $remote = new RemoteValidator(new CurlTransport(), $options->validateUrl, $connection->verifyTls, $connection->connectTimeout, $connection->readTimeout);
        $remoteResult = $remote->isConfigured() ? $remote->validate($preview['bundle']) : null;
        $errors = IpsValidator::errorCount($preview['local_issues']) + ($remoteResult === null ? 0 : IpsValidator::errorCount($remoteResult['issues']));
        $failed = $errors > 0 || ($remoteResult !== null && $remoteResult['error'] !== null);
        AuditService::record(
            'ips_validate',
            $failed ? AuditService::OUTCOME_ERROR : AuditService::OUTCOME_OK,
            $page->userId(),
            $pid,
            null,
            'Errors: ' . $errors . ($remoteResult === null ? '' : '; remote HTTP ' . $remoteResult['status'] . ($remoteResult['error'] !== null ? ' ' . $remoteResult['error'] : ''))
        );
        return [
            'local' => $preview['local_issues'],
            'local_enabled' => $options->localValidation,
            'remote' => $remoteResult,
            'remote_url' => $remote->url(),
        ];
    }
}
