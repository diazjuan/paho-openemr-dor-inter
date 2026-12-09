<?php

/**
 * Local IPS validation, preview warnings and the remote $validate client
 * (issue 10). The valid Bundle comes from the fixed chart; each case breaks
 * one thing and expects the matching issue. The remote validator runs over
 * FakeTransport with a recorded OperationOutcome shape.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Ips/IpsValidatorTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPreview;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsValidator;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\RemoteValidator;

require_once __DIR__ . '/../bootstrap.php';

$options = IpsFixtures::options();
$validator = new IpsValidator($options);
$valid = (new IpsBuilder($options, IpsFixtures::uuids()))->build(IpsFixtures::chart($options), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
check($validator->validate($valid) === [], 'built Bundle passes the local rules');

/**
 * @param IpsValidator $validator Validator under test.
 * @param array  $bundle  Bundle to check.
 * @param string $message Expected diagnostics.
 * @param string $value   Expected value, null for any.
 * @return bool True when an error with that message (and value) is reported.
 */
function hasError(IpsValidator $validator, array $bundle, string $message, ?string $value = null): bool
{
    foreach ($validator->validate($bundle) as $issue) {
        if ($issue['severity'] === 'error' && $issue['diagnostics'] === $message && ($value === null || $issue['value'] === $value)) {
            return true;
        }
    }
    return false;
}

/** Index of the first entry of a resource type. */
function entryOf(array $bundle, string $type): int
{
    foreach ($bundle['entry'] as $i => $entry) {
        if ($entry['resource']['resourceType'] === $type) {
            return $i;
        }
    }
    throw new \LogicException('No ' . $type);
}

$p = entryOf($valid, 'Patient');
$pr = entryOf($valid, 'Practitioner');
$o = entryOf($valid, 'Organization');

// Missing meta.profile.
$b = $valid;
unset($b['entry'][$p]['resource']['meta']);
check(hasError($validator, $b, 'Every resource must declare meta.profile.'), 'missing meta.profile on Patient');
$b = $valid;
unset($b['meta']);
check(hasError($validator, $b, 'Every resource must declare meta.profile.'), 'missing meta.profile on Bundle');
$b = $valid;
$b['entry'][0]['resource']['meta']['profile'] = ['https://example.org/Other'];
check(hasError($validator, $b, 'meta.profile does not name the expected national profile.'), 'wrong Composition profile');

// Wrong required codes.
$b = $valid;
$b['entry'][$p]['resource']['identifier'][0]['type']['coding'][0]['code'] = 'XX';
check(hasError($validator, $b, 'Patient.identifier.type must be a code of VSTipoIdentifPacDO.', 'XX'), 'patient identifier type outside VSTipoIdentifPacDO');
$b = $valid;
$b['entry'][$pr]['resource']['qualification'][0]['code']['coding'][0]['code'] = 'NEURO';
check(hasError($validator, $b, 'Practitioner.qualification.code must be a code of VSEspecialidadDO.', 'NEURO'), 'specialty outside VSEspecialidadDO');
$b = $valid;
$b['entry'][$pr]['resource']['identifier'][0]['type']['coding'][0]['code'] = 'NSS';
check(hasError($validator, $b, 'Practitioner.identifier.type must be a code of VSTipoIdentifProfDO.', 'NSS'), 'practitioner identifier type outside VSTipoIdentifProfDO');

