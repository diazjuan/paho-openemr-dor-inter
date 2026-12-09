<?php

/**
 * Settings the ITI-65 transaction and the history read, captured once per
 * request (D14). Immutable.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
use OpenEMR\Modules\PahoOpenemrDorInter\Institution\InstitutionIdentity;

final class PublishOptions
{
    /**
     * @param string $profileBase      Setting profile_base_url, without trailing slash.
     * @param string $sourceSystem     SubmissionSet sourceId system (source_id_system).
     * @param string $sourceValue      SubmissionSet sourceId value (source_id_value); empty blocks publishing.
     * @param string $orgSystem        Organization identifier system.
     * @param string $orgValue         Organization identifier value; empty leaves author and custodian out.
     * @param string $facilityName     Display of the organization reference (OpenEMR Centros, else facility_name).
     * @param bool   $sendOrganization Setting publish_docref_org.
     * @param int    $historyRows      Setting publish_history_rows, 1 to 100.
     * @throws \InvalidArgumentException When historyRows is out of range.
     */
    public function __construct(
        public readonly string $profileBase,
        public readonly string $sourceSystem,
        public readonly string $sourceValue,
        public readonly string $orgSystem,
        public readonly string $orgValue,
        public readonly string $facilityName,
        public readonly bool $sendOrganization,
        public readonly int $historyRows
    ) {
        if ($historyRows < 1 || $historyRows > 100) {
            throw new \InvalidArgumentException('History rows must be 1 to 100');
        }
    }

    /**
     * @param SettingsService $settings Module settings.
     * @return self
     * @throws \OutOfBoundsException When a setting is not declared.
     */
    public static function fromSettings(SettingsService $settings): self
    {
        $text = static fn(string $key): string => trim((string)$settings->get($key));
        return new self(
            rtrim($text('profile_base_url'), '/'),
            $text('source_id_system'),
            $text('source_id_value'),
            $text('org_identifier_system'),
            $text('org_identifier_value'),
            InstitutionIdentity::facilityName($settings),
            (bool)$settings->get('publish_docref_org'),
            (int)$settings->get('publish_history_rows')
        );
    }

    /**
     * @param string $name Profile name, for example ListDO.
     * @return string Canonical URL for meta.profile.
     */
    public function profile(string $name): string
    {
        return $this->profileBase . '/' . $name;
    }
}
