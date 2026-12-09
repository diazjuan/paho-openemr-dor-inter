<?php

/**
 * Builds the identity resources of the IPS: PatientDO, PractitionerDO and
 * OrganizationDO (spec "FHIR Mapping"). Pure: arrays in, FHIR arrays out.
 * Empty values are left out instead of being sent as empty strings, which
 * FHIR forbids.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

final class ResourceFactory
{
    /**
     * @param array      $patient Patient array from ChartAssembler::patient().
     * @param IpsOptions $options Profiles and extension URL.
     * @return array Patient resource. identifier is absent when the chart has no national identifier.
     */
    public static function patient(array $patient, IpsOptions $options): array
    {
        $resource = ['resourceType' => 'Patient', 'meta' => ['profile' => [$options->profile(IpsCodes::PROFILE_PATIENT)]]];
        $id = $patient['identifier'];
        if ($id !== null) {
            $type = (string)$id['type'];
            $resource['identifier'] = [[
                'type' => ['coding' => [self::coding(IpsCodes::ID_TYPE_SYSTEM, $type, IpsCodes::PATIENT_ID_TYPES[$type] ?? null)]],
                'system' => $id['system'],
                'value' => $id['value'],
            ]];
        }
        $resource['name'] = [self::name($patient['family'], $patient['given'], $patient['second_surname'], $options)];
        $telecom = self::telecom($patient['phone'], $patient['email']);
        if ($telecom !== []) {
            $resource['telecom'] = $telecom;
        }
        $resource['gender'] = $patient['gender'];
        if ($patient['birth_date'] !== '') {
            $resource['birthDate'] = $patient['birth_date'];
        }
        $address = self::address($patient['address']);
        if ($address !== []) {
            $resource['address'] = [$address];
        }
        $resource['text'] = self::narrative('Paciente: ' . trim(implode(' ', $patient['given']) . ' ' . $patient['family'] . ' ' . ($patient['second_surname'] ?? '')));
        return $resource;
    }

    /**
     * @param array      $profile PractitionerProfileService::profile() result.
     * @param IpsOptions $options Profiles and extension URL.
     * @return array Practitioner resource. identifier is absent when the profile has none;
     *               its system is always the setting of its type (CORE-004).
     */
    public static function practitioner(array $profile, IpsOptions $options): array
    {
        $resource = ['resourceType' => 'Practitioner', 'meta' => ['profile' => [$options->profile(IpsCodes::PROFILE_PRACTITIONER)]]];
        $id = $profile['identifier'] ?? null;
        if (is_array($id)) {
            $resource['identifier'] = [[
                'type' => ['coding' => [self::coding((string)$id['type_system'], (string)$id['type'], IpsCodes::ID_TYPE_DISPLAY[(string)$id['type']] ?? (string)$id['type_display'])]],
                'system' => (string)$id['system'],
                'value' => (string)$id['value'],
            ]];
        }
        $given = preg_split('/\s+/u', trim((string)($profile['given'] ?? ''))) ?: [];
        $second = $profile['second_surname'] ?? null;
        $family = ChartAssembler::familyWithoutSecond((string)($profile['family'] ?? ''), (string)$second);
        $resource['name'] = [self::name($family, array_values(array_filter($given, 'strlen')), $second, $options)];
        $resource['text'] = self::narrative('Profesional: ' . trim(implode(' ', $given) . ' ' . $family . ' ' . (string)$second));
        $specialty = $profile['specialty'] ?? null;
        if (is_array($specialty) && ($specialty['code'] ?? '') !== '') {
            $resource['qualification'] = [['code' => ['coding' => [
                self::coding((string)$specialty['system'], (string)$specialty['code'], (string)$specialty['display']),
            ]]]];
        }
        $text = $resource['text'];
        unset($resource['text']);
        return $resource + ['text' => $text];
    }

    /**
     * @param IpsOptions $options Institution settings.
     * @return array Organization resource. identifier.value is absent when the setting is empty.
     */
    public static function organization(IpsOptions $options): array
    {
        $identifier = ['system' => $options->orgSystem];
        if ($options->orgValue !== '') {
            $identifier['value'] = $options->orgValue;
        }
        $resource = [
            'resourceType' => 'Organization',
            'meta' => ['profile' => [$options->profile(IpsCodes::PROFILE_ORGANIZATION)]],
            'identifier' => [$identifier],
            'active' => true,
            'type' => [['coding' => [self::coding(IpsCodes::ORG_TYPE_SYSTEM, $options->orgType, IpsCodes::ORG_TYPE_DISPLAY[$options->orgType] ?? null)]]],
        ];
        if ($options->facilityName !== '') {
            $resource['name'] = $options->facilityName;
            $resource['text'] = self::narrative($options->facilityName);
        }
        return $resource;
    }

    /**
     * @param string $text Plain text, escaped here.
     * @return array Narrative with status generated and an XHTML div.
     */
    public static function narrative(string $text): array
    {
        $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return ['status' => 'generated', 'div' => '<div xmlns="http://www.w3.org/1999/xhtml"><p>' . $escaped . '</p></div>'];
    }

    /**
     * @return array Coding with display only when known.
     */
    public static function coding(string $system, string $code, ?string $display = null): array
    {
        $coding = ['system' => $system, 'code' => $code];
        if ($display !== null && $display !== '') {
            $coding['display'] = $display;
        }
        return $coding;
    }

    private static function name(string $family, array $given, ?string $secondSurname, IpsOptions $options): array
    {
        $name = [];
        if ($secondSurname !== null && $secondSurname !== '') {
            $name['extension'] = [['url' => $options->secondSurnameUrl, 'valueString' => $secondSurname]];
        }
        if ($family !== '') {
            $name['family'] = $family;
        }
        if ($given !== []) {
            $name['given'] = $given;
        }
        return $name;
    }

    private static function telecom(string $phone, string $email): array
    {
        $telecom = [];
        if ($phone !== '') {
            $telecom[] = ['system' => 'phone', 'value' => $phone];
        }
        if ($email !== '') {
            $telecom[] = ['system' => 'email', 'value' => $email];
        }
        return $telecom;
    }

    private static function address(array $address): array
    {
        $out = [];
        if ($address['line'] !== '') {
            $out['line'] = [$address['line']];
        }
        $map = ['city' => 'city', 'state' => 'state', 'postal_code' => 'postalCode', 'country' => 'country'];
        foreach ($map as $from => $to) {
            if ($address[$from] !== '') {
                $out[$to] = $address[$from];
            }
        }
        return $out;
    }
}
