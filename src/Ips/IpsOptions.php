<?php

/**
 * Settings the IPS builder and validator read, captured once per request
 * (D14: every value that may differ per hospital is a setting). Immutable.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
use OpenEMR\Modules\PahoOpenemrDorInter\Institution\InstitutionIdentity;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSections;

final class IpsOptions
{
    public const AUTHOR_BOTH = 'both';
    public const AUTHOR_PRACTITIONER = 'practitioner';
    public const AUTHOR_ORGANIZATION = 'organization';

    public const MEDS_BOTH = 'both';
    public const MEDS_LIST = 'list';
    public const MEDS_PRESCRIPTIONS = 'prescriptions';

    /**
     * @param string $profileBase          Setting profile_base_url, without trailing slash.
     * @param string $compositionProfile   CompositionDONPS or CompositionDO.
     * @param string $authorMode           AUTHOR_* constant.
     * @param string $medicationsSource    MEDS_* constant.
     * @param string $unmappedBehaviour    "block" or "text" (setting atc_unmapped_behaviour).
     * @param string $documentSystem       Bundle.identifier.system.
     * @param string $orgSystem            Organization.identifier.system.
     * @param string $orgValue             Organization.identifier.value; may be empty (reported).
     * @param string $orgType              HL7 organization-type code.
     * @param string $facilityName         Organization.name (OpenEMR Centros, else facility_name).
     * @param string $patientSystem        Identifier system of the cédula.
     * @param string $patientIdType        VSTipoIdentifPacDO code used when the link table has none.
     * @param string $cedulaField          ss, pubpid or module.
     * @param string $secondSurnameUrl     URL of the SegundoApellidoDO extension.
     * @param bool   $localValidation      Run the local rules on Validar.
     * @param string $validateUrl          Remote $validate URL; empty means none.
     * @param OptionalSections $optional   Optional IPS sections (issue 12); default all off (D8).
     * @throws \InvalidArgumentException When an enumerated value is unknown.
     */
    public function __construct(
        public readonly string $profileBase,
        public readonly string $compositionProfile,
        public readonly string $authorMode,
        public readonly string $medicationsSource,
        public readonly string $unmappedBehaviour,
        public readonly string $documentSystem,
        public readonly string $orgSystem,
        public readonly string $orgValue,
        public readonly string $orgType,
        public readonly string $facilityName,
        public readonly string $patientSystem,
        public readonly string $patientIdType,
        public readonly string $cedulaField,
        public readonly string $secondSurnameUrl,
        public readonly bool $localValidation,
        public readonly string $validateUrl,
        public readonly OptionalSections $optional = new OptionalSections()
    ) {
        if (!in_array($compositionProfile, IpsCodes::COMPOSITION_PROFILES, true)) {
            throw new \InvalidArgumentException('Unknown Composition profile ' . $compositionProfile);
        }
        if (!in_array($authorMode, [self::AUTHOR_BOTH, self::AUTHOR_PRACTITIONER, self::AUTHOR_ORGANIZATION], true)) {
            throw new \InvalidArgumentException('Unknown author mode ' . $authorMode);
        }
        if (!in_array($medicationsSource, [self::MEDS_BOTH, self::MEDS_LIST, self::MEDS_PRESCRIPTIONS], true)) {
            throw new \InvalidArgumentException('Unknown medications source ' . $medicationsSource);
        }
        if (!in_array($unmappedBehaviour, ['block', 'text'], true)) {
            throw new \InvalidArgumentException('Unknown unmapped behaviour ' . $unmappedBehaviour);
        }
    }

    /**
     * @param SettingsService $settings Module settings.
     * @return self Values of the IPS, institution, patient and ATC groups.
     * @throws \OutOfBoundsException When a setting is not declared.
     * @throws \InvalidArgumentException When a stored value is out of its options.
     */
    public static function fromSettings(SettingsService $settings): self
    {
        $text = static fn(string $key): string => trim((string)$settings->get($key));
        return new self(
            rtrim($text('profile_base_url'), '/'),
            $text('composition_profile'),
            $text('composition_author'),
            $text('medications_source'),
            $text('atc_unmapped_behaviour'),
            $text('document_identifier_system'),
            $text('org_identifier_system'),
            $text('org_identifier_value'),
            $text('org_type'),
            InstitutionIdentity::facilityName($settings),
            $text('patient_identifier_system'),
            $text('patient_identifier_type'),
            $text('patient_cedula_field'),
            $text('second_surname_extension_url'),
            (bool)$settings->get('local_validation'),
            $text('validate_url'),
            OptionalSections::fromSettings($settings)
        );
    }

    /**
     * @param string $name Profile name, for example PatientDO.
     * @return string Canonical URL for meta.profile.
     */
    public function profile(string $name): string
    {
        return $this->profileBase . '/' . $name;
    }

    /** @return bool True when Composition.author lists the practitioner. */
    public function authorIncludesPractitioner(): bool
    {
        return $this->authorMode !== self::AUTHOR_ORGANIZATION;
    }

    /** @return bool True when an unmapped medication blocks publishing. */
    public function blocksUnmapped(): bool
    {
        return $this->unmappedBehaviour === 'block';
    }
}
