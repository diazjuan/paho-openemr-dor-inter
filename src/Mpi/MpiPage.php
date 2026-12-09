<?php

/**
 * Template variables for the "Buscar paciente (MPI)" pages: search form and
 * results, import confirmation, import result. Endpoints in public/mpi/ stay
 * thin and call these methods.
 *
 * Every platform failure is shown per spec "Errors" and written to the audit
 * table with the identifier value left out of the message.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

final class MpiPage
{
    /** Gender code => English source; xl() turns it into Femenino, Masculino... */
    private const GENDER_LABELS = ['female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'unknown' => 'Unknown'];

    /**
     * Search page: the full form of issue 04 (MpiSearchPage), cédula search included.
     *
     * @param Page       $page Current page.
     * @param array|null $post POST data; null renders the empty form.
     * @return array Variables for mpi/search.html.twig.
     */
    public static function search(Page $page, ?array $post): array
    {
        return MpiSearchPage::run($page, $post);
    }

    /**
     * Confirmation page: reads Patient/{id} from the MPI and lists the data to create.
     *
     * @param Page   $page  Current page.
     * @param string $mpiId Posted MPI Patient.id.
     * @return array Variables for mpi/import.html.twig.
     */
    public static function confirm(Page $page, string $mpiId): array
    {
        $factory = new MpiFactory($page->services());
        $vars = self::baseVars($page) + ['patient' => null, 'existing_pid' => 0, 'blocker' => null, 'error' => null, 'fields' => []];
        try {
            $patient = $factory->search()->read($mpiId);
        } catch (DorClientException | MpiException | \InvalidArgumentException $e) {
            $vars['error'] = self::failure($page, $e, 'mpi_read', null, $mpiId);
            return $vars;
        }
        $decision = $factory->matcher()->decide($patient);
        $blocker = PatientImportService::blocker($patient);
        $vars['patient'] = ['mpi_id' => $patient->mpiId, 'cedula' => $patient->displayIdentifier];
        $vars['existing_pid'] = $decision['pid'];
        $vars['chart_url'] = self::chartUrl($decision['pid']);
        $vars['blocker'] = $blocker === null ? null : xl($blocker);
        $vars['fields'] = self::confirmFields($patient, $factory->cedulaField(), $factory->copyPubpid());
        return $vars;
    }

    /**
     * Run the import of one MPI patient.
     *
     * @param Page   $page  Current page.
     * @param string $mpiId Posted MPI Patient.id; the data is read again from the MPI, never from the form.
     * @return array Variables for mpi/imported.html.twig.
     */
    public static function import(Page $page, string $mpiId): array
    {
        $factory = new MpiFactory($page->services());
        $vars = self::baseVars($page) + ['error' => null, 'pid' => 0, 'created' => false, 'chart_url' => ''];
        try {
            $patient = $factory->search()->read($mpiId);
            $result = $factory->importer()->import($patient, $page->userId());
        } catch (DorClientException | MpiException | ImportException | \InvalidArgumentException $e) {
            $vars['error'] = self::failure($page, $e, 'mpi_import', null, $mpiId);
            return $vars;
        }
        AuditService::record(
            $result['created'] ? 'mpi_import' : 'mpi_open',
            AuditService::OUTCOME_OK,
            $page->userId(),
            $result['pid'],
            $mpiId,
            $result['created'] ? 'chart created from MPI' : 'chart already existed, nothing created'
        );
        return ['pid' => $result['pid'], 'created' => $result['created'], 'chart_url' => self::chartUrl($result['pid'])] + $vars;
    }

    /**
     * @param int $pid patient_data.pid.
     * @return string Web path of the chart summary that also selects the patient.
     */
    public static function chartUrl(int $pid): string
    {
        if ($pid <= 0) {
            return '';
        }
        return ($GLOBALS['webroot'] ?? '') . '/interface/patient_file/summary/demographics.php?set_pid=' . $pid;
    }

    /**
     * @param list<MpiPatient> $patients Search results.
     * @return list<array> Display rows for the results table.
     */
    public static function rows(Page $page, array $patients, PatientMatcher $matcher): array
    {
        $rows = [];
        foreach ($patients as $patient) {
            $decision = $matcher->decide($patient);
            $blocker = PatientImportService::blocker($patient);
            $rows[] = [
                'mpi_id' => $patient->mpiId,
                'given' => $patient->givenNames(),
                'family' => trim($patient->family . ' ' . $patient->secondSurname),
                'identifier' => $patient->displayIdentifier,
                'gender' => isset(self::GENDER_LABELS[$patient->gender]) ? xl(self::GENDER_LABELS[$patient->gender]) : $patient->gender,
                'birth_date' => self::formatDate($patient->birthDate),
                'province' => $patient->address['state'],
                'in_paio' => $decision['action'] === PatientMatcher::ACTION_OPEN,
                'pid' => $decision['pid'],
                'chart_url' => self::chartUrl($decision['pid']),
                'blocker' => $blocker === null ? null : xl($blocker),
            ];
        }
        return $rows;
    }

    /** @return list<array{label: string, value: string}> Data that the import will write. */
    private static function confirmFields(MpiPatient $patient, string $cedulaField, bool $copyPubpid): array
    {
        $fieldLabel = match ($cedulaField) {
            'ss' => $copyPubpid ? xl('Cédula (National ID and External ID fields)') : xl('Cédula (National ID field)'),
            'pubpid' => xl('Cédula (External ID field)'),
            default => xl('Cédula (module table only)'),
        };
        $address = $patient->address;
        return [
            ['label' => xl('Given names'), 'value' => $patient->givenNames()],
            ['label' => xl('First surname'), 'value' => $patient->family],
            ['label' => xl('Second surname'), 'value' => $patient->secondSurname],
            ['label' => $fieldLabel, 'value' => $patient->identifierValue],
            ['label' => xl('Sex'), 'value' => isset(self::GENDER_LABELS[$patient->gender]) ? xl(self::GENDER_LABELS[$patient->gender]) : $patient->gender],
            ['label' => xl('Birth date'), 'value' => self::formatDate($patient->birthDate)],
            ['label' => xl('Address'), 'value' => implode(', ', array_filter([$address['street'], $address['city'], $address['state'], $address['postal_code'], $address['country']]))],
            ['label' => xl('Phone'), 'value' => $patient->phone],
            ['label' => xl('Email address'), 'value' => $patient->email],
            ['label' => xl('MPI id'), 'value' => $patient->mpiId],
        ];
    }

    /**
     * Audit row, error log and the message for the error panel (spec "Errors").
     *
     * @param Page       $page   Current page.
     * @param \Throwable $e      DorClientException or MpiException.
     * @param string     $action Audit action, for example mpi_search or mpi_match.
     * @return array{title: string, detail: string, issues: list<array>, http_status: int}
     */
    public static function failureMessage(Page $page, \Throwable $e, string $action): array
    {
        return self::failure($page, $e, $action, null, null);
    }

    private static function failure(Page $page, \Throwable $e, string $action, ?int $pid, ?string $targetId): array
    {
        if (!($e instanceof DorClientException && $e->kind === DorClientException::KIND_CONFIG)) {
            error_log('[PAIO DOR] ' . $action . ': ' . $e->getMessage());
        }
        $status = ($e instanceof MpiException || $e instanceof DorClientException) ? $e->httpStatus : 0;
        $kind = $e instanceof DorClientException ? $e->kind : (new \ReflectionClass($e))->getShortName();
        AuditService::record($action, AuditService::OUTCOME_ERROR, $page->userId(), $pid, $targetId, $kind . ' HTTP ' . $status . ' ' . mb_substr($e->getMessage(), 0, 150));
        if ($e instanceof \InvalidArgumentException) {
            return ['title' => xl('Invalid request'), 'detail' => xl('The MPI id is not valid.'), 'issues' => [], 'http_status' => 0];
        }
        return MpiMessages::describe($e, $page->services()->settings()->catalogue(), date('Y-m-d H:i:s'));
    }

    /**
     * @param string $date FHIR date.
     * @return string Date in the OpenEMR display format when complete, else as given.
     */
    public static function formatDate(string $date): string
    {
        if (function_exists('oeFormatShortDate') && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            return (string)oeFormatShortDate($date);
        }
        return $date;
    }

    /** @return array URLs shared by the MPI templates. */
    public static function baseVars(Page $page): array
    {
        return [
            'search_url' => $page->url('mpi/search.php'),
            'import_url' => $page->url('mpi/import.php'),
            // 05-demographics: "Abrir" posts here to compare MPI and PAIO data first (D1).
            'open_url' => $page->url('demographics/open.php'),
        ];
    }
}
