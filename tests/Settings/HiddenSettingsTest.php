<?php

/**
 * Issue 21: the Configuración page shows only the settings the owner kept.
 * Hidden settings keep their stored values through Save and through
 * "Restaurar valores por defecto"; a hidden checkbox that is not posted
 * does not turn off. Help texts are trimmed as listed in the issue.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Settings/HiddenSettingsTest.php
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

/** Visible settings per group, in display order, as listed in issue 21. */
const VISIBLE = [
    'general' => ['menu_label', 'audit_retention_days'],
    'connection' => ['base_url', 'client_id', 'client_secret', 'connect_timeout', 'read_timeout'],
    'institution' => ['country_label', 'org_identifier_value', 'source_id_value'],
    'patient' => ['patient_identifier_type'],
    'practitioner' => ['practitioner_system_ced', 'practitioner_system_pas', 'practitioner_system_ex', 'practitioner_default_specialty', 'ips_default_author'],
    'ips' => ['composition_profile', 'profile_base_url', 'ips_section_immunizations', 'ips_section_results', 'ips_section_vital_signs',
        'ips_optional_profile_base', 'medications_source', 'pdf_attach_allowed', 'republish_mode'],
    'receiving' => ['received_document_types', 'ips_import_vitals'],
];

/**
 * Hidden values set away from their defaults (booleans flipped), as a
 * hospital might have stored them before issue 21. Test values only.
 */
const HIDDEN_STORED = [
    'token_path' => '/otro/token', 'fhir_path' => '/otro/fhir', 'publish_path' => '/otro/tx',
    'search_path' => '/otro/DocumentReference', 'retrieve_path' => '/otro/documents/{id}', 'verify_tls' => '1',
    'facility_name' => 'Hospital de prueba', 'org_identifier_system' => 'https://example.test/org', 'org_type' => 'dept',
    'source_id_system' => 'https://example.test/sid', 'document_identifier_system' => 'https://example.test/doc',
    'patient_identifier_system' => 'https://example.test/ced', 'second_surname_extension_url' => 'https://example.test/ext',
    'patient_cedula_field' => 'pubpid', 'patient_cedula_copy_pubpid' => '0', 'national_id_label' => 'Cédula',
    'composition_author' => 'organization',
    'ips_vital_signs_entries' => '3', 'ips_results_max' => '7', 'pdf_attach_default' => '1', 'pdf_section_code' => '12345-6',
    'pdf_section_title' => 'Anexo', 'pdf_max_files' => '2', 'pdf_max_file_kb' => '100', 'pdf_max_total_kb' => '200',
    'local_validation' => '0', 'validate_url' => 'https://example.test/$validate', 'publish_docref_org' => '0', 'publish_history_rows' => '9',
    'atc_code_type_enabled' => '0', 'atc_unmapped_behaviour' => 'text', 'atc_system' => 'https://example.test/atc',
    'status_filter' => 'all', 'documents_org_lookup_max' => '3', 'documents_category' => 'Otra', 'received_summary_format' => 'text',
    'documents_notice_on_open' => '0', 'ips_item_import' => '0', 'ips_import_match' => 'code_only', 'demographics_compare' => '0',
    'mpi_min_fields' => '5', 'mpi_match_button' => '0', 'mpi_documents_column' => '0',
    'ips_import_vitals_category' => 'new_patient', 'ips_import_vitals_class' => 'VR',
];

/**
 * @param array $stored Initial stored values.
 * @return array{0: SettingsService, 1: ArraySettingsStore}
 */
function fullService(array $stored = []): array
{
    $arrays = (new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS);
    $store = new ArraySettingsStore($stored);
    return [new SettingsService(SettingsCatalogue::fromFeatureArrays($arrays), $store, new ReversingCipher()), $store];
}

/**
 * What the browser posts for the Configuración page: every rendered field,
 * a hidden "0" plus "1" for a checked box (the later value wins in PHP).
 *
 * @param SettingsService $settings Service whose form model is posted unchanged.
 * @return array<string, string>
 */
