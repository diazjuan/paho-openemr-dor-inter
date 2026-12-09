<?php

/**
 * Template variables for "Abrir" with demographics compare (spec F2 step 4,
 * D1). public/demographics/open.php stays thin and calls these methods.
 *
 * Template states:
 * - open:    the chart opens at once (no differences, compare off, or the MPI
 *            read failed; then notice carries the Spanish explanation).
 * - panel:   differences listed with a checkbox each, "Actualizar datos" and
 *            "Abrir sin actualizar".
 * - updated: the checked fields were written; the chart opens.
 * - error:   the chart cannot be opened from here (no chart, wrong link).
 *
 * Every outcome writes one audit row: demographics_compare or
 * demographics_update, with field names only, never values.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Demographics;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiException;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatientParser;

final class DemographicsPage
{
    public const ACTION_COMPARE = 'demographics_compare';
    public const ACTION_UPDATE = 'demographics_update';

    /** Gender option => English source, same labels as the search results. */
    private const GENDER_LABELS = ['Female' => 'Female', 'Male' => 'Male'];

    /**
     * "Abrir": compare, then open or show the panel.
     *
     * @param Page   $page  Current page.
     * @param int    $pid   Posted chart id.
     * @param string $mpiId Posted MPI Patient.id.
     * @return array Variables for demographics/open.html.twig.
     */
    public static function open(Page $page, int $pid, string $mpiId): array
    {
        $vars = self::baseVars($page, $pid, $mpiId);
        if ($vars['state'] === 'error') {
            return $vars;
        }
        if (!$page->services()->settings()->get('demographics_compare')) {
            return ['state' => 'open'] + $vars;
        }
        try {
            $result = DemographicsFactory::service($page->services())->compare($pid, $mpiId);
        } catch (DemographicsException $e) {
            return self::refused($page, $e, self::ACTION_COMPARE, $vars);
        } catch (DorClientException | MpiException | \InvalidArgumentException | \UnexpectedValueException $e) {
            $vars['notice'] = self::mpiFailure($page, $e, self::ACTION_COMPARE, $pid, $mpiId);
            $vars['notice']['lead'] = xl('The data could not be compared with the MPI. The chart opens without changes.');
            return ['state' => 'open'] + $vars;
        }
        $names = array_column($result['differences'], 'key');
        AuditService::record(self::ACTION_COMPARE, AuditService::OUTCOME_OK, $page->userId(), $pid, $mpiId, $names === [] ? 'no differences' : count($names) . ' difference(s): ' . implode(', ', $names));
        if ($names === []) {
            return ['state' => 'open'] + $vars;
        }
        return ['state' => 'panel', 'rows' => self::rows($result['differences'])] + $vars;
    }

    /**
     * "Actualizar datos": write the checked fields, then open the chart.
     *
     * @param Page         $page    Current page.
     * @param int          $pid     Posted chart id.
     * @param string       $mpiId   Posted MPI Patient.id.
     * @param list<string> $checked Posted field keys.
     * @return array Variables for demographics/open.html.twig.
     */
    public static function update(Page $page, int $pid, string $mpiId, array $checked): array
    {
        $vars = self::baseVars($page, $pid, $mpiId);
        if ($vars['state'] === 'error') {
            return $vars;
        }
        try {
            $fields = DemographicsFactory::service($page->services())->update($pid, $mpiId, $checked);
        } catch (DemographicsException $e) {
            return self::refused($page, $e, self::ACTION_UPDATE, $vars);
        } catch (DorClientException | MpiException | \InvalidArgumentException | \UnexpectedValueException | \RuntimeException $e) {
            $vars['notice'] = self::mpiFailure($page, $e, self::ACTION_UPDATE, $pid, $mpiId);
            $vars['notice']['lead'] = xl('The chart was not updated.');
            return ['state' => 'error', 'can_open' => true] + $vars;
        }
        AuditService::record(self::ACTION_UPDATE, AuditService::OUTCOME_OK, $page->userId(), $pid, $mpiId, $fields === [] ? 'no field checked, nothing changed' : 'fields updated: ' . implode(', ', $fields));
        $labels = array_map(static fn(string $k): string => xl(DemographicsCompareService::FIELDS[$k]), $fields);
        return ['state' => 'updated', 'updated_labels' => $labels] + $vars;
    }

    /** Validates the posted ids; state "error" when they are not usable. */
    private static function baseVars(Page $page, int $pid, string $mpiId): array
    {
        $vars = [
            'state' => 'start', 'pid' => $pid, 'mpi_id' => $mpiId, 'rows' => [], 'notice' => null, 'error' => null,
            'updated_labels' => [], 'can_open' => false,
            'chart_url' => MpiPage::chartUrl($pid),
            'open_url' => $page->url('demographics/open.php'),
            'search_url' => $page->url('mpi/search.php'),
        ];
        if ($pid <= 0 || preg_match(MpiPatientParser::ID_PATTERN, $mpiId) !== 1) {
            $vars['state'] = 'error';
            $vars['error'] = ['title' => xl('Invalid request'), 'detail' => xl('The MPI id is not valid.'), 'issues' => [], 'http_status' => 0];
        }
        return $vars;
    }

    private static function refused(Page $page, DemographicsException $e, string $action, array $vars): array
    {
        AuditService::record($action, AuditService::OUTCOME_ERROR, $page->userId(), $vars['pid'] > 0 ? $vars['pid'] : null, $vars['mpi_id'], 'refused: ' . $e->getMessage());
        $detail = trim(xl($e->getMessage()) . ' ' . implode('; ', $e->details));
        $title = $action === self::ACTION_UPDATE ? xl('The chart was not updated.') : xl('The chart cannot be opened from here.');
        $vars['error'] = ['title' => $title, 'detail' => $detail, 'issues' => [], 'http_status' => 0];
        return ['state' => 'error'] + $vars;
    }

    /** Audits an MPI or write failure and returns the Spanish text for the notice. */
    private static function mpiFailure(Page $page, \Throwable $e, string $action, int $pid, string $mpiId): array
    {
        if (!($e instanceof DorClientException && $e->kind === DorClientException::KIND_CONFIG)) {
            error_log('[PAIO DOR] ' . $action . ': ' . $e->getMessage());
        }
        $status = ($e instanceof MpiException || $e instanceof DorClientException) ? $e->httpStatus : 0;
        $kind = $e instanceof DorClientException ? $e->kind : (new \ReflectionClass($e))->getShortName();
        AuditService::record($action, AuditService::OUTCOME_ERROR, $page->userId(), $pid, $mpiId, $kind . ' HTTP ' . $status . ' ' . mb_substr($e->getMessage(), 0, 150));
        return MpiMessages::describe($e, $page->services()->settings()->catalogue(), date('Y-m-d H:i:s'));
    }

    /** @return list<array{key: string, label: string, mpi: string, paio: string, updatable: bool}> */
    private static function rows(array $differences): array
    {
        $rows = [];
        foreach ($differences as $field) {
            $rows[] = [
                'key' => $field['key'],
                'label' => xl($field['label']),
                'mpi' => self::display($field['key'], $field['mpi']),
                'paio' => self::display($field['key'], $field['paio']),
                'updatable' => $field['updatable'],
            ];
        }
        return $rows;
    }

    private static function display(string $key, string $value): string
    {
        if ($key === 'gender' && isset(self::GENDER_LABELS[$value])) {
            return xl(self::GENDER_LABELS[$value]);
        }
        if ($key === 'birth_date' && function_exists('oeFormatShortDate') && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return (string)oeFormatShortDate($value);
        }
        return $value;
    }
}
