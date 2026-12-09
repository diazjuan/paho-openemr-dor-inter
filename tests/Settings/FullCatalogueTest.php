<?php

/**
 * Issue 02: every row of the spec "Configuration Catalogue" exists with its
 * default, each validator accepts good and rejects bad values, valid input
 * reloads unchanged, restore to defaults works per group, and the override
 * rule between 02-settings and the feature that uses a setting holds.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Settings/FullCatalogueTest.php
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
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingValidator;

require_once __DIR__ . '/../bootstrap.php';

/**
 * @param bool  $onlyBaseAndSettings True: 01-base and 02-settings only, so the
 *                                   02 definitions are checked without later overrides.
 * @param array $stored              Initial stored values.
 * @return array{0: SettingsService, 1: ArraySettingsStore}
 */
function makeService(bool $onlyBaseAndSettings, array $stored = []): array
{
    $arrays = (new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS);
    if ($onlyBaseAndSettings) {
        $arrays = array_intersect_key($arrays, ['01-base' => true, '02-settings' => true]);
    }
    $store = new ArraySettingsStore($stored);
    return [new SettingsService(SettingsCatalogue::fromFeatureArrays($arrays), $store, new ReversingCipher()), $store];
}

/** Spec "Configuration Catalogue" rows added by issue 02, key => default. */
const SPEC_DEFAULTS = [
    'org_identifier_system' => 'https://digital.msp.gob.do/identifiers/organization',
    'org_identifier_value' => '',
    'org_type' => 'prov',
    'source_id_system' => 'https://digital.msp.gob.do/fhir/sid/institucion-emisora',
    'source_id_value' => '',
    'document_identifier_system' => 'https://digital.msp.gob.do/fhir/sid/documento',
    'patient_identifier_system' => 'https://digital.msp.gob.do/fhir/sid/cedula',
    'patient_identifier_type' => 'CED',
    'patient_cedula_field' => 'ss',
    'practitioner_system_ced' => 'https://digital.msp.gob.do/fhir/sid/cedula',
    'practitioner_system_pas' => 'https://digital.msp.gob.do/fhir/sid/pasaporte',
    'practitioner_system_ex' => 'https://digital.msp.gob.do/fhir/sid/exequatur',
    'practitioner_default_specialty' => 'MG',
    'composition_author' => 'both',
    'composition_profile' => 'CompositionDONPS',
    'profile_base_url' => 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition',
    'ips_section_immunizations' => false,
    'ips_section_results' => false,
    'ips_section_vital_signs' => false,
    'medications_source' => 'both',
    'atc_code_type_enabled' => true,
    'atc_unmapped_behaviour' => 'block',
    'pdf_attach_allowed' => true,
    'pdf_attach_default' => false,
    'pdf_section_code' => '99999-9',
    'republish_mode' => 'replace',
    'local_validation' => true,
    'validate_url' => '',
    'received_document_types' => 'IPS,LAB',
    'status_filter' => 'current',
    'documents_category' => 'Red Nacional',
    'ips_item_import' => true,
    'demographics_compare' => true,
    'mpi_min_fields' => 2,
    'mpi_match_button' => true,
    'mpi_documents_column' => true,
    'audit_retention_days' => 365,
];

// Every default, from 02 alone and from the merged catalogue the page uses.
foreach ([true => '02 definitions', false => 'merged catalogue'] as $isolated => $label) {
    [$settings] = makeService((bool)$isolated);
    foreach (SPEC_DEFAULTS as $key => $value) {
        check($settings->catalogue()->has($key) && $settings->get($key) === $value, "$label: default $key");
    }
}

// Groups in spec order.
[$settings] = makeService(false);
$groups = array_keys($settings->catalogue()->groups());
$expectedOrder = ['general', 'connection', 'institution', 'patient', 'practitioner', 'ips', 'receiving', 'mpi_search'];
check(array_values(array_intersect($groups, $expectedOrder)) === $expectedOrder, 'groups ordered General, Connection, Institution, Patient, Practitioner, IPS, Receiving, MPI search');