// Missing required elements.
$b = $valid;
unset($b['entry'][$p]['resource']['identifier']);
check(hasError($validator, $b, 'Patient.identifier is required (missing cédula).'), 'missing patient identifier');
$b = $valid;
unset($b['entry'][$p]['resource']['birthDate']);
check(hasError($validator, $b, 'Patient.birthDate is required by the IPS.'), 'missing birth date');
$b = $valid;
unset($b['entry'][$p]['resource']['name'][0]['family']);
check(hasError($validator, $b, 'Patient.name.family is required.'), 'missing family name');
$b = $valid;
unset($b['entry'][$pr]['resource']['identifier'][0]['system']);
check(hasError($validator, $b, 'Practitioner.identifier needs a system and a value (CORE-004).'), 'practitioner identifier without system (CORE-004)');
$b = $valid;
unset($b['entry'][$o]['resource']['identifier'][0]['value']);
check(hasError($validator, $b, 'Organization.identifier needs a system and a value. Set the organization identifier value in Configuration.'), 'organization without identifier value');
$b = $valid;
unset($b['identifier']);
check(hasError($validator, $b, 'Bundle.identifier needs a system and a value.'), 'missing Bundle identifier');
$b = $valid;
array_pop($b['entry'][0]['resource']['section']);
check(hasError($validator, $b, 'A required IPS section is missing.', '48765-2'), 'missing allergies section');
$b = $valid;
unset($b['entry'][0]['resource']['section'][0]['entry']);
check(hasError($validator, $b, 'A section without entries needs an emptyReason.'), 'empty section without emptyReason');
$b = $valid;
unset($b['entry'][0]['resource']['author']);
check(hasError($validator, $b, 'Composition.author is required.'), 'missing author');

// Structure and references.
$b = $valid;
$b['entry'] = array_merge(array_slice($b['entry'], 1), [$b['entry'][0]]);
check(hasError($validator, $b, 'The Composition must be the first entry.'), 'Composition not first');
$b = $valid;
$b['entry'][1]['fullUrl'] = 'Patient/1';
check(hasError($validator, $b, 'Every entry needs a urn:uuid fullUrl.', 'Patient/1'), 'fullUrl not urn:uuid');
check(hasError($validator, $b, 'A reference does not resolve inside the document.'), 'reference no longer resolves');
$b = $valid;
$b['type'] = 'collection';
check(hasError($validator, $b, 'Bundle.type must be document.', 'collection'), 'Bundle type collection rejected');
check(IpsValidator::errorCount([['severity' => 'error'], ['severity' => 'warning'], ['severity' => 'fatal']]) === 2, 'errorCount counts error and fatal');

