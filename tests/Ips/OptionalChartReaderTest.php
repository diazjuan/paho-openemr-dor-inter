<?php

/**
 * OptionalChartReader (issue 12) with database stubs: a section that is off
 * runs no query and adds no chart key; a section that is on runs one bounded
 * query with the pid bound and the LIMIT from its setting.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Ips/OptionalChartReaderTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional {

    $GLOBALS['__queries'] = [];
    $GLOBALS['__results'] = [];

    /** Stub: records the statement and returns a cursor over the queued rows. */
    function sqlStatement($sql, $params = [])
    {
        $GLOBALS['__queries'][] = ['sql' => $sql, 'params' => $params];
        return new \ArrayIterator(array_shift($GLOBALS['__results']) ?? []);
    }

    /** Stub: next row of the cursor, false at the end. */
    function sqlFetchArray($cursor)
    {
        if (!$cursor->valid()) {
            return false;
        }
        $row = $cursor->current();
        $cursor->next();
        return $row;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalChartReader;
    use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSections;

    require_once __DIR__ . '/../bootstrap.php';

    $tz = new \DateTimeZone(OptionalFixtures::ZONE);
    $rows = json_decode(fixture('ips-optional-rows.json'), true, 32, JSON_THROW_ON_ERROR);
    $reader = new OptionalChartReader();

    $chart = $reader->read(101, new OptionalSections(), $tz);
    check($chart === [] && $GLOBALS['__queries'] === [], 'all off: no query, no chart key');

    $GLOBALS['__results'] = [$rows['results'], $rows['vitals']];
    $chart = $reader->read(101, new OptionalSections(false, true, true, OptionalSections::DEFAULT_PROFILE_BASE, 2, 5), $tz);
    check(array_keys($chart) === ['results', 'vital_signs'], 'results and vital signs on: only their keys');
    check(count($GLOBALS['__queries']) === 2, 'one query per section that is on');
    check(str_contains($GLOBALS['__queries'][0]['sql'], 'FROM procedure_result') && str_ends_with($GLOBALS['__queries'][0]['sql'], 'LIMIT 5'), 'results query bounded by setting ips_results_max');
    check(str_contains($GLOBALS['__queries'][1]['sql'], 'FROM form_vitals') && str_ends_with($GLOBALS['__queries'][1]['sql'], 'LIMIT 2'), 'vitals query bounded by setting ips_vital_signs_entries');
    check($GLOBALS['__queries'][0]['params'] === [101] && $GLOBALS['__queries'][1]['params'] === [101], 'pid is a bound parameter');
    check(count($chart['results']) === 2 && count($chart['vital_signs']) === 1, 'rows mapped by the assembler');

    $GLOBALS['__queries'] = [];
    $GLOBALS['__results'] = [$rows['immunizations']];
    $chart = $reader->read(101, new OptionalSections(true), $tz);
    check(array_keys($chart) === ['immunizations'] && count($chart['immunizations']) === 1, 'immunizations on: refused vaccine dropped');
    check(str_contains($GLOBALS['__queries'][0]['sql'], 'added_erroneously'), 'immunizations entered in error are excluded in SQL');

    checkThrows(static fn() => $reader->read(0, new OptionalSections(true), $tz), \InvalidArgumentException::class, 'pid must be positive');
}
