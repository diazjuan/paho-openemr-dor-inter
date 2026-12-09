<?php

/**
 * SettingsService and SettingsCatalogue: defaults from the spec catalogue,
 * validation, write-only encrypted secret, duplicate rejection.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/SettingsServiceTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

require_once __DIR__ . '/../bootstrap.php';

function service(array $stored = []): array
{
    $registry = new FeatureRegistry(dirname(__DIR__, 2) . '/features');
    $catalogue = SettingsCatalogue::fromFeatureArrays($registry->loadArrays(FeatureRegistry::FILE_SETTINGS));
    $store = new ArraySettingsStore($stored);
    return [new SettingsService($catalogue, $store, new ReversingCipher()), $store];
}

function validInput(): array
{
    // Start from every declared default so groups added by later features stay valid.
    [$all] = service();
    $defaults = [];
    foreach ($all->catalogue()->settings() as $key => $definition) {
        $default = $definition['default'];
        $defaults[$key] = is_bool($default) ? ($default ? '1' : '0') : (string)$default;
    }
    return [
        'menu_label' => 'PAIO Interoperabilidad DOR', 'audit_retention_days' => '365',
        'base_url' => 'https://169.58.127.30:5000', 'token_path' => '/auth/token', 'fhir_path' => '/fhir',
        'publish_path' => '/transaction', 'search_path' => '/DocumentReference', 'retrieve_path' => '/documents/{id}',
        'client_id' => 'test-client', 'client_secret' => '', 'verify_tls' => '0',
        'connect_timeout' => '10', 'read_timeout' => '30',
        'country_label' => 'República Dominicana', 'facility_name' => 'PAIO Hospital - Republica Dominicana',
    ] + $defaults;
}

// Defaults (spec "Configuration Catalogue": Connection and General).
[$settings] = service();
$expected = [
    'base_url' => 'https://gazelle.racsel.org:11001', 'token_path' => '/auth/token', 'fhir_path' => '/fhir',
    'publish_path' => '/transaction', 'search_path' => '/DocumentReference', 'retrieve_path' => '/documents/{id}',
    'client_id' => '', 'client_secret' => '', 'verify_tls' => false, 'connect_timeout' => 10, 'read_timeout' => 30,
    'menu_label' => 'PAIO Interoperabilidad DOR', 'audit_retention_days' => 365,
    'country_label' => 'República Dominicana', 'facility_name' => 'PAIO Hospital - Republica Dominicana',
];
foreach ($expected as $key => $value) {
    check($settings->get($key) === $value, "default $key");
}
check($settings->isSecretSet('client_secret') === false, 'secret not set on a fresh install');
checkThrows(fn() => $settings->get('nope'), \OutOfBoundsException::class, 'unknown key throws');

// Typed reads of stored values.
[$settings] = service(['verify_tls' => '1', 'connect_timeout' => '5', 'base_url' => 'https://proxy.example.do']);
check($settings->get('verify_tls') === true, 'stored bool reads as true');
check($settings->get('connect_timeout') === 5, 'stored int reads as int');
check($settings->connection()->baseUrl === 'https://proxy.example.do', 'connection() uses stored base URL');
check($settings->connection()->path('retrieve') === '/documents/{id}', 'connection() maps paths');

// Save: valid input stores, secret encrypted, never stored in plain text.
[$settings, $store] = service();
$input = validInput();
$input['client_secret'] = 's3cret-value';
$input['base_url'] = 'https://169.58.127.30:5000/';
$result = $settings->save($input, ['general', 'connection', 'institution']);
check($result['errors'] === [], 'valid save has no errors');
check($store->values['client_secret'] === 'enc:eulav-terc3s', 'secret stored encrypted');
check(!in_array('s3cret-value', $store->values, true), 'plain secret never stored');
check($settings->get('client_secret') === 's3cret-value', 'secret decrypts for the client');
check($store->values['base_url'] === 'https://169.58.127.30:5000', 'trailing slash removed from base URL');
check(in_array('client_id', $result['changed'], true), 'changed keys reported');

// Write-only form: the model never carries the secret value.
$model = $settings->formModel();
$secretRow = null;
foreach ($model as $group) {
    foreach ($group['settings'] as $row) {
        if ($row['key'] === 'client_secret') {
            $secretRow = $row;
        }
    }
}
check($secretRow !== null && $secretRow['value'] === '' && $secretRow['is_set'] === true, 'form shows secret as set, no value');

// Blank secret keeps the stored one; clear removes it.
$writesBefore = $store->writes;
$settings->save(validInput(), ['connection']);
check($store->values['client_secret'] === 'enc:eulav-terc3s', 'blank secret keeps stored value');
check($store->writes === $writesBefore, 'unchanged values are not rewritten');
$settings->save(validInput(), ['connection'], ['client_secret']);
check($store->values['client_secret'] === '' && $settings->isSecretSet('client_secret') === false, 'clear removes the secret');

// Validation rejects invalid values and stores nothing.
[$settings, $store] = service();
$bad = validInput();
$bad['base_url'] = 'ftp://example';
$bad['retrieve_path'] = '/documents';
$bad['connect_timeout'] = '0';
$bad['read_timeout'] = 'abc';
$bad['token_path'] = 'auth/token';
$result = $settings->save($bad, ['general', 'connection', 'institution']);
foreach (['base_url', 'retrieve_path', 'connect_timeout', 'read_timeout', 'token_path'] as $key) {
    check(isset($result['errors'][$key]), "invalid $key rejected");
}
check($store->writes === 0, 'nothing stored when any value is invalid');
check(!isset($result['errors']['client_id']), 'empty client_id allowed (per instance, filled later)');
$http = validInput();
$http['base_url'] = 'http://10.0.0.5:5000';
check($settings->validate($http, ['connection']) === [], 'http base URL accepted (Gazelle proxy may use it)');

// Catalogue rejects duplicates and bad definitions.
$group = ['groups' => [['id' => 'gg', 'label' => 'G']], 'settings' => [['key' => 'k1', 'group' => 'gg', 'type' => 'text', 'label' => 'K']]];
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => $group, '02-b' => ['settings' => $group['settings']]]), \LogicException::class, 'duplicate key rejected');
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => ['groups' => [['id' => 'gg', 'label' => 'G']], 'settings' => [['key' => 'k', 'group' => 'x', 'type' => 'text', 'label' => 'K']]]]), \LogicException::class, 'unknown group rejected');
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => ['groups' => [['id' => 'gg', 'label' => 'G']], 'settings' => [['key' => 'k2', 'group' => 'gg', 'type' => 'select', 'label' => 'K', 'options' => ['a' => 'A'], 'default' => 'b']]]]), \LogicException::class, 'select default outside options rejected');

// A later feature can add settings to an earlier group.
$merged = SettingsCatalogue::fromFeatureArrays([
    '01-a' => $group,
    '02-b' => ['settings' => [['key' => 'k0', 'group' => 'gg', 'type' => 'bool', 'label' => 'K0', 'order' => 1]]],
]);
check(array_keys($merged->settings()) === ['k0', 'k1'], 'settings merged across features and ordered');
