<?php

/**
 * BundleTransaccDO assembly (issue 11): four POST entries in the order of
 * the organizers' example, ListDO sourceId from settings, DocumentReferenceDONPS
 * (status current, masterIdentifier urn:uuid, type 60591-5, attachment
 * application/fhir+json pointing at the document Bundle fullUrl), Patient
 * copied from the document, organization reference per setting, relatesTo
 * only when a replace target is given. Test data only.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Publish/TransactionBuilderTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\TransactionBuilder;

require_once __DIR__ . '/../bootstrap.php';

const PROFILE_BASE = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition';

function publishOptions(array $overrides = []): PublishOptions
{
    $values = $overrides + [
        'profileBase' => PROFILE_BASE,
        'sourceSystem' => 'https://digital.msp.gob.do/fhir/sid/institucion-emisora',
        'sourceValue' => 'SENDER-TEST',
        'orgSystem' => 'https://digital.msp.gob.do/identifiers/organization',
        'orgValue' => 'ORG-TEST-001',
        'facilityName' => 'Hospital de prueba',
        'sendOrganization' => true,
        'historyRows' => 20,
    ];
    return new PublishOptions(...$values);
}

function documentBundle(): array
{
    $options = IpsFixtures::options();
    $chart = IpsFixtures::chart($options, null, ['salbutamol inhalado' => 'R03AC02']);
    return (new IpsBuilder($options, IpsFixtures::uuids()))->build($chart, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
}

$document = documentBundle();
$uuids = static function (): string {
    static $n = 100;
    $n++;
    return sprintf('00000000-0000-4000-9000-%012d', $n);
};
$built = (new TransactionBuilder(publishOptions(), $uuids))->build($document, IpsFixtures::TIMESTAMP);
$tx = $built['bundle'];

check($tx['resourceType'] === 'Bundle' && $tx['type'] === 'transaction', 'Bundle type transaction');
check($tx['meta']['profile'] === [PROFILE_BASE . '/BundleTransaccDO'], 'profile BundleTransaccDO');
check(array_map(static fn($e) => $e['resource']['resourceType'], $tx['entry']) === ['List', 'DocumentReference', 'Bundle', 'Patient'], 'entries List, DocumentReference, Bundle, Patient');
foreach ($tx['entry'] as $entry) {
    check($entry['request'] === ['method' => 'POST', 'url' => $entry['resource']['resourceType']], 'POST ' . $entry['resource']['resourceType']);
    check(str_starts_with($entry['fullUrl'], 'urn:uuid:'), $entry['resource']['resourceType'] . ' fullUrl is urn:uuid');
}
$fullUrls = array_column($tx['entry'], 'fullUrl');
check(count(array_unique($fullUrls)) === 4, 'four distinct fullUrls');
[$list, $docRef, $doc, $patient] = array_column($tx['entry'], 'resource');
[$listUrl, $docRefUrl, $docUrl, $patientUrl] = $fullUrls;

// ListDO (SubmissionSet).
check($list['meta']['profile'] === [PROFILE_BASE . '/ListDO'], 'List profile ListDO');
check($list['extension'][0]['url'] === TransactionBuilder::SOURCE_ID_EXTENSION, 'ihe-sourceId extension');
check($list['extension'][0]['valueIdentifier'] === ['system' => 'https://digital.msp.gob.do/fhir/sid/institucion-emisora', 'value' => 'SENDER-TEST'], 'sourceId system and value from settings');
check($list['status'] === 'current' && $list['mode'] === 'working', 'List status current, mode working');
check($list['code']['coding'][0] === ['system' => TransactionBuilder::MHD_LIST_TYPES, 'code' => 'submissionset'], 'List code submissionset');
check($list['subject']['reference'] === $patientUrl && $list['entry'][0]['item']['reference'] === $docRefUrl, 'List subject is the Patient entry, item the DocumentReference');
check($list['date'] === IpsFixtures::TIMESTAMP, 'List date');

// DocumentReferenceDONPS.
check($docRef['meta']['profile'] === [PROFILE_BASE . '/DocumentReferenceDONPS'], 'DocumentReference profile DocumentReferenceDONPS');
check($docRef['status'] === 'current', 'DocumentReference status current');
check($docRef['masterIdentifier']['system'] === 'urn:ietf:rfc:3986' && preg_match('/^urn:uuid:[0-9a-f-]{36}$/', $docRef['masterIdentifier']['value']) === 1, 'masterIdentifier urn:uuid');
check($docRef['masterIdentifier']['value'] === $built['master_identifier'], 'master identifier returned for the history row');
check($docRef['type']['coding'][0] === ['system' => 'http://loinc.org', 'code' => '60591-5', 'display' => 'Patient summary Document'], 'type LOINC 60591-5');
check($docRef['content'][0]['attachment'] === ['contentType' => 'application/fhir+json', 'url' => $docUrl], 'attachment application/fhir+json pointing to the document Bundle fullUrl');
check($docRef['subject']['reference'] === $patientUrl && $docRef['date'] === IpsFixtures::TIMESTAMP, 'subject and date');
$orgRef = ['identifier' => ['system' => 'https://digital.msp.gob.do/identifiers/organization', 'value' => 'ORG-TEST-001'], 'display' => 'Hospital de prueba'];
check($docRef['author'] === [$orgRef] && $docRef['custodian'] === $orgRef, 'author and custodian: organization by identifier');
check(!isset($docRef['relatesTo']), 'no relatesTo without a replace target');

// Document Bundle and Patient.
check($doc === $document, 'document Bundle sent unchanged');
check($built['document_identifier'] === $document['identifier']['value'] && $built['document_url'] === $docUrl, 'document identifier and fullUrl returned');
$docPatient = array_values(array_filter($document['entry'], static fn($e) => $e['resource']['resourceType'] === 'Patient'))[0];
check($patient === $docPatient['resource'], 'Patient entry is the document Patient');
check($patientUrl !== $docPatient['fullUrl'], 'Patient entry has its own fullUrl, as in the guide example');

// Settings.
$noOrg = (new TransactionBuilder(publishOptions(['sendOrganization' => false]), $uuids))->build($document, IpsFixtures::TIMESTAMP)['bundle'];
check(!isset($noOrg['entry'][1]['resource']['author']) && !isset($noOrg['entry'][1]['resource']['custodian']), 'setting off: no author or custodian');
$emptyOrg = (new TransactionBuilder(publishOptions(['orgValue' => '']), $uuids))->build($document, IpsFixtures::TIMESTAMP)['bundle'];
check(!isset($emptyOrg['entry'][1]['resource']['custodian']), 'empty organization value: no custodian');
$replace = (new TransactionBuilder(publishOptions(), $uuids))->build($document, IpsFixtures::TIMESTAMP, '1500')['bundle'];
check($replace['entry'][1]['resource']['relatesTo'] === [['code' => 'replaces', 'target' => ['reference' => 'DocumentReference/1500']]], 'relatesTo replaces when a target is given (slice 13)');
$other = (new TransactionBuilder(publishOptions(['profileBase' => 'https://example.org/sd']), $uuids))->build($document, IpsFixtures::TIMESTAMP)['bundle'];
check($other['meta']['profile'] === ['https://example.org/sd/BundleTransaccDO'], 'profile base from settings');

// Refusals.
checkThrows(static fn() => (new TransactionBuilder(publishOptions(['sourceValue' => ''])))->build($document, IpsFixtures::TIMESTAMP), \InvalidArgumentException::class, 'empty sender value refused');
check((new TransactionBuilder(publishOptions(['sourceValue' => ''])))->hasSender() === false, 'hasSender false without sender');
checkThrows(static fn() => (new TransactionBuilder(publishOptions()))->build(['resourceType' => 'Bundle', 'type' => 'collection'], IpsFixtures::TIMESTAMP), \InvalidArgumentException::class, 'non-document Bundle refused');
$twoPatients = $document;
$twoPatients['entry'][] = $docPatient;
checkThrows(static fn() => (new TransactionBuilder(publishOptions()))->build($twoPatients, IpsFixtures::TIMESTAMP), \InvalidArgumentException::class, 'two Patients refused');
checkThrows(static fn() => publishOptions(['historyRows' => 0]), \InvalidArgumentException::class, 'history rows 0 refused');