function postedForm(SettingsService $settings): array
{
    $post = [];
    foreach ($settings->formModel() as $group) {
        foreach ($group['settings'] as $row) {
            $value = $row['value'];
            $post[$row['key']] = is_bool($value) ? ($value ? '1' : '0') : (string)$value;
        }
    }
    return $post;
}

[$settings] = fullService();
$catalogue = $settings->catalogue();

// Hidden list: every key not listed as visible is hidden, and nothing was deleted.
$visibleKeys = array_merge(...array_values(VISIBLE));
$hiddenKeys = array_keys(array_filter($catalogue->settings(), static fn(array $s): bool => $s['hidden']));
sort($hiddenKeys);
$expectedHidden = array_keys(HIDDEN_STORED);
sort($expectedHidden);
check($hiddenKeys === $expectedHidden, 'hidden settings are exactly the ones listed in issue 21');
check(count($catalogue->settings()) === count($visibleKeys) + count($expectedHidden), 'no setting was removed from the catalogue');

// Form model: only visible settings, no empty group.
$model = $settings->formModel();
$shown = [];
foreach ($model as $group) {
    $shown[$group['group']['id']] = array_column($group['settings'], 'key');
}
check(array_keys($shown) === array_keys(VISIBLE), 'groups shown: ' . implode(', ', array_keys($shown)));
check(!isset($shown['atc']) && !isset($shown['mpi_search']), 'ATC and MPI search groups are not shown');
foreach (VISIBLE as $groupId => $keys) {
    check($shown[$groupId] === $keys, "group $groupId shows only its visible settings");
}

// Help texts.
check($catalogue->definition('base_url')['help'] === 'Gazelle proxy of the national platform, the same for every hospital.', 'URL base help trimmed');
check($catalogue->definition('org_identifier_value')['help'] === 'Code of this facility.', 'organization code help trimmed');
foreach (['practitioner_system_ced', 'practitioner_system_pas', 'practitioner_system_ex', 'composition_profile', 'profile_base_url',
    'ips_section_immunizations', 'ips_section_results', 'ips_section_vital_signs', 'ips_optional_profile_base',
    'pdf_attach_allowed', 'republish_mode'] as $key) {
    check($catalogue->definition($key)['help'] === '', "help removed: $key");
}
check($catalogue->definition('practitioner_default_specialty')['help'] !== '', 'default specialty keeps its help');
check($catalogue->definition('verify_tls')['help'] !== '', 'a hidden setting keeps its help for Globales');

// Save: the form as posted leaves every hidden value unchanged.
$stored = HIDDEN_STORED + ['client_id' => 'test-client'];
[$settings, $store] = fullService($stored);
$post = postedForm($settings);
$post['menu_label'] = 'Interoperabilidad';
$result = $settings->saveForm($post);
// Unstored visible defaults are written on the first save (existing behaviour); hidden keys never are.
check($result['errors'] === [] && in_array('menu_label', $result['changed'], true), 'save stores the edited visible value');
check(array_diff($result['changed'], $visibleKeys) === [], 'save writes only visible keys');
$unchanged = array_intersect_key($store->values, HIDDEN_STORED) === HIDDEN_STORED;
check($unchanged, 'save leaves every hidden value unchanged, hidden booleans included');
check($settings->get('verify_tls') === true && $settings->get('patient_cedula_copy_pubpid') === false, 'hidden booleans still read their stored values');

// A crafted post that names hidden keys still cannot change them.
$crafted = $post;
foreach (array_keys(HIDDEN_STORED) as $key) {
    $crafted[$key] = '';
}
$crafted['verify_tls'] = '0';
$result = $settings->saveForm($crafted);
check($result['errors'] === [] && $result['changed'] === [], 'posted hidden keys are ignored');
check(array_intersect_key($store->values, HIDDEN_STORED) === HIDDEN_STORED, 'hidden values still unchanged after a crafted post');