// Enum settings limited to the allowed options.
$options = static fn(string $key): array => array_map('strval', array_keys($settings->catalogue()->definition($key)['options']));
check($options('patient_identifier_type') === ['CED', 'PAS', 'NSS', 'RN', 'MR'], 'identifier type options CED PAS NSS RN MR');
check($options('composition_profile') === ['CompositionDONPS', 'CompositionDO'], 'composition profile options');
check($options('republish_mode') === ['replace', 'add'], 'republish options replace or add');
check($options('patient_cedula_field') === ['ss', 'pubpid', 'module'], 'cédula field options');
check($options('medications_source') === ['both', 'list', 'prescriptions'], 'medications source options');
check($options('composition_author') === ['both', 'practitioner', 'organization'], 'composition author options');
check($settings->getList('received_document_types') === ['IPS', 'LAB'], 'getList returns the default document types');
checkThrows(fn() => $settings->getList('status_filter'), \InvalidArgumentException::class, 'getList refuses a non-multiselect');

// Validators, one definition per type.
$uri = ['type' => 'uri', 'required' => true];
foreach (['https://digital.msp.gob.do/fhir/sid/cedula', 'http://example.do/ids/', 'urn:oid:2.16.214.1', 'urn:uuid:0f8fad5b-d9cb-469f-a165-70867728950e'] as $good) {
    check(SettingValidator::check($uri, $good) === [$good, null], "uri accepts $good");
}
foreach (['cedula', 'ftp://example.do/x', 'https://exa mple.do', 'urn:oid:3.1', 'https://example.do/x?y=1', 'mailto:a@b.do'] as $bad) {
    check(SettingValidator::check($uri, $bad)[1] !== null, "uri rejects $bad");
}
check(SettingValidator::check($uri, '')[1] === 'This field is required.', 'required uri rejects empty');

$multi = ['type' => 'multiselect', 'required' => true, 'options' => ['IPS' => 'I', 'LAB' => 'L', 'ECR' => 'E', 'ONCO' => 'O']];
check(SettingValidator::check($multi, 'LAB,IPS,LAB') === ['IPS,LAB', null], 'multiselect stored in option order without duplicates');
check(SettingValidator::check($multi, 'IPS,XYZ')[1] !== null, 'multiselect rejects an unknown item');
check(SettingValidator::check($multi, '')[1] === 'Choose at least one option.', 'required multiselect rejects none');

$loinc = $settings->catalogue()->definition('pdf_section_code');
check(SettingValidator::check($loinc, '99999-9') === ['99999-9', null], 'LOINC pattern accepts 99999-9');
check(SettingValidator::check($loinc, 'abc')[1] === 'Enter a LOINC code such as 99999-9.', 'LOINC pattern rejects abc with its message');

$minFields = $settings->catalogue()->definition('mpi_min_fields');
check(SettingValidator::check($minFields, '0')[1] !== null && SettingValidator::check($minFields, '8')[1] !== null, 'minimum fields range 1..7 enforced');
check(SettingValidator::check($minFields, '3') === ['3', null], 'minimum fields 3 accepted');

$select = $settings->catalogue()->definition('republish_mode');
check(SettingValidator::check($select, 'delete')[1] === 'Choose one of the listed options.', 'select rejects a value outside its options');

$validateUrl = $settings->catalogue()->definition('validate_url');
check(SettingValidator::check($validateUrl, '') === ['', null], 'empty remote $validate URL allowed');
check(SettingValidator::check($validateUrl, 'https://validator.example.do/fhir/Bundle/$validate')[1] === null, 'remote $validate URL accepted');
check(SettingValidator::check($validateUrl, 'validator')[1] !== null, 'bad remote $validate URL rejected');

$category = $settings->catalogue()->definition('documents_category');
check(SettingValidator::check($category, '')[1] !== null, 'Documents category is required');

// Save: invalid input stores nothing; valid input reloads unchanged.
$groupIds = array_keys($settings->catalogue()->groups());
$input = [];
foreach ($settings->catalogue()->settings() as $key => $definition) {
    $default = $definition['default'];
    $input[$key] = is_bool($default) ? ($default ? '1' : '0') : (string)$default;
}
$input['client_id'] = 'test-client';
[$settings, $store] = makeService(false);
$bad = $input;
$bad['org_identifier_system'] = 'not a uri';
$bad['republish_mode'] = 'delete';
$bad['received_document_types'] = '';
$result = $settings->save($bad, $groupIds);
$errorKeys = array_keys($result['errors']);
sort($errorKeys);
check($errorKeys === ['org_identifier_system', 'received_document_types', 'republish_mode'], 'each invalid value reported next to its key');
check($store->writes === 0, 'nothing stored when a value is invalid');

