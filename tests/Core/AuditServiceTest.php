<?php

/**
 * AuditService: input checks, scrubbing of tokens and secrets, failure does
 * not throw. The DB functions are stubbed in the service namespace.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/AuditServiceTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit {

    $GLOBALS['__audit'] = ['inserts' => [], 'fail' => false];

    function sqlInsert($sql, $params = [])
    {
        if ($GLOBALS['__audit']['fail']) {
            throw new \RuntimeException('db down');
        }
        $GLOBALS['__audit']['inserts'][] = [$sql, $params];
        return count($GLOBALS['__audit']['inserts']);
    }

    function sqlStatement($sql, $params = [])
    {
        $GLOBALS['__audit']['statements'][] = [$sql, $params];
        return true;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;

    require_once __DIR__ . '/../bootstrap.php';

    $id = AuditService::record('connection_test', AuditService::OUTCOME_OK, 1, null, null, 'OK 120 ms');
    check($id === 1, 'row inserted');
    [$sql, $params] = $GLOBALS['__audit']['inserts'][0];
    check(str_contains($sql, 'paio_dor_audit') && $params === [1, 'connection_test', null, null, 'ok', 'OK 120 ms'], 'bound parameters in column order');

    AuditService::record('x', AuditService::OUTCOME_ERROR, 1, 7, 'doc-1', 'Authorization: Bearer abc.def-123 failed client_secret=hunter2 eyJhbGciOiJIUzI1.eyJzdWIiOiIx.sig');
    $message = $GLOBALS['__audit']['inserts'][1][1][5];
    check(!str_contains($message, 'abc.def-123') && !str_contains($message, 'hunter2') && !str_contains($message, 'eyJhbGciOiJIUzI1'), 'tokens and secrets masked');
    check($GLOBALS['__audit']['inserts'][1][1][2] === 7, 'pid stored');

    AuditService::record('x', AuditService::OUTCOME_OK, null, null, null, str_repeat('a', 400));
    check(mb_strlen($GLOBALS['__audit']['inserts'][2][1][5]) === AuditService::MAX_MESSAGE, 'message truncated to column size');

    checkThrows(fn() => AuditService::record('', 'ok', 1), \InvalidArgumentException::class, 'empty action rejected');
    checkThrows(fn() => AuditService::record('x', 'maybe', 1), \InvalidArgumentException::class, 'unknown outcome rejected');

    $GLOBALS['__audit']['fail'] = true;
    check(AuditService::record('x', 'ok', 1) === 0, 'DB failure returns 0, does not throw');

    check(AuditService::purgeExpired(0) === true && empty($GLOBALS['__audit']['statements']), 'retention 0 keeps every row');
    AuditService::purgeExpired(365);
    check($GLOBALS['__audit']['statements'][0][1] === [365], 'purge bound to retention days');
}