// A hidden setting that was never stored keeps reading its default after a save.
[$fresh, $freshStore] = fullService(['client_id' => 'test-client']);
$fresh->saveForm(postedForm($fresh));
check(!array_key_exists('verify_tls', $freshStore->values) && !array_key_exists('mpi_match_button', $freshStore->values), 'save stores no hidden key');
check($fresh->get('mpi_match_button') === true && $fresh->get('local_validation') === true, 'unstored hidden booleans read their defaults');

// Restore defaults: every group, hidden values unchanged.
[$settings, $store] = fullService($stored + ['menu_label' => 'Otro', 'republish_mode' => 'add', 'received_document_types' => 'IPS']);
foreach (array_keys($catalogue->groups()) as $groupId) {
    $settings->restoreDefaults($groupId, true);
}
check(array_intersect_key($store->values, HIDDEN_STORED) === HIDDEN_STORED, 'restore of every group leaves hidden values unchanged');
check($settings->get('menu_label') === 'PAIO Interoperabilidad DOR' && $settings->get('republish_mode') === 'replace'
    && $settings->get('received_document_types') === 'IPS,LAB', 'restore puts visible values back to defaults');
check($settings->restoreDefaults('mpi_search', true) === [], 'page restore of a fully hidden group changes nothing');

// Validation rules are unchanged: a hidden value that no longer passes them (for example typed in
// Globales) is reported by key and nothing is saved.
[$broken, $brokenStore] = fullService(array_merge($stored, ['retrieve_path' => '/documents']));
$writes = $brokenStore->writes;
$result = $broken->saveForm(postedForm($broken));
check(isset($result['errors']['retrieve_path']) && $brokenStore->writes === $writes, 'invalid hidden value reported, nothing saved');

// The service methods other code and tests use keep their behaviour.
[$plain, $plainStore] = fullService(['mpi_min_fields' => '4']);
check($plain->restoreDefaults('mpi_search') === ['mpi_min_fields'], 'restoreDefaults() without the page flag still restores every setting');

// Overlay errors are programming errors.
$base = ['groups' => [['id' => 'gg', 'label' => 'G']], 'settings' => [['key' => 'k1', 'group' => 'gg', 'type' => 'text', 'label' => 'K']]];
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => $base, '02-b' => ['hidden' => ['nope']]]), \LogicException::class, 'hiding an unknown key throws');
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => $base, '02-b' => ['help' => ['nope' => 'x']]]), \LogicException::class, 'help for an unknown key throws');
$own = SettingsCatalogue::fromFeatureArrays(['01-a' => ['groups' => $base['groups'], 'settings' => [$base['settings'][0] + ['hidden' => true]]]]);
check($own->definition('k1')['hidden'] === true && $own->visibleSettingsOfGroup('gg') === [], 'a definition may carry hidden itself');

// Presentation only: without the hidden flag and the help text, every definition (value type,
// default, options, bounds, pattern, required) is the same as without the issue 21 overlay.
$arrays = (new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS);
$withOverlay = SettingsCatalogue::fromFeatureArrays($arrays);
unset($arrays['21-simplify-settings']);
$without = SettingsCatalogue::fromFeatureArrays($arrays);
$strip = static fn(array $settings): array => array_map(static fn(array $d): array => array_diff_key($d, ['hidden' => 1, 'help' => 1]), $settings);
check($strip($withOverlay->settings()) === $strip($without->settings()), 'catalogue unchanged apart from hidden and help');
check($withOverlay->groups() === $without->groups(), 'groups unchanged');
$helpChanged = array_keys(array_filter($withOverlay->settings(), static fn(array $d): bool => $d['help'] !== $without->definition($d['key'])['help']));
sort($helpChanged);
check($helpChanged === ['base_url', 'composition_profile', 'ips_optional_profile_base', 'ips_section_immunizations', 'ips_section_results',
    'ips_section_vital_signs', 'org_identifier_value', 'pdf_attach_allowed', 'practitioner_system_ced', 'practitioner_system_ex',
    'practitioner_system_pas', 'profile_base_url', 'republish_mode', 'source_id_value'], 'help changed only on the listed settings');