$changedInput = $input;
$changedInput['org_identifier_value'] = 'HOSP-01';
$changedInput['patient_identifier_type'] = 'PAS';
$changedInput['republish_mode'] = 'add';
$changedInput['received_document_types'] = 'ONCO,IPS';
$changedInput['ips_section_results'] = '1';
$changedInput['mpi_min_fields'] = '3';
$changedInput['validate_url'] = 'https://validator.example.do/fhir/Bundle/$validate';
$result = $settings->save($changedInput, $groupIds);
check($result['errors'] === [], 'valid save has no errors');
[$reloaded] = makeService(false, $store->values);
check($reloaded->get('org_identifier_value') === 'HOSP-01', 'text reloads unchanged');
check($reloaded->get('patient_identifier_type') === 'PAS', 'select reloads unchanged');
check($reloaded->get('republish_mode') === 'add', 'republish mode reloads unchanged');
check($reloaded->getList('received_document_types') === ['IPS', 'ONCO'], 'multiselect reloads in option order');
check($reloaded->get('ips_section_results') === true, 'bool reloads unchanged');
check($reloaded->get('mpi_min_fields') === 3, 'int reloads unchanged');
check($reloaded->get('validate_url') === 'https://validator.example.do/fhir/Bundle/$validate', 'URL reloads unchanged');

// Restore defaults per group.
[$settings, $store] = makeService(false, $store->values + ['client_secret' => 'enc:terces']);
$changed = $settings->restoreDefaults('ips');
sort($changed);
check($changed === ['ips_section_results', 'republish_mode', 'validate_url'], 'restore IPS reports the changed keys');
check($settings->get('republish_mode') === 'replace' && $settings->get('ips_section_results') === false, 'restore IPS puts defaults back');
check($settings->get('org_identifier_value') === 'HOSP-01', 'restore of one group leaves other groups');
check($settings->restoreDefaults('ips') === [], 'second restore changes nothing');
$settings->restoreDefaults('connection');
check($store->values['client_secret'] === 'enc:terces', 'restore keeps the stored secret');
checkThrows(fn() => $settings->restoreDefaults('nope'), \OutOfBoundsException::class, 'restore of an unknown group throws');

// Override rule (02-settings declares ahead of the feature that uses a setting).
$base = ['groups' => [['id' => 'gg', 'label' => 'G', 'shared' => true]],
    'settings' => [['key' => 'k1', 'group' => 'gg', 'type' => 'text', 'label' => 'K', 'default' => 'a', 'overridable' => true]]];
$merged = SettingsCatalogue::fromFeatureArrays([
    '02-a' => $base,
    '05-b' => ['groups' => [['id' => 'gg', 'label' => 'Other']],
        'settings' => [['key' => 'k1', 'group' => 'gg', 'type' => 'select', 'label' => 'K', 'default' => 'x', 'options' => ['x' => 'X']]]],
]);
check($merged->definition('k1')['type'] === 'select' && $merged->definition('k1')['feature'] === '05-b', 'later feature replaces an overridable setting');
check($merged->groups()['gg']['label'] === 'G', 'shared group keeps its first declaration');
$fixed = ['groups' => [['id' => 'gg', 'label' => 'G']], 'settings' => [['key' => 'k1', 'group' => 'gg', 'type' => 'text', 'label' => 'K']]];
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => $fixed, '02-b' => ['settings' => $fixed['settings']]]), \LogicException::class, 'duplicate of a fixed setting still throws');
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => $fixed, '02-b' => ['groups' => $fixed['groups']]]), \LogicException::class, 'duplicate of an unshared group still throws');
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => ['groups' => $fixed['groups'], 'settings' => [['key' => 'k3', 'group' => 'gg', 'type' => 'multiselect', 'label' => 'K', 'options' => ['a' => 'A'], 'default' => 'a,b']]]]), \LogicException::class, 'multiselect default outside options rejected');
checkThrows(fn() => SettingsCatalogue::fromFeatureArrays(['01-a' => ['groups' => $fixed['groups'], 'settings' => [['key' => 'k4', 'group' => 'gg', 'type' => 'text', 'label' => 'K', 'pattern' => '/(/']]]]), \LogicException::class, 'broken pattern rejected');
