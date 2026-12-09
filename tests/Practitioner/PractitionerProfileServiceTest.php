<?php

/**
 * PractitionerProfileService: profile lookup, identifier system per type
 * from settings (CORE-004), default specialty fallback, users without a
 * profile reported, save validates, stores one row per user and audits.
 * The DB functions are stubbed in the service and audit namespaces over an
 * in-memory users and profiles table.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Practitioner/PractitionerProfileServiceTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Practitioner {

    $GLOBALS['__pr'] = [
        'users' => [
            5 => ['id' => 5, 'username' => 'opsdoc01', 'fname' => 'Carolina', 'lname' => 'Salazar Fuentes', 'authorized' => 1, 'active' => 1],
            6 => ['id' => 6, 'username' => 'opsdoc02', 'fname' => 'Ricardo', 'lname' => 'Benítez', 'authorized' => 1, 'active' => 1],
            7 => ['id' => 7, 'username' => 'opsdoc03', 'fname' => 'Daniela', 'lname' => 'Cárdenas', 'authorized' => 1, 'active' => 1],
            8 => ['id' => 8, 'username' => 'opsdoc04', 'fname' => 'Fernando', 'lname' => 'Cabrera', 'authorized' => 1, 'active' => 1],
            2 => ['id' => 2, 'username' => 'phimail-service', 'fname' => null, 'lname' => 'phiMail Gateway', 'authorized' => 0, 'active' => 0],
        ],
        'profiles' => [
            5 => ['id' => 1, 'id_type' => 'EX', 'id_value' => 'EX-TEST-0001', 'specialty_code' => 'PED', 'second_surname' => 'Fuentes', 'updated_by' => null],
            6 => ['id' => 2, 'id_type' => 'CED', 'id_value' => '40269418327', 'specialty_code' => null, 'second_surname' => null, 'updated_by' => null],
            7 => ['id' => 3, 'id_type' => null, 'id_value' => null, 'specialty_code' => 'MG', 'second_surname' => null, 'updated_by' => null],
        ],
        'cursor' => [],
        'fail' => false,
    ];

    function joined(array $user): array
    {
        $profile = $GLOBALS['__pr']['profiles'][$user['id']] ?? null;
        return $user + [
            'profile_id' => $profile['id'] ?? null, 'id_type' => $profile['id_type'] ?? null, 'id_value' => $profile['id_value'] ?? null,
            'specialty_code' => $profile['specialty_code'] ?? null, 'second_surname' => $profile['second_surname'] ?? null,
            'updated_at' => $profile === null ? null : '2026-12-08 10:00:00',
        ];
    }

    function isAuthor(array $user): bool
    {
        return $user['authorized'] === 1 && $user['active'] === 1 && $user['username'] !== '';
    }

    function sqlQuery($sql, $params = [])
    {
        $user = $GLOBALS['__pr']['users'][$params[0] ?? 0] ?? null;
        if (str_contains($sql, 'LEFT JOIN')) {
            return $user === null ? false : joined($user);
        }
        if (str_starts_with($sql, 'SELECT u.id FROM users u')) {
            return ($user !== null && isAuthor($user)) ? ['id' => $user['id']] : false;
        }
        if (str_starts_with($sql, 'SELECT id FROM paio_dor_practitioner')) {
            $profile = $GLOBALS['__pr']['profiles'][$params[0]] ?? null;
            return $profile === null ? false : ['id' => $profile['id']];
        }
        throw new \LogicException('Unexpected query ' . $sql);
    }

    function sqlStatement($sql, $params = [])
    {
        if ($GLOBALS['__pr']['fail']) {
            throw new \RuntimeException('db down');
        }
        if (str_starts_with($sql, 'UPDATE paio_dor_practitioner')) {
            [$type, $value, $specialty, $surname, $by, $userId] = $params;
            $id = $GLOBALS['__pr']['profiles'][$userId]['id'];
            $GLOBALS['__pr']['profiles'][$userId] = ['id' => $id, 'id_type' => $type, 'id_value' => $value,
                'specialty_code' => $specialty, 'second_surname' => $surname, 'updated_by' => $by];
            return true;
        }
        if (str_contains($sql, 'LEFT JOIN') && str_contains($sql, 'u.authorized = 1')) {
            $rows = array_values(array_map('OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\joined', array_filter($GLOBALS['__pr']['users'], 'OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\isAuthor')));
            usort($rows, fn($a, $b) => strcmp($a['lname'], $b['lname']));
            $GLOBALS['__pr']['cursor'] = $rows;
            return 'cursor';
        }
        throw new \LogicException('Unexpected statement ' . $sql);
    }

    function sqlFetchArray($result)
    {
        return array_shift($GLOBALS['__pr']['cursor']) ?? false;
    }

    function sqlInsert($sql, $params = [])
    {
        [$type, $value, $specialty, $surname, $by, $userId] = $params;
        if (isset($GLOBALS['__pr']['profiles'][$userId])) {
            throw new \RuntimeException('duplicate user_id');
        }
        $id = count($GLOBALS['__pr']['profiles']) + 1;
        $GLOBALS['__pr']['profiles'][$userId] = ['id' => $id, 'id_type' => $type, 'id_value' => $value,
            'specialty_code' => $specialty, 'second_surname' => $surname, 'updated_by' => $by];
        return $id;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit {

    $GLOBALS['__audit'] = [];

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
    use OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\PractitionerCodes;
    use OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\PractitionerProfileService as Service;

    require_once __DIR__ . '/../bootstrap.php';

    function profileService(array $stored = []): Service
    {
        $registry = new FeatureRegistry(dirname(__DIR__, 2) . '/features');
        $catalogue = SettingsCatalogue::fromFeatureArrays($registry->loadArrays(FeatureRegistry::FILE_SETTINGS));
        return new Service(new SettingsService($catalogue, new ArraySettingsStore($stored), new ReversingCipher()));
    }

    $service = profileService();

    // Profile lookup with the guide defaults of the settings.
    $p = $service->profile(5);
    check($p['complete'] === true && $p['problems'] === [], 'complete profile has no problems');
    check($p['given'] === 'Carolina' && $p['family'] === 'Salazar Fuentes', 'names read from users, not split');
    check($p['identifier'] === [
        'type' => 'EX', 'type_display' => 'Exequátur', 'type_system' => PractitionerCodes::ID_TYPE_SYSTEM,
        'system' => 'https://digital.msp.gob.do/fhir/sid/exequatur', 'value' => 'EX-TEST-0001',
    ], 'EX identifier carries system from setting practitioner_system_ex');
    check($p['specialty'] === ['code' => 'PED', 'display' => 'Pediatría', 'system' => PractitionerCodes::SPECIALTY_SYSTEM, 'defaulted' => false], 'stored specialty returned');
    check($p['second_surname'] === 'Fuentes', 'second surname returned');

    // System per identifier type.
    $p = $service->profile(6);
    check($p['identifier']['system'] === 'https://digital.msp.gob.do/fhir/sid/cedula', 'CED uses practitioner_system_ced default (cédula system)');
    $custom = profileService(['practitioner_system_ced' => 'https://example.do/sid/ced', 'practitioner_system_ex' => 'https://example.do/sid/ex']);
    check($custom->profile(6)['identifier']['system'] === 'https://example.do/sid/ced', 'CED system follows a changed setting');
    check($custom->profile(5)['identifier']['system'] === 'https://example.do/sid/ex', 'EX system follows a changed setting');

    // Default specialty fallback.
    check($p['specialty']['code'] === 'MG' && $p['specialty']['defaulted'] === true, 'empty specialty falls back to default MG, flagged');
    $cardDefault = profileService(['practitioner_default_specialty' => 'CARD'])->profile(6);
    check($cardDefault['specialty']['code'] === 'CARD' && $cardDefault['specialty']['display'] === 'Cardiología', 'fallback follows the default specialty setting');
    check($p['complete'] === true, 'defaulted specialty does not make the profile incomplete');

    // Users without a profile are reported, not filled.
    $p = $service->profile(8);
    check($p['complete'] === false && $p['problems'] === [Service::PROBLEM_NO_PROFILE], 'user without row reported as no_profile');
    check($p['identifier'] === null && $p['specialty'] === null, 'nothing filled for a user without profile');
    $p = $service->profile(7);
    check($p['problems'] === [Service::PROBLEM_NO_IDENTIFIER] && $p['identifier'] === null, 'row without identifier reported as no_identifier');
    check($service->profile(99)['problems'] === [Service::PROBLEM_UNKNOWN_USER], 'unknown user reported');
    checkThrows(fn() => $service->profile(0), \InvalidArgumentException::class, 'non-positive id rejected');

    $missing = $service->missingProfiles();
    $missingIds = array_column($missing, 'user_id');
    sort($missingIds);
    check($missingIds === [7, 8], 'missingProfiles lists users 7 (no identifier) and 8 (no row) only');

    $list = $service->listAuthors();
    check(count($list) === 4 && !in_array('phimail-service', array_column($list, 'username'), true), 'list holds authorized active users only');

    // Save: validation error stores nothing and audits an error.
    $before = $GLOBALS['__pr']['profiles'];
    $result = $service->save(8, ['id_type' => 'PAS', 'id_value' => '', 'specialty_code' => 'XX', 'second_surname' => ''], 1);
    check(isset($result['errors']['id_value'], $result['errors']['specialty_code']), 'invalid save returns field errors');
    check($GLOBALS['__pr']['profiles'] === $before, 'nothing stored on invalid input');
    $audit = end($GLOBALS['__audit']);
    check($audit[1] === Service::AUDIT_ACTION && $audit[4] === 'error' && $audit[3] === 'user:8', 'failed save audited as error');

    // Save: insert for a new user, update for an existing one, audit each.
    $auditCount = count($GLOBALS['__audit']);
    $result = $service->save(8, ['id_type' => 'PAS', 'id_value' => 'RD4820193', 'specialty_code' => 'CARD', 'second_surname' => 'Medina'], 1);
    check($result['errors'] === [], 'valid save has no errors');
    check($GLOBALS['__pr']['profiles'][8]['id_value'] === 'RD4820193' && $GLOBALS['__pr']['profiles'][8]['updated_by'] === 1, 'new profile inserted with editor');
    check($service->profile(8)['complete'] === true, 'saved profile reads back complete');
    $service->save(5, ['id_type' => 'EX', 'id_value' => 'EX-0099', 'specialty_code' => '', 'second_surname' => 'Fuentes'], 1);
    check($GLOBALS['__pr']['profiles'][5]['id'] === 1 && $GLOBALS['__pr']['profiles'][5]['specialty_code'] === null, 'existing row updated in place, cleared specialty stored as NULL');
    check(count($GLOBALS['__audit']) === $auditCount + 2 && end($GLOBALS['__audit'])[4] === 'ok', 'each successful save writes an ok audit row');

    // Save: refused for a user who cannot author documents.
    $result = $service->save(2, ['id_type' => 'EX', 'id_value' => 'EX-1', 'specialty_code' => '', 'second_surname' => ''], 1);
    check(isset($result['errors']['user_id']) && !isset($GLOBALS['__pr']['profiles'][2]), 'inactive or unauthorized user refused');
    checkThrows(fn() => $service->save(5, [], 0), \InvalidArgumentException::class, 'missing actor rejected');

    // Storage failure propagates to the page, which logs and audits it.
    $GLOBALS['__pr']['fail'] = true;
    checkThrows(fn() => $service->save(5, ['id_type' => 'EX', 'id_value' => 'EX-1'], 1), \RuntimeException::class, 'storage failure is not swallowed');
}
