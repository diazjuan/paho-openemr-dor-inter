<?php

/**
 * Local validation of an IPS document Bundle against the rules of the
 * national profiles (ig-0.2.2/profile-rules.txt) and the IPS base rules they
 * inherit (F5 step 4). It checks what the module can get wrong: structure,
 * required elements, meta.profile, references, and the required value sets
 * VSTipoIdentifPacDO, VSTipoIdentifProfDO and VSEspecialidadDO. It is not a
 * full FHIR validator; the remote $validate and the HL7 validator CLI are.
 *
 * Issue shape matches OperationOutcomeParser: severity (error|warning),
 * code (FHIR issue type), diagnostics (English source for xl()),
 * expression (FHIRPath-like location), plus value (offending value or "").
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalResourceRules;

final class IpsValidator
{
    public const ERROR = 'error';
    public const WARNING = 'warning';

    /** Entries checked; a document beyond this is reported, not walked. */
    public const MAX_ENTRIES = 1000;

    private const URN_UUID = '/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private IpsOptions $options;
    /** @var list<array> */
    private array $issues = [];

    public function __construct(IpsOptions $options)
    {
        $this->options = $options;
    }

    /**
     * @param array $bundle Decoded document Bundle.
     * @return list<array{severity: string, code: string, diagnostics: string, expression: string, value: string}>
     *         Empty when nothing was found.
     */
    public function validate(array $bundle): array
    {
        $this->issues = [];
        $this->checkBundle($bundle);
        $entries = is_array($bundle['entry'] ?? null) ? array_values($bundle['entry']) : [];
        if (count($entries) > self::MAX_ENTRIES) {
            $this->add(self::ERROR, 'too-costly', 'The document has too many entries to check.', 'Bundle.entry');
            return $this->issues;
        }
        $fullUrls = $this->checkEntries($entries);
        foreach ($entries as $i => $entry) {
            $this->checkResource(is_array($entry['resource'] ?? null) ? $entry['resource'] : [], 'Bundle.entry[' . $i . '].resource', $fullUrls);
        }
        return $this->issues;
    }

    /**
     * @param list<array> $issues Result of validate() or a parsed OperationOutcome.
     * @return int Number of error or fatal issues.
     */
    public static function errorCount(array $issues): int
    {
        return count(array_filter($issues, static fn(array $i): bool => in_array($i['severity'] ?? '', ['error', 'fatal'], true)));
    }

    private function checkBundle(array $bundle): void
    {
        $this->checkProfile($bundle, 'Bundle', IpsCodes::PROFILE_BUNDLE);
        if (($bundle['type'] ?? '') !== 'document') {
            $this->add(self::ERROR, 'value', 'Bundle.type must be document.', 'Bundle.type', (string)($bundle['type'] ?? ''));
        }
        $identifier = is_array($bundle['identifier'] ?? null) ? $bundle['identifier'] : [];
        if (($identifier['system'] ?? '') === '' || ($identifier['value'] ?? '') === '') {
            $this->add(self::ERROR, 'required', 'Bundle.identifier needs a system and a value.', 'Bundle.identifier');
        } elseif ($identifier['system'] !== $this->options->documentSystem) {
            $this->add(self::WARNING, 'value', 'Bundle.identifier.system differs from the document identifier system setting.', 'Bundle.identifier.system', (string)$identifier['system']);
        }
        if (($bundle['timestamp'] ?? '') === '') {
            $this->add(self::ERROR, 'required', 'Bundle.timestamp is required.', 'Bundle.timestamp');
        }
    }

    /**
     * @return array<string, string> fullUrl => resourceType.
     */
    private function checkEntries(array $entries): array
    {
        $fullUrls = [];
        $counts = [];
        foreach ($entries as $i => $entry) {
            $fullUrl = (string)($entry['fullUrl'] ?? '');
            $type = (string)($entry['resource']['resourceType'] ?? '');
            if (preg_match(self::URN_UUID, $fullUrl) !== 1) {
                $this->add(self::ERROR, 'value', 'Every entry needs a urn:uuid fullUrl.', 'Bundle.entry[' . $i . '].fullUrl', $fullUrl);
            }
            if ($type === '') {
                $this->add(self::ERROR, 'required', 'Every entry needs a resource.', 'Bundle.entry[' . $i . '].resource');
            }
            $fullUrls[$fullUrl] = $type;
            $counts[$type] = ($counts[$type] ?? 0) + 1;
        }
        if (($entries[0]['resource']['resourceType'] ?? '') !== 'Composition') {
            $this->add(self::ERROR, 'structure', 'The Composition must be the first entry.', 'Bundle.entry[0]');
        }
        $required = ['Composition' => 'The document needs exactly one Composition.', 'Patient' => 'The document needs exactly one Patient.'];
        foreach ($required as $type => $message) {
            if (($counts[$type] ?? 0) !== 1) {
                $this->add(self::ERROR, 'required', $message, 'Bundle.entry');
            }
        }
        if (($counts['Organization'] ?? 0) < 1) {
            $this->add(self::ERROR, 'required', 'The document needs an Organization.', 'Bundle.entry');
        }
        return $fullUrls;
    }

    private function checkResource(array $resource, string $path, array $fullUrls): void
    {
        $type = (string)($resource['resourceType'] ?? '');
        $profile = $type === 'Composition' ? $this->options->compositionProfile : (IpsCodes::PROFILE_BY_TYPE[$type] ?? null);
        if ($profile !== null) {
            $this->checkProfile($resource, $path, $profile);
        } elseif (empty($resource['meta']['profile'])) {
            $this->add(self::ERROR, 'required', 'Every resource must declare meta.profile.', $path . '.meta.profile');
        }
        $this->checkReferences($resource, $path, $fullUrls, 0);
        match ($type) {
            'Composition' => IpsResourceRules::composition($this, $resource, $path),
            'Patient' => IpsResourceRules::patient($this, $resource, $path),
            'Practitioner' => IpsResourceRules::practitioner($this, $resource, $path),
            'Organization' => IpsResourceRules::organization($this, $resource, $path),
            'Condition', 'AllergyIntolerance' => IpsResourceRules::clinical($this, $resource, $path),
            'MedicationStatement' => IpsResourceRules::medication($this, $resource, $path),
            'Immunization' => OptionalResourceRules::immunization($this, $resource, $path),
            'Observation' => OptionalResourceRules::observation($this, $resource, $path),
            default => null,
        };
    }

    private function checkProfile(array $resource, string $path, string $name): void
    {
        $profiles = $resource['meta']['profile'] ?? [];
        if (!is_array($profiles) || $profiles === []) {
            $this->add(self::ERROR, 'required', 'Every resource must declare meta.profile.', $path . '.meta.profile');
            return;
        }
        if (!in_array($this->options->profile($name), $profiles, true)) {
            $this->add(self::ERROR, 'value', 'meta.profile does not name the expected national profile.', $path . '.meta.profile', $this->options->profile($name));
        }
    }

    /**
     * Every "reference" inside the resource must point at an entry of the Bundle.
     * Depth is bounded by the shape of the resources the builder writes.
     */
    private function checkReferences(array $node, string $path, array $fullUrls, int $depth): void
    {
        if ($depth > 8) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === 'reference' && is_string($value) && !isset($fullUrls[$value])) {
                $this->add(self::ERROR, 'not-found', 'A reference does not resolve inside the document.', $path, $value);
            } elseif (is_array($value)) {
                $this->checkReferences($value, $path . (is_int($key) ? '[' . $key . ']' : '.' . $key), $fullUrls, $depth + 1);
            }
        }
    }

    /**
     * Record one issue. Public for IpsResourceRules.
     *
     * @param string $severity    ERROR or WARNING.
     * @param string $code        FHIR issue type code.
     * @param string $diagnostics English source text.
     * @param string $expression  Location.
     * @param string $value       Offending value, "" when none.
     */
    public function add(string $severity, string $code, string $diagnostics, string $expression, string $value = ''): void
    {
        $this->issues[] = ['severity' => $severity, 'code' => $code, 'diagnostics' => $diagnostics, 'expression' => $expression, 'value' => $value];
    }
}
