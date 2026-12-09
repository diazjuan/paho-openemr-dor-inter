<?php

/**
 * Issue 20: cédula columns (ss plus pubpid copy), Importar and Abrir with the
 * copy on and off, "Actualizar datos" writing the copy, the ss layout title
 * ownership rule and the pubpid backfill of linked charts.
 * Database functions are stubbed per namespace over in-memory rows.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/NationalId/NationalIdTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi {

    $GLOBALS['__mpi'] = ['patients' => [], 'links' => []];

    function sqlQuery($sql, $params = [])
    {
        $db = &$GLOBALS['__mpi'];
        if (str_contains($sql, 'GET_LOCK')) {
            return ['got' => 1];
        }
        if (str_contains($sql, 'RELEASE_LOCK')) {
            return ['released' => 1];
        }
        if (str_contains($sql, 'FROM patient_data')) {
            preg_match('/`(\w+)` = \?/', $sql, $m);
            $pids = array_keys(array_filter($db['patients'], static fn(array $p): bool => ($p[$m[1]] ?? null) === $params[0]));
            return ['pid' => $pids === [] ? null : min($pids)];
        }
        foreach ($db['links'] as $link) {
            if (str_contains($sql, 'identifier_system = ?') && $link['identifier_system'] === $params[0] && $link['identifier_value'] === $params[1]) {
                return $link;
            }
        }
        return false;
    }

    function sqlInsert($sql, $params = [])
    {
        $GLOBALS['__mpi']['links'][] = array_combine(PatientLinkRepository::FIELDS, $params);
        return count($GLOBALS['__mpi']['links']);
    }

    function sqlBeginTrans(): void
    {
    }

    function sqlCommitTrans($ok = true): void
    {
    }

    function sqlRollbackTrans(): void
    {
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\NationalId {

    $GLOBALS['__nid'] = ['title' => 'S.S.', 'finder' => 'SSN', 'applied' => null, 'applied_finder' => null, 'statements' => [], 'count' => 0];

    function sqlQuery($sql, $params = [])
    {
        $db = &$GLOBALS['__nid'];
        if (str_contains($sql, 'FROM layout_options')) {
            return $db['title'] === null ? false : ['title' => $db['title']];
        }
        if (str_contains($sql, 'FROM list_options')) {
            return $db['finder'] === null ? false : ['title' => $db['finder']];
        }
        if (str_contains($sql, 'FROM globals')) {
            $key = str_ends_with($params[0], '_finder') ? 'applied_finder' : 'applied';
            return $db[$key] === null ? false : ['gl_value' => $db[$key]];
        }
        if (str_contains($sql, 'COUNT(*)')) {
            $db['statements'][] = $sql;
            return ['n' => $db['count']];
        }
        return false;
    }

    function sqlStatement($sql, $params = [])
    {
        $db = &$GLOBALS['__nid'];
        $db['statements'][] = $sql;
        if (str_starts_with($sql, 'UPDATE layout_options') && $db['title'] === $params[1]) {
            $db['title'] = $params[0];
        }
        if (str_starts_with($sql, 'UPDATE list_options') && $db['finder'] === $params[1]) {
            $db['finder'] = $params[0];
        }
        if (str_starts_with($sql, 'REPLACE INTO globals')) {
            $db[str_ends_with($params[0], '_finder') ? 'applied_finder' : 'applied'] = $params[1];
        }
        return true;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit {

    function sqlInsert($sql, $params = [])
    {
        $GLOBALS['__audit'][] = $params;
        return count($GLOBALS['__audit']);
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsOpenService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsRepository;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatient;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatientParser;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientImportService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientMatcher;
    use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\CedulaColumns;
    use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\NationalIdLabel;
    use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\NationalIdSync;

    require_once __DIR__ . '/../bootstrap.php';

    /** Chart row with ss and pubpid; records every patient write. */
    final class CedulaDemographicsRepository extends DemographicsRepository
    {
        public array $cedula = ['ss' => '40269418327', 'pubpid' => '7'];
        public string $lname = 'bundlessx';

        public function patientRow(int $pid): ?array
        {
            return ['pid' => $pid, 'fname' => 'prueba final', 'mname' => 'bundle', 'lname' => $this->lname, 'sex' => 'Female', 'DOB' => '2001-01-25',
                'city' => 'Santo Domingo', 'state' => 'Distrito Nacional', 'country_code' => 'DO', 'phone_home' => '', 'phone_cell' => '8495550138',
                'email' => 'daniel.prueba916@example.com'];
        }

        public function link(int $pid): ?array
        {
            return null;
        }

        public function cedulaRow(int $pid, array $columns): array
        {
            return array_intersect_key($this->cedula, array_flip($columns));
        }

        public function touchCompared(int $pid): void
        {
        }

        public function updateSecondSurname(int $pid, string $value): void
        {
        }
    }

    $system = 'https://digital.msp.gob.do/fhir/sid/cedula';
    $parser = new MpiPatientParser($system, 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO');
    $p1674 = $parser->parseSearchset(json_decode(fixture('mpi-searchset-cedula-40269418327.json'), true))[0];

    // Columns.
    check((new CedulaColumns('ss', true))->columns() === ['ss', 'pubpid'], 'ss with copy: ss then pubpid');
    check((new CedulaColumns('ss', false))->columns() === ['ss'], 'ss without copy: ss only');
    check((new CedulaColumns('pubpid', true))->columns() === ['pubpid'], 'pubpid field: no second copy');
    check((new CedulaColumns('module', true))->columns() === [], 'module-only: patient_data untouched even with copy on');
    check((new CedulaColumns('ss', true))->pending(['ss' => '1', 'pubpid' => '7'], '1') === ['pubpid' => '1'], 'pending lists only the column that differs');
    check((new CedulaColumns('ss', true))->values('') === [], 'empty cédula writes nothing');
    checkThrows(fn() => new CedulaColumns('lname', true), \InvalidArgumentException::class, 'unknown field rejected');

    // Importar writes ss and pubpid; with the copy off pubpid is left to OpenEMR.
    $on = PatientImportService::patientData($p1674, 'ss', true);
    check($on['ss'] === '40269418327' && $on['pubpid'] === '40269418327', 'copy on: cédula in ss and pubpid');
    $off = PatientImportService::patientData($p1674, 'ss', false);
    check($off['ss'] === '40269418327' && !isset($off['pubpid']), 'copy off: pubpid keeps the OpenEMR default (not sent)');

    $insert = static function (array $data): int {
        $pid = 200 + count($GLOBALS['__mpi']['patients']);
        $GLOBALS['__mpi']['patients'][$pid] = $data;
        return $pid;
    };
    $links = new PatientLinkRepository();
    $matcher = new PatientMatcher($links, 'ss', true);
    $importer = new PatientImportService($links, $matcher, \Closure::fromCallable($insert), 'ss', 'CED', true);
    $created = $importer->import($p1674, 1);
    check($created['created'] === true && $GLOBALS['__mpi']['patients'][$created['pid']]['pubpid'] === '40269418327', 'import stores the pubpid copy');
    check($matcher->decide($p1674) === ['action' => 'open', 'pid' => $created['pid'], 'via' => 'identifier'], 'Abrir finds the same chart');
    check($importer->import($p1674, 1)['created'] === false && count($GLOBALS['__mpi']['patients']) === 1, 'no duplicate on a second import');

    // Chart made by hand with the cédula only in pubpid: found when the copy is on.
    $GLOBALS['__mpi'] = ['patients' => [60 => ['ss' => '', 'pubpid' => '40269418327']], 'links' => []];
    check((new PatientMatcher($links, 'ss', true))->decide($p1674) === ['action' => 'open', 'pid' => 60, 'via' => 'field'], 'copy on: chart found by pubpid');
    check((new PatientMatcher($links, 'ss', false))->decide($p1674)['action'] === 'import', 'copy off: pubpid not searched');

    // Actualizar datos writes the missing pubpid copy together with the checked fields.
    $writes = [];
    $writer = static function (int $pid, array $columns) use (&$writes): void {
        $writes[] = $columns;
    };
    $read = static fn(string $id): MpiPatient => $p1674;
    $repo = new CedulaDemographicsRepository();
    $service = new DemographicsOpenService($read, static fn(MpiPatient $p): int => 7, $repo, \Closure::fromCallable($writer), new CedulaColumns('ss', true));
    $service->update(7, '1674', []);
    check($writes === [], 'nothing checked: nothing written, not even the cédula');
    $service->update(7, '1674', ['family']);
    check($writes === [['lname' => 'bundless', 'pubpid' => '40269418327']], 'Actualizar datos writes the checked field and the pubpid copy');
    $writes = [];
    $repo->cedula['pubpid'] = '40269418327';
    $service->update(7, '1674', ['family']);
    check($writes === [['lname' => 'bundless']], 'no cédula column written when ss and pubpid already hold it');
    $writes = [];
    $plain = new DemographicsOpenService($read, static fn(MpiPatient $p): int => 7, new CedulaDemographicsRepository(), \Closure::fromCallable($writer));
    $plain->update(7, '1674', ['family']);
    check($writes === [['lname' => 'bundless']], 'without CedulaColumns the update writes no cédula');

    // Layout title ownership.
    $nid = &$GLOBALS['__nid'];
    check(NationalIdLabel::apply('National ID') === NationalIdLabel::RESULT_APPLIED && $nid['title'] === 'National ID', 'S.S. replaced by National ID');
    check($nid['applied'] === 'National ID', 'module value recorded');
    check(NationalIdLabel::apply('National ID') === NationalIdLabel::RESULT_CURRENT, 'second run changes nothing');
    check(NationalIdLabel::apply('Cédula') === NationalIdLabel::RESULT_APPLIED && $nid['title'] === 'Cédula', 'previous module value may be replaced');
    $nid['title'] = 'Documento';
    check(NationalIdLabel::apply('National ID') === NationalIdLabel::RESULT_KEPT && $nid['title'] === 'Documento', 'custom hospital title kept');
    check(NationalIdLabel::apply('  ') === NationalIdLabel::RESULT_EMPTY && $nid['title'] === 'Documento', 'empty label changes nothing');
    $nid['title'] = null;
    check(NationalIdLabel::apply('National ID') === NationalIdLabel::RESULT_NO_FIELD, 'missing layout row reported');
    checkThrows(fn() => NationalIdLabel::apply(str_repeat('x', 65)), \InvalidArgumentException::class, 'label over 64 characters rejected');

    // Backfill: only linked charts whose pubpid is still the default.
    $nid['statements'] = [];
    $nid['count'] = 2;
    check(NationalIdSync::backfillPubpid('ss') === 2, 'backfill reports the charts updated');
    $update = end($nid['statements']);
    check(str_contains($update, 'JOIN paio_dor_patient_link') && str_contains($update, 'CAST(pd.pid AS CHAR)') && str_contains($update, 'BINARY pd.`ss` = BINARY l.identifier_value'), 'backfill limited to linked charts with default pubpid');
    $nid['statements'] = [];
    $nid['count'] = 0;
    check(NationalIdSync::backfillPubpid('ss') === 0 && count($nid['statements']) === 1, 'nothing to copy: no UPDATE');
    checkThrows(fn() => NationalIdSync::backfillPubpid('pubpid'), \InvalidArgumentException::class, 'pubpid cannot copy onto itself');

    // Settings: defaults and labels, applied through the settings service.
    $arrays = (new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS);
    $settings = new SettingsService(SettingsCatalogue::fromFeatureArrays($arrays), new ArraySettingsStore(), new ReversingCipher());
    check($settings->get('national_id_label') === 'National ID' && $settings->get('patient_cedula_copy_pubpid') === true, 'defaults: National ID, copy on');
    check($settings->catalogue()->definition('patient_cedula_field')['options']['ss'] === 'National ID (ss)', 'ss option renamed');
    $translations = require dirname(__DIR__, 2) . '/features/20-national-id/translations.es.php';
    check($translations['National ID'] === 'Identificación nacional' && $translations['National ID (ss)'] === 'Identificación nacional (ss)', 'Spanish labels');
    check($translations['Also copy the cédula into External ID'] === 'Copiar la cédula también en ID externo', 'Spanish label of the copy setting');
    $nid['title'] = 'S.S.';
    $nid['applied'] = null;
    $GLOBALS['__audit'] = [];
    $result = NationalIdSync::apply($settings, 5);
    check($result['label'] === 'applied' && $nid['title'] === 'National ID' && count($GLOBALS['__audit']) === 1, 'sync applies the default and writes one audit row');
    check($result['finder'] === 'applied' && $nid['finder'] === 'National ID', 'Patient Finder column SSN renamed too');
    $nid['finder'] = 'Cédula';
    check(NationalIdLabel::applyTo(NationalIdLabel::TARGET_FINDER, 'National ID') === NationalIdLabel::RESULT_KEPT, 'custom finder column title kept');
    checkThrows(fn() => NationalIdLabel::applyTo('header', 'x'), \InvalidArgumentException::class, 'unknown target rejected');
}
