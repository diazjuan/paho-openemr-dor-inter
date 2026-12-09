<?php

/**
 * Template variables for the full "Buscar paciente (MPI)" form (issue 04):
 * cédula, names, birth date and "Más filtros", the minimum fields rule,
 * "Posibles coincidencias ($match)" and the network documents column.
 *
 * The rule is checked before any request: with fewer fields than the setting
 * mpi_min_fields and no cédula the page shows a message and sends nothing.
 * Result rows come from MpiPage::rows(), so Importar and Abrir behave the same
 * for a search and for $match.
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

final class MpiSearchPage
{
    public const MODE_SEARCH = 'search';
    public const MODE_MATCH = 'match';

    /** Rows that get a document count; each count is one more platform request. */
    public const DOCUMENT_COUNT_LIMIT = 20;

    /** Fields under "Más filtros"; the panel opens when one of them is filled. */
    private const MORE_FILTERS = ['gender', 'province', 'phone', 'email'];

    /** Criteria label (xl() source) per form field, for the results header. */
    private const CRITERIA_LABELS = [
        'cedula' => 'Cédula', 'given' => 'Given names', 'family' => 'Surname starts with', 'birth_date' => 'Birth date',
        'gender' => 'Sex', 'province' => 'Province', 'phone' => 'Phone', 'email' => 'Email address',
    ];

    /** Gender code => xl() source. */
    private const GENDER_LABELS = ['female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'unknown' => 'Unknown'];

    /** match-grade code => xl() source; other codes are not shown. */
    private const GRADE_LABELS = [
        'certain' => 'Match grade: certain', 'probable' => 'Match grade: probable',
        'possible' => 'Match grade: possible', 'certainly-not' => 'Match grade: certainly not',
    ];

    /**
     * @param Page       $page Current page.
     * @param array|null $post POST data; null renders the empty form.
     * @return array Variables for mpi/search.html.twig.
     */
    public static function run(Page $page, ?array $post): array
    {
        $settings = $page->services()->settings();
        $vars = self::formVars($page, $post ?? []);
        if ($post === null) {
            return $vars;
        }
        $mode = ($post['action'] ?? '') === self::MODE_MATCH && $vars['show_match'] ? self::MODE_MATCH : self::MODE_SEARCH;
        $criteria = MpiSearchCriteria::fromInput($post, date('Y-m-d'));
        $vars['mode'] = $mode;
        if ($criteria->errors !== []) {
            $vars['field_errors'] = array_map('xl', $criteria->errors);
            return $vars;
        }
        if (!$criteria->meetsMinimum((int)$settings->get('mpi_min_fields'))) {
            $vars['rule_error'] = sprintf(xl('Without a cédula, fill at least %s fields. Nothing was sent to the MPI.'), $vars['min_fields']);
            return $vars;
        }
        $factory = new MpiFactory($page->services());
        try {
            $found = $mode === self::MODE_MATCH ? self::match($factory, $criteria) : self::search($factory, $criteria);
        } catch (DorClientException | MpiException $e) {
            $vars['error'] = MpiPage::failureMessage($page, $e, 'mpi_' . $mode);
            return $vars;
        }
        AuditService::record('mpi_' . $mode, AuditService::OUTCOME_OK, $page->userId(), null, null, self::auditText($criteria, count($found['patients'])));
        $rows = MpiPage::rows($page, $found['patients'], $factory->matcher());
        $rows = self::addScores($rows, $found['candidates']);
        if ($vars['show_documents']) {
            $rows = self::addDocumentCounts($page, $factory, $rows, $found['patients']);
        }
        return ['searched' => true, 'rows' => $rows, 'criteria_text' => self::criteriaText($criteria, $mode)] + $vars;
    }

    /** @return array{patients: list<MpiPatient>, candidates: list<MpiMatchCandidate>} */
    private static function search(MpiFactory $factory, MpiSearchCriteria $criteria): array
    {
        return ['patients' => $factory->search()->searchByCriteria($criteria), 'candidates' => []];
    }

    /** @return array{patients: list<MpiPatient>, candidates: list<MpiMatchCandidate>} */
    private static function match(MpiFactory $factory, MpiSearchCriteria $criteria): array
    {
        $candidates = $factory->matchService()->match($criteria);
        return ['patients' => array_map(static fn(MpiMatchCandidate $c): MpiPatient => $c->patient, $candidates), 'candidates' => $candidates];
    }

    /** Variables of the form itself, filled or empty. */
    private static function formVars(Page $page, array $post): array
    {
        $settings = $page->services()->settings();
        $form = MpiSearchCriteria::fromInput($post, date('Y-m-d'))->typed;
        $moreOpen = false;
        foreach (self::MORE_FILTERS as $field) {
            $moreOpen = $moreOpen || $form[$field] !== '';
        }
        return MpiPage::baseVars($page) + [
            'form' => $form,
            'more_open' => $moreOpen,
            'min_fields' => (int)$settings->get('mpi_min_fields'),
            'show_match' => (bool)$settings->get('mpi_match_button'),
            'show_documents' => (bool)$settings->get('mpi_documents_column'),
            'provinces' => Provinces::NAMES,
            'genders' => array_map('xl', self::GENDER_LABELS),
            'mode' => self::MODE_SEARCH, 'searched' => false, 'rows' => [], 'error' => null,
            'field_errors' => [], 'rule_error' => null, 'criteria_text' => '',
        ];
    }

    /**
     * @param list<array>             $rows       Rows from MpiPage::rows(), same order as the candidates.
     * @param list<MpiMatchCandidate> $candidates Empty for a plain search.
     * @return list<array> Rows with score (text, '' when absent) and grade (translated, '' when absent).
     */
    private static function addScores(array $rows, array $candidates): array
    {
        foreach ($rows as $i => $row) {
            $candidate = $candidates[$i] ?? null;
            $rows[$i]['score'] = $candidate?->score === null ? '' : round($candidate->score * 100) . ' %';
            $grade = $candidate === null ? '' : $candidate->grade;
            $rows[$i]['grade'] = isset(self::GRADE_LABELS[$grade]) ? xl(self::GRADE_LABELS[$grade]) : '';
        }
        return $rows;
    }

    /**
     * Adds documents: int count, null when not counted, and documents_note
     * (translated reason when there is no number). A failed count does not
     * stop the page; one audit row records how many failed.
     *
     * @param list<array>      $rows     Display rows.
     * @param list<MpiPatient> $patients Same order as $rows.
     * @return list<array>
     */
    private static function addDocumentCounts(Page $page, MpiFactory $factory, array $rows, array $patients): array
    {
        try {
            $counter = $factory->documentCounter();
        } catch (\InvalidArgumentException $e) {
            error_log('[PAIO DOR] mpi_documents_count: ' . $e->getMessage());
            $counter = null;
        }
        $failed = 0;
        foreach ($rows as $i => $row) {
            [$rows[$i]['documents'], $rows[$i]['documents_note'], $error] = self::countOne($counter, $patients[$i], $i);
            $failed += $error ? 1 : 0;
        }
        if ($failed > 0) {
            AuditService::record('mpi_documents_count', AuditService::OUTCOME_ERROR, $page->userId(), null, null, $failed . ' document count(s) failed');
        }
        return $rows;
    }

    /** @return array{0: ?int, 1: string, 2: bool} count, note, failed. */
    private static function countOne(?DocumentCounter $counter, MpiPatient $patient, int $index): array
    {
        if ($counter === null) {
            return [null, xl('The document count failed. Check the document search settings.'), true];
        }
        if ($index >= self::DOCUMENT_COUNT_LIMIT) {
            return [null, sprintf(xl('Only the first %s results are counted.'), self::DOCUMENT_COUNT_LIMIT), false];
        }
        if (!$patient->hasNationalIdentifier()) {
            return [null, xl('No cédula of the configured system; documents are indexed by it.'), false];
        }
        try {
            return [$counter->count($patient), '', false];
        } catch (DorClientException | MpiException $e) {
            error_log('[PAIO DOR] mpi_documents_count: ' . $e->getMessage());
            return [null, xl('The document count failed. Check the document search settings.'), true];
        }
    }

    /**
     * Criteria used, for the results header, for example: Apellido empieza por
     * "bundl" y Nacimiento 25/01/2001. The date is shown as typed in the form
     * (dd/mm/yyyy). $match compares the whole surname, so "starts with" is
     * only said for a search.
     */
    private static function criteriaText(MpiSearchCriteria $criteria, string $mode): string
    {
        $labels = self::CRITERIA_LABELS;
        if ($mode === self::MODE_MATCH) {
            $labels['family'] = 'Surname';
        }
        $parts = [];
        foreach ($criteria->used() as $item) {
            $value = match ($item['field']) {
                'birth_date' => implode('/', array_reverse(explode('-', $item['value']))),
                'gender' => xl(self::GENDER_LABELS[$item['value']] ?? $item['value']),
                'cedula', 'phone' => $item['value'],
                default => '"' . $item['value'] . '"',
            };
            $parts[] = xl($labels[$item['field']]) . ' ' . $value;
        }
        return implode(' ' . xl('and') . ' ', $parts);
    }

    /** Audit text without patient data: which fields, how many results. */
    private static function auditText(MpiSearchCriteria $criteria, int $count): string
    {
        $fields = $criteria->hasCedula() ? ['cedula'] : array_keys($criteria->values);
        return 'fields ' . implode(',', $fields) . ', ' . $count . ' result(s)';
    }
}