// Preview warnings: medication without ATC blocks or passes as text per setting.
$rows = IpsFixtures::rows();
$rows['prescriptions'][0]['drug'] = 'Sales de rehidratación oral';
$blockPreview = (new IpsPreview($options, new IpsBuilder($options, IpsFixtures::uuids())))->preview(IpsFixtures::chart($options, $rows), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
check($blockPreview['can_publish'] === false && $blockPreview['unmapped'] === ['Sales de rehidratación oral'], 'unmapped medication blocks publishing (setting block)');
check($blockPreview['warnings'][0]['message'] === IpsPreview::MSG_ATC_BLOCK && $blockPreview['warnings'][0]['blocking'], 'block warning names the medication');
$textOptions = IpsFixtures::options(['unmappedBehaviour' => 'text']);
$textPreview = (new IpsPreview($textOptions, new IpsBuilder($textOptions, IpsFixtures::uuids())))->preview(IpsFixtures::chart($textOptions, $rows), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
check($textPreview['can_publish'] === true && $textPreview['warnings'][0]['message'] === IpsPreview::MSG_ATC_TEXT, 'unmapped medication passes as text (setting text)');
$textMed = array_values(array_filter(array_column($textPreview['bundle']['entry'], 'resource'), static fn(array $r): bool => $r['resourceType'] === 'MedicationStatement' && !isset($r['medicationCodeableConcept']['coding'])));
check(count($textMed) === 1 && $textMed[0]['medicationCodeableConcept'] === ['text' => 'Sales de rehidratación oral'], 'unmapped medication sent as text only');
$mapped = IpsFixtures::chart($options, $rows, ['sales de rehidratacion oral' => 'A07CA']);
check($mapped['medications'][1]['atc']->code === 'A07CA', 'mapping table row gives the ATC code');

// Preview warnings: missing cédula, practitioner without profile, organization value.
$rows = IpsFixtures::rows();
$rows['link'] = null;
$rows['patient']['ss'] = '';
$noOrg = IpsFixtures::options(['orgValue' => '']);
$warn = (new IpsPreview($noOrg, new IpsBuilder($noOrg, IpsFixtures::uuids())))->preview(IpsFixtures::chart($noOrg, $rows), IpsFixtures::practitioner(false), IpsFixtures::TIMESTAMP);
$messages = array_column($warn['warnings'], 'message');
check(in_array(IpsPreview::MSG_NO_CEDULA, $messages, true), 'warning: missing cédula');
check(in_array(IpsPreview::MSG_NO_PROFILE, $messages, true), 'warning: practitioner without profile');
check(in_array(IpsPreview::MSG_NO_ORG_VALUE, $messages, true), 'warning: organization identifier value missing');
check(in_array('Practitioner.name.given is required.', $messages, true) === false && $warn['can_publish'] === false, 'publishing blocked by the identity warnings');
check(!in_array('Practitioner.identifier is required. Complete the profile in Profesionales.', $messages, true), 'a cause already warned is not listed twice');
$rows = IpsFixtures::rows();
$rows['patient']['DOB'] = '';
$noDob = (new IpsPreview($options, new IpsBuilder($options, IpsFixtures::uuids())))->preview(IpsFixtures::chart($options, $rows), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
$dobWarning = array_values(array_filter($noDob['warnings'], static fn(array $w): bool => $w['message'] === 'Patient.birthDate is required by the IPS.'));
check(count($dobWarning) === 1 && $dobWarning[0]['blocking'] && $noDob['can_publish'] === false, 'missing required field (birth date) is a blocking warning');
$off = IpsFixtures::options(['localValidation' => false]);
$offPreview = (new IpsPreview($off, new IpsBuilder($off, IpsFixtures::uuids())))->preview(IpsFixtures::chart($off), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
check($offPreview['local_issues'] === [], 'local validation off: no local issues computed');

// Remote $validate.
$outcome = '{"resourceType":"OperationOutcome","issue":[{"severity":"error","code":"processing","diagnostics":"Profile not found","expression":["Bundle.entry[0]"]},{"severity":"warning","code":"processing","diagnostics":"CodeSystem is unknown","location":["Bundle.entry[0].resource.type"]}]}';
$transport = (new FakeTransport())->queue(HttpResult::response(200, $outcome));
$remote = new RemoteValidator($transport, 'http://validator.test:8080/fhir/Bundle/$validate', false, 10, 30);
$result = $remote->validate($valid);
check($transport->requests[0]->method === 'POST' && $transport->requests[0]->url === 'http://validator.test:8080/fhir/Bundle/$validate', 'posts to the configured URL');
check($transport->requests[0]->headers['Content-Type'] === 'application/fhir+json' && !isset($transport->requests[0]->headers['Authorization']), 'FHIR JSON body, no token sent');
check(json_decode($transport->requests[0]->body, true)['type'] === 'document', 'sends the document Bundle');
check($result['error'] === null && count($result['issues']) === 2 && $result['issues'][0]['diagnostics'] === 'Profile not found', 'OperationOutcome issues read');
check(IpsValidator::errorCount($result['issues']) === 1, 'one remote error counted');
$down = (new RemoteValidator((new FakeTransport())->queue(HttpResult::failed(HttpResult::FAIL_CONNECT)), 'http://validator.test/x', false, 10, 30))->validate($valid);
check($down['error'] === RemoteValidator::ERROR_NETWORK, 'network failure reported');
$html = (new RemoteValidator((new FakeTransport())->queue(HttpResult::response(502, '<html>')), 'http://validator.test/x', false, 10, 30))->validate($valid);
check($html['error'] === RemoteValidator::ERROR_NO_OUTCOME && $html['status'] === 502, 'non FHIR answer reported with its status');
$none = new RemoteValidator(new FakeTransport(), '', false, 10, 30);
check(!$none->isConfigured() && $none->validate($valid)['error'] === RemoteValidator::ERROR_NO_URL, 'empty URL: no call');
checkThrows(static fn() => new RemoteValidator(new FakeTransport(), 'ftp://x', false, 10, 30), \InvalidArgumentException::class, 'non http URL rejected');
