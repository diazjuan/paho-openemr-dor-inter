<?php

/**
 * Wraps a BundleNPSDO document in the ITI-65 BundleTransaccDO (spec "FHIR
 * Mapping", F5 step 5): List (ListDO SubmissionSet), DocumentReference
 * (DocumentReferenceDONPS), the document Bundle and the Patient, all POST
 * with urn:uuid fullUrls, in the order of the organizers' Postman example.
 *
 * The Patient entry is a copy of the document's Patient under a new fullUrl,
 * as in the guide example. Pure: UUIDs come from the injected closure.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ResourceFactory;

final class TransactionBuilder
{
    public const PROFILE_TRANSACTION = 'BundleTransaccDO';
    public const PROFILE_LIST = 'ListDO';
    public const PROFILE_DOCUMENT_REFERENCE = 'DocumentReferenceDONPS';

    /** IHE MHD SubmissionSet sourceId extension and list type (MHD 4.2). */
    public const SOURCE_ID_EXTENSION = 'https://profiles.ihe.net/ITI/MHD/StructureDefinition/ihe-sourceId';
    public const MHD_LIST_TYPES = 'https://profiles.ihe.net/ITI/MHD/CodeSystem/MHDlistTypes';

    /** masterIdentifier system for a URI value (RFC 3986), as in the guide example. */
    public const URI_SYSTEM = 'urn:ietf:rfc:3986';
    public const CONTENT_TYPE = 'application/fhir+json';

    private PublishOptions $options;
    /** @var \Closure(): string */
    private \Closure $uuid;

    /**
     * @param PublishOptions $options Settings snapshot.
     * @param \Closure|null  $uuid    fn(): string returning a lowercase UUID; null uses random version 4 UUIDs.
     */
    public function __construct(PublishOptions $options, ?\Closure $uuid = null)
    {
        $this->options = $options;
        $this->uuid = $uuid ?? \Closure::fromCallable([IpsBuilder::class, 'randomUuid']);
    }

    /**
     * @param array       $document        BundleNPSDO from IpsBuilder::build().
     * @param string      $timestamp       Submission time, ISO 8601 with offset.
     * @param string|null $replacesIndexId index_id of the IPS this one replaces (D7, slice 13); null for none.
     * @param array|null  $docType         Issue 25: profile, code and display of the DocumentReference of
     *                                     another document type (notification, oncology); null is the IPS.
     * @return array{bundle: array, master_identifier: string, document_identifier: string, document_url: string}
     * @throws \InvalidArgumentException When the document is not a document Bundle with one Patient,
     *                                   or the sender value is empty.
     */
    public function build(array $document, string $timestamp, ?string $replacesIndexId = null, ?array $docType = null): array
    {
        if (($document['resourceType'] ?? null) !== 'Bundle' || ($document['type'] ?? null) !== 'document') {
            throw new \InvalidArgumentException('Not a document Bundle');
        }
        if ($this->options->sourceValue === '') {
            throw new \InvalidArgumentException('Sender (sourceId) value is empty');
        }
        $patient = self::documentPatient($document);
        $patientUrl = $this->urn();
        $docRefUrl = $this->urn();
        $documentUrl = $this->urn();
        $master = $this->urn();
        $docRef = $this->documentReference($master, $patientUrl, $documentUrl, $timestamp, $replacesIndexId, $docType);
        return [
            'bundle' => [
                'resourceType' => 'Bundle',
                'meta' => ['profile' => [$this->options->profile(self::PROFILE_TRANSACTION)]],
                'type' => 'transaction',
                'entry' => [
                    self::entry($this->urn(), $this->submissionSet($patientUrl, $docRefUrl, $timestamp)),
                    self::entry($docRefUrl, $docRef),
                    self::entry($documentUrl, $document),
                    self::entry($patientUrl, $patient),
                ],
            ],
            'master_identifier' => $master,
            'document_identifier' => (string)($document['identifier']['value'] ?? ''),
            'document_url' => $documentUrl,
        ];
    }

    /** @return bool False when the sender (sourceId) value is empty, which blocks publishing. */
    public function hasSender(): bool
    {
        return $this->options->sourceValue !== '';
    }

    /**
     * @return array The Patient resource of the document.
     * @throws \InvalidArgumentException When the document has no Patient or more than one.
     */
    private static function documentPatient(array $document): array
    {
        $patients = [];
        foreach ((array)($document['entry'] ?? []) as $entry) {
            if (is_array($entry['resource'] ?? null) && ($entry['resource']['resourceType'] ?? null) === 'Patient') {
                $patients[] = $entry['resource'];
            }
        }
        if (count($patients) !== 1) {
            throw new \InvalidArgumentException('The document must hold exactly one Patient');
        }
        return $patients[0];
    }

    private function submissionSet(string $patientUrl, string $docRefUrl, string $timestamp): array
    {
        return [
            'resourceType' => 'List',
            'meta' => ['profile' => [$this->options->profile(self::PROFILE_LIST)]],
            'extension' => [[
                'url' => self::SOURCE_ID_EXTENSION,
                'valueIdentifier' => ['system' => $this->options->sourceSystem, 'value' => $this->options->sourceValue],
            ]],
            'status' => 'current',
            'mode' => 'working',
            'code' => ['coding' => [['system' => self::MHD_LIST_TYPES, 'code' => 'submissionset']]],
            'subject' => ['reference' => $patientUrl],
            'date' => $timestamp,
            'entry' => [['item' => ['reference' => $docRefUrl]]],
            'text' => ResourceFactory::narrative('Conjunto de envío de documentos (SubmissionSet)'),
        ];
    }

    private function documentReference(string $master, string $patientUrl, string $documentUrl, string $timestamp, ?string $replacesIndexId, ?array $docType): array
    {
        $type = $docType ?? ['profile' => self::PROFILE_DOCUMENT_REFERENCE, 'code' => IpsCodes::DOCUMENT_TYPE_CODE, 'display' => IpsCodes::DOCUMENT_TYPE_DISPLAY];
        $resource = [
            'resourceType' => 'DocumentReference',
            'meta' => ['profile' => [$this->options->profile($type['profile'])]],
            'masterIdentifier' => ['system' => self::URI_SYSTEM, 'value' => $master],
            'status' => 'current',
            'type' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, $type['code'], $type['display'])]],
            'subject' => ['reference' => $patientUrl],
            'date' => $timestamp,
        ];
        if ($this->options->sendOrganization && $this->options->orgValue !== '') {
            $org = [
                'identifier' => ['system' => $this->options->orgSystem, 'value' => $this->options->orgValue],
                'display' => $this->options->facilityName,
            ];
            $resource['author'] = [$org];
            $resource['custodian'] = $org;
        }
        if ($replacesIndexId !== null && $replacesIndexId !== '') {
            $resource['relatesTo'] = [['code' => 'replaces', 'target' => ['reference' => 'DocumentReference/' . $replacesIndexId]]];
        }
        $resource['content'] = [['attachment' => ['contentType' => self::CONTENT_TYPE, 'url' => $documentUrl]]];
        $resource['text'] = ResourceFactory::narrative('Metadatos del documento clínico');
        return $resource;
    }

    private static function entry(string $fullUrl, array $resource): array
    {
        return [
            'fullUrl' => $fullUrl,
            'resource' => $resource,
            'request' => ['method' => 'POST', 'url' => $resource['resourceType']],
        ];
    }

    private function urn(): string
    {
        return 'urn:uuid:' . ($this->uuid)();
    }
}
