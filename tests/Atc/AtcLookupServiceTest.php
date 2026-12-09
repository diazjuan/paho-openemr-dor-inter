<?php

/**
 * AtcLookupService (coded, mapped, unmapped), AtcMapRepository (unique
 * normalized names, update, delete) and AtcCodeCatalogue (display, code type
 * sync). The DB functions are stubbed in the Atc namespace over an in-memory
 * table, so the services run their real SQL paths without a database.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Atc/AtcLookupServiceTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc {

    $GLOBALS['__atc'] = [
        'map' => [],
        'next' => 1,
        'codes' => ['R03AC02' => 'salbutamol', 'A07CA' => 'Oral rehydration salt formulations'],
        'ct_active' => 1,
        'updates' => [],
    ];

    function sqlQuery($sql, $binds = [])
    {
        $db = &$GLOBALS['__atc'];
        if (str_contains($sql, 'FROM codes c')) {
            return isset($db['codes'][$binds[1]]) ? ['code_text' => $db['codes'][$binds[1]]] : false;
        }
        if (str_contains($sql, 'SELECT ct_active FROM code_types')) {
            return $db['ct_active'] === null ? false : ['ct_active' => $db['ct_active']];
        }
        if (str_contains($sql, 'WHERE name_key = ?')) {
            foreach ($db['map'] as $row) {
                if ($row['name_key'] === $binds[0]) {
                    return $row;
                }
            }
            return false;
        }
        if (str_contains($sql, 'WHERE id = ?')) {
            return $db['map'][$binds[0]] ?? false;
        }
        throw new \LogicException('Unexpected query ' . $sql);
    }

    function sqlInsert($sql, $binds = [])
    {
        $db = &$GLOBALS['__atc'];
        $id = $db['next']++;
        [$key, $name, $code, $display, $source, $by] = $binds;
        $db['map'][$id] = ['id' => $id, 'name_key' => $key, 'drug_name' => $name, 'atc_code' => $code, 'atc_display' => $display, 'source' => $source, 'created_by' => $by];
        return $id;
    }

    function sqlStatement($sql, $binds = [])
    {
        $db = &$GLOBALS['__atc'];
        if (str_starts_with($sql, 'UPDATE code_types')) {
            $db['ct_active'] = $binds[0];
            $db['updates'][] = $binds;
            return true;
        }
        if (str_starts_with($sql, 'UPDATE paio_dor_atc_map')) {
            [$key, $name, $code, $display, $source, $by, $id] = $binds;
            $db['map'][$id] = array_merge($db['map'][$id], ['name_key' => $key, 'drug_name' => $name, 'atc_code' => $code, 'atc_display' => $display, 'source' => $source, 'updated_by' => $by]);
            return true;
        }
        if (str_starts_with($sql, 'DELETE FROM paio_dor_atc_map')) {
            unset($db['map'][$binds[0]]);
            return true;
        }
        throw new \LogicException('Unexpected statement ' . $sql);
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCodeCatalogue;
    use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupResult;
    use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcMapRepository;

    require_once __DIR__ . '/../bootstrap.php';

    $repo = new AtcMapRepository();
    $catalogue = new AtcCodeCatalogue();
    $service = new AtcLookupService($repo, $catalogue);

    // Repository.
    $saved = $repo->save(null, 'Losartán', 'C09CA01', 'losartan', 7);
    check($saved === ['id' => 1, 'created' => true], 'insert returns new id');
    check($GLOBALS['__atc']['map'][1]['name_key'] === 'losartan' && $GLOBALS['__atc']['map'][1]['drug_name'] === 'Losartán', 'name stored as typed and as key');
    checkThrows(fn() => $repo->save(null, '  LOSARTAN ', 'C09CA01', 'losartan', 7), \InvalidArgumentException::class, 'second spelling of a mapped name rejected');
    check($repo->save(1, 'losartan', 'C09CA01', 'losartan', 8) === ['id' => 1, 'created' => false], 'same row may keep its own name');
    check($GLOBALS['__atc']['map'][1]['updated_by'] === 8, 'editor recorded');
    $repo->save(null, 'Metformina', 'A10BA02', 'metformin', 7);
    checkThrows(fn() => $repo->save(2, 'Losartan', 'A10BA02', 'metformin', 7), \InvalidArgumentException::class, 'rename onto another row name rejected');
    checkThrows(fn() => $repo->save(null, '   ', 'A10BA02', 'metformin', 7), \InvalidArgumentException::class, 'blank name rejected');
    checkThrows(fn() => $repo->save(null, 'X', 'A10BA02', '', 7), \InvalidArgumentException::class, 'blank display rejected');
    checkThrows(fn() => $repo->save(99, 'Nuevo', 'A10BA02', 'metformin', 7), \InvalidArgumentException::class, 'update of a missing row rejected');
    checkThrows(fn() => $repo->save(null, 'Nuevo', 'A10BA02', 'metformin', 7, 'other'), \InvalidArgumentException::class, 'unknown source rejected');
    check($repo->delete(2) === true && $repo->find(2) === null, 'delete removes the row');
    check($repo->delete(2) === false && $repo->delete(0) === false, 'delete of a missing row returns false');

    // Lookup: coded first.
    $r = $service->lookup('RXCUI:1;ATC:R03AC02', 'Losartán');
    check($r->status === AtcLookupResult::CODED && $r->code === 'R03AC02' && $r->display === 'salbutamol', 'coded ATC wins over the mapping table');
    check($r->system === 'http://www.whocc.no/atc' && $r->mapId === null, 'coded result carries the system');
    $r = $service->lookup('ATC:L02BA01', '');
    check($r->status === AtcLookupResult::CODED && $r->display === null, 'coded code not loaded in codes: status coded, no display');

    // Mapped by normalized name.
    $r = $service->lookup(null, '  LOSARTAN ');
    check($r->status === AtcLookupResult::MAPPED && $r->code === 'C09CA01' && $r->display === 'losartan' && $r->mapId === 1, 'mapped by normalized name');
    $r = $service->lookup('ATC:bad', 'losartán');
    check($r->status === AtcLookupResult::MAPPED, 'invalid coded value falls back to the table');
    $r = $service->lookup('RXCUI:1049630', 'Losartán');
    check($r->status === AtcLookupResult::MAPPED, 'other code types ignored');

    // Unmapped.
    $r = $service->lookup(null, 'Ibuprofeno');
    check($r->status === AtcLookupResult::UNMAPPED && $r->code === null && !$r->hasCode(), 'unknown name is unmapped');
    check($service->lookup(null, '')->status === AtcLookupResult::UNMAPPED, 'empty name is unmapped');
    check($service->lookup(null, "\xC3\x28")->status === AtcLookupResult::UNMAPPED, 'invalid UTF-8 name is unmapped, not an error');
    $GLOBALS['__atc']['map'][1]['atc_code'] = 'broken';
    check($service->lookup(null, 'losartan')->status === AtcLookupResult::UNMAPPED, 'row holding an invalid code reads as unmapped');

    // Settings of the service.
    check($service->unmappedBehaviour() === AtcLookupService::UNMAPPED_BLOCK, 'default unmapped behaviour blocks');
    check((new AtcLookupService($repo, $catalogue, 'urn:x', 'text'))->lookup(null, 'x')->system === 'urn:x', 'system from the setting');
    checkThrows(fn() => new AtcLookupService($repo, $catalogue, '', 'block'), \InvalidArgumentException::class, 'empty system rejected');
    checkThrows(fn() => new AtcLookupService($repo, $catalogue, 'urn:x', 'warn'), \InvalidArgumentException::class, 'unknown behaviour rejected');
    checkThrows(fn() => new AtcLookupResult('unmapped', 'A07CA', null, 'urn:x'), \InvalidArgumentException::class, 'unmapped result with a code rejected');
    checkThrows(fn() => new AtcLookupResult('mapped', null, null, 'urn:x'), \InvalidArgumentException::class, 'mapped result without a code rejected');

    // Code type on or off.
    check($catalogue->display('a07ca') === 'Oral rehydration salt formulations' && $catalogue->display('bad') === null, 'display from codes');
    check($catalogue->syncCodeType(true) === true && $GLOBALS['__atc']['updates'] === [], 'no write when already matching');
    check($catalogue->syncCodeType(false) === true && $GLOBALS['__atc']['ct_active'] === 0, 'disable writes ct_active 0');
    check($catalogue->syncCodeType(true) === true && $GLOBALS['__atc']['ct_active'] === 1 && count($GLOBALS['__atc']['updates']) === 2, 'enable writes ct_active 1');
    $GLOBALS['__atc']['ct_active'] = null;
    check($catalogue->codeTypeActive() === null && $catalogue->syncCodeType(true) === false, 'missing code type row reported, nothing written');
}
