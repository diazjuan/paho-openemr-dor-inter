<?php

/**
 * Builds the document Bundle of a case notification (BundleNotifDO) or of an
 * oncology document (BundleOncoDO) with only what the guide requires:
 * Composition first, Patient, Organization (author and custodian) and the
 * condition of the case in the one required section. Patient and
 * Organization are the same resources as in the IPS.
 *
 * The UUID source is injected so tests get a fixed Bundle.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Reports;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ResourceFactory;

final class ReportBuilder
{
    private IpsOptions $options;
    /** @var \Closure(): string */
    private \Closure $uuid;

    /**
     * @param IpsOptions    $options Profiles, identifier systems and organization settings.
     * @param \Closure|null $uuid    fn(): string returning a lowercase UUID; null uses random version 4 UUIDs.
     */
    public function __construct(IpsOptions $options, ?\Closure $uuid = null)
    {
        $this->options = $options;
        $this->uuid = $uuid ?? \Closure::fromCallable([IpsBuilder::class, 'randomUuid']);
    }

    /**
     * @param string $kind      ReportCodes::ECR or ReportCodes::ONCO.
     * @param array  $patient   Patient array of ChartAssembler::patient().
     * @param array  $case      ReportInput::fromRequest() result: code, title, verification, recorded,
     *                          onset, topography_code, topography_display.
     * @param string $timestamp Document time, ISO 8601 with offset.
     * @return array Bundle (type document).
     * @throws \InvalidArgumentException When the kind is unknown.
     */
    public function build(string $kind, array $patient, array $case, string $timestamp): array
    {
        $k = ReportCodes::kind($kind);
        $patientRef = $this->urn();
        $orgRef = $this->urn();
        $conditionRef = $this->urn();
        $condition = $kind === ReportCodes::ECR
            ? $this->caseCondition($case, $patientRef)
            : $this->cancerCondition($case, $patientRef);
        $composition = $this->composition($k, $patient, $patientRef, $orgRef, $conditionRef, $case, $timestamp);
        $entries = [
            [$this->urn(), $composition],
            [$patientRef, ResourceFactory::patient($patient, $this->options)],
            [$orgRef, ResourceFactory::organization($this->options)],
            [$conditionRef, $condition],
        ];
        return [
            'resourceType' => 'Bundle',
            'meta' => ['profile' => [$this->options->profile($k['bundle'])]],
            'identifier' => ['system' => $this->options->documentSystem, 'value' => ($this->uuid)()],
            'type' => 'document',
            'timestamp' => $timestamp,
            'entry' => array_map(static fn(array $e): array => ['fullUrl' => $e[0], 'resource' => $e[1]], $entries),
        ];
    }

    private function composition(array $k, array $patient, string $patientRef, string $orgRef, string $conditionRef, array $case, string $timestamp): array
    {
        $name = trim(implode(' ', $patient['given']) . ' ' . $patient['family'] . ' ' . ($patient['second_surname'] ?? ''));
        $title = $k['title'] . ': ' . $case['title'] . ' - ' . $name;
        $sectionCode = ResourceFactory::coding(ReportCodes::codeSystem($this->options->profileBase, $k['section_system']), $k['section_code'], $k['section_display']);
        return [
            'resourceType' => 'Composition',
            'meta' => ['profile' => [$this->options->profile($k['composition'])]],
            'status' => 'final',
            'type' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, $k['code'], $k['display'])]],
            'subject' => ['reference' => $patientRef],
            'date' => $timestamp,
            'author' => [['reference' => $orgRef]],
            'title' => $title,
            'custodian' => ['reference' => $orgRef],
            'section' => [[
                'title' => $k['section_title'],
                'code' => ['coding' => [$sectionCode]],
                'text' => ResourceFactory::narrative(self::caseText($case)),
                'entry' => [['reference' => $conditionRef]],
            ]],
            'text' => ResourceFactory::narrative($title),
        ];
    }

    private function caseCondition(array $case, string $patientRef): array
    {
        $category = ResourceFactory::coding(ReportCodes::codeSystem($this->options->profileBase, ReportCodes::ECR_CATEGORY_SYSTEM), ReportCodes::ECR_CATEGORY_CODE);
        $resource = $this->condition('condition_ecr', $case, $category, $patientRef);
        return $resource;
    }

    private function cancerCondition(array $case, string $patientRef): array
    {
        $category = ResourceFactory::coding(ReportCodes::ONCO_CATEGORY_SYSTEM, ReportCodes::ONCO_CATEGORY_CODE);
        $resource = $this->condition('condition_onco', $case, $category, $patientRef);
        $site = ResourceFactory::coding(ReportCodes::ICDO3_SYSTEM, $case['topography_code'], $case['topography_display'] !== '' ? $case['topography_display'] : null);
        // bodySite follows code in FHIR element order.
        $out = [];
        foreach ($resource as $key => $value) {
            $out[$key] = $value;
            if ($key === 'code') {
                $out['bodySite'] = [['coding' => [$site]]];
            }
        }
        return $out;
    }

    /** Condition elements shared by both kinds, in FHIR element order. */
    private function condition(string $which, array $case, array $category, string $patientRef): array
    {
        $profile = $which === 'condition_ecr' ? ReportCodes::KINDS[ReportCodes::ECR]['condition'] : ReportCodes::KINDS[ReportCodes::ONCO]['condition'];
        $resource = [
            'resourceType' => 'Condition',
            'meta' => ['profile' => [$this->options->profile($profile)]],
            'clinicalStatus' => ['coding' => [ResourceFactory::coding(IpsCodes::CONDITION_CLINICAL_SYSTEM, 'active')]],
            'verificationStatus' => ['coding' => [ResourceFactory::coding(IpsCodes::CONDITION_VERIFICATION_SYSTEM, $case['verification'])]],
            'category' => [['coding' => [$category]]],
            'code' => ['coding' => [ResourceFactory::coding(ReportCodes::ICD10_SYSTEM, $case['code'])], 'text' => $case['title']],
            'subject' => ['reference' => $patientRef],
        ];
        if ($case['onset'] !== '') {
            $resource['onsetDateTime'] = $case['onset'];
        }
        $resource['recordedDate'] = $case['recorded'];
        $resource['text'] = ResourceFactory::narrative(self::caseText($case));
        return $resource;
    }

    private static function caseText(array $case): string
    {
        $text = $case['title'] . ' (' . $case['code'] . ')';
        if (($case['topography_code'] ?? '') !== '') {
            $text .= ', topografía ' . $case['topography_code'] . (($case['topography_display'] ?? '') !== '' ? ' ' . $case['topography_display'] : '');
        }
        return $text . '.';
    }

    private function urn(): string
    {
        return 'urn:uuid:' . ($this->uuid)();
    }
}
