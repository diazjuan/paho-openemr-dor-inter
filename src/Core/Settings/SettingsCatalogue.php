<?php

/**
 * The merged, validated list of setting definitions from every feature.
 *
 * Features declare settings in features/<NN-slug>/settings.php. This class
 * checks each definition once, rejects duplicates, and orders groups and
 * settings for the Configuración page. A broken definition is a programming
 * error, so it throws instead of being skipped.
 *
 * Definition shape (one setting):
 *   key        string, /^[a-z][a-z0-9_]{1,48}$/, unique across features
 *   group      id of a declared group
 *   label      English source label, translated with xl() at render time
 *   type       text | url | uri | path | int | bool | select | multiselect | secret
 *   default    string|int|bool, the guide default (D13, D14)
 *   help       optional English help text
 *   order      optional int, position inside the group (default 100)
 *   options    select and multiselect: [stored value => English label]
 *   min, max   int only: inclusive bounds
 *   max_length text only: default 255
 *   pattern    text only: optional PCRE the value must match
 *   pattern_message text only: English error shown when pattern fails
 *   contains   path only: substring the path must keep, for example "{id}"
 *   required   optional bool, default false
 *   overridable optional bool: a later feature may declare the same key and
 *              its definition replaces this one (see below)
 *   hidden     optional bool, default false: not shown on the Configuración
 *              page; its value is never changed by Save or Restore there
 *
 * Presentation overlay (issue 21): a feature may also return
 *   'hidden' => list of declared keys to hide, and
 *   'help'   => [declared key => new English help, "" for none].
 * Overlays apply after every feature declared its settings, so they also
 * reach a definition replaced by a later feature. An unknown key throws.
 *
 * Catalogue-wide definitions (feature 02-settings) declare settings ahead of
 * the feature that uses them, so a hospital can set every value before the
 * feature ships (D14). Those definitions carry 'overridable' => true and their
 * groups carry 'shared' => true. When the feature that uses a setting is built
 * and declares the same key, its definition wins; when it declares a group id
 * that is already shared, the first declaration is kept and the later one is
 * ignored. Any other duplicate is a programming error and throws.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

final class SettingsCatalogue
{
    public const TYPES = ['text', 'url', 'uri', 'path', 'int', 'bool', 'select', 'multiselect', 'secret'];

    /** Separator of the stored value of a multiselect setting. */
    public const LIST_SEPARATOR = ',';
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{1,48}$/';
    public const DEFAULT_ORDER = 100;

    /** @var array<string, array> Group id => group definition, sorted. */
    private array $groups = [];

    /** @var array<string, array> Setting key => setting definition, sorted. */
    private array $settings = [];

    /**
     * Build the catalogue from the arrays returned by each settings.php.
     *
     * @param array<string, array> $featureArrays Feature folder => ['groups' => [...], 'settings' => [...]].
     * @return self
     * @throws \LogicException On an invalid or duplicate definition.
     */
    public static function fromFeatureArrays(array $featureArrays): self
    {
        $catalogue = new self();
        foreach ($featureArrays as $feature => $data) {
            foreach ($data['groups'] ?? [] as $group) {
                $catalogue->addGroup((string)$feature, $group);
            }
        }
        foreach ($featureArrays as $feature => $data) {
            foreach ($data['settings'] ?? [] as $setting) {
                $catalogue->addSetting((string)$feature, $setting);
            }
        }
        foreach ($featureArrays as $feature => $data) {
            $catalogue->applyPresentation((string)$feature, $data);
        }
        $catalogue->sort();
        return $catalogue;
    }

    /**
     * @return array<string, array> Group id => definition, in display order.
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @return array<string, array> Setting key => definition, grouped and in display order.
     */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * @param string $key Setting key.
     * @return array The definition.
     * @throws \OutOfBoundsException When the key is not declared.
     */
    public function definition(string $key): array
    {
        if (!isset($this->settings[$key])) {
            throw new \OutOfBoundsException('Unknown setting: ' . $key);
        }
        return $this->settings[$key];
    }

    /**
     * @param string $key Setting key.
     * @return bool True when some feature declares it.
     */
    public function has(string $key): bool
    {
        return isset($this->settings[$key]);
    }

    /**
     * Settings of one group, in display order.
     *
     * @param string $groupId Group id.
     * @return array<string, array> Setting key => definition.
     */
    public function settingsOfGroup(string $groupId): array
    {
        return array_filter($this->settings, static fn(array $s): bool => $s['group'] === $groupId);
    }

    /**
     * Settings of one group shown on the Configuración page, in display order.
     *
     * @param string $groupId Group id.
     * @return array<string, array> Setting key => definition; empty when every setting is hidden.
     */
    public function visibleSettingsOfGroup(string $groupId): array
    {
        return array_filter($this->settingsOfGroup($groupId), static fn(array $s): bool => !$s['hidden']);
    }

    /**
     * Apply the 'hidden' and 'help' overlay of one feature (issue 21).
     *
     * @throws \LogicException When the overlay is malformed or names an unknown key.
     */
    private function applyPresentation(string $feature, array $data): void
    {
        $hidden = $data['hidden'] ?? [];
        $help = $data['help'] ?? [];
        if (!is_array($hidden) || !is_array($help)) {
            throw new \LogicException("Presentation overlay of feature $feature must be arrays");
        }
        foreach ($hidden as $key) {
            if (!is_string($key) || !isset($this->settings[$key])) {
                throw new \LogicException("Feature $feature hides an unknown setting");
            }
            $this->settings[$key]['hidden'] = true;
        }
        foreach ($help as $key => $text) {
            if (!is_string($key) || !isset($this->settings[$key]) || !is_string($text)) {
                throw new \LogicException("Feature $feature changes the help of an unknown setting");
            }
            $this->settings[$key]['help'] = $text;
        }
    }

    private function addGroup(string $feature, mixed $group): void
    {
        if (!is_array($group) || !is_string($group['id'] ?? null) || preg_match(self::KEY_PATTERN, $group['id']) !== 1) {
            throw new \LogicException("Invalid settings group in feature $feature");
        }
        if (isset($this->groups[$group['id']]) && !empty($this->groups[$group['id']]['shared'])) {
            return;
        }
        if (isset($this->groups[$group['id']])) {
            throw new \LogicException("Duplicate settings group '{$group['id']}' in feature $feature");
        }
        if (!is_string($group['label'] ?? null) || $group['label'] === '') {
            throw new \LogicException("Settings group '{$group['id']}' needs a label");
        }
        $group['order'] = (int)($group['order'] ?? self::DEFAULT_ORDER);
        $group['description'] = (string)($group['description'] ?? '');
        $group['feature'] = $feature;
        $this->groups[$group['id']] = $group;
    }

    private function addSetting(string $feature, mixed $setting): void
    {
        if (!is_array($setting) || !is_string($setting['key'] ?? null) || preg_match(self::KEY_PATTERN, $setting['key']) !== 1) {
            throw new \LogicException("Invalid setting key in feature $feature");
        }
        $key = $setting['key'];
        if (isset($this->settings[$key]) && empty($this->settings[$key]['overridable'])) {
            throw new \LogicException("Duplicate setting '$key' in feature $feature");
        }
        if (!isset($this->groups[$setting['group'] ?? ''])) {
            throw new \LogicException("Setting '$key' refers to an unknown group");
        }
        if (!in_array($setting['type'] ?? null, self::TYPES, true)) {
            throw new \LogicException("Setting '$key' has an unknown type");
        }
        if (!is_string($setting['label'] ?? null) || $setting['label'] === '') {
            throw new \LogicException("Setting '$key' needs a label");
        }
        if (in_array($setting['type'], ['select', 'multiselect'], true) && (empty($setting['options']) || !is_array($setting['options']))) {
            throw new \LogicException("Select setting '$key' needs options");
        }
        // "@" silences the warning of a broken pattern; the false result is acted on below.
        if (isset($setting['pattern']) && (!is_string($setting['pattern']) || @preg_match($setting['pattern'], '') === false)) {
            throw new \LogicException("Setting '$key' has an invalid pattern");
        }
        $this->settings[$key] = $this->normalise($feature, $setting);
    }

    private function normalise(string $feature, array $setting): array
    {
        $setting['default'] ??= ($setting['type'] === 'bool' ? false : '');
        $setting['help'] = (string)($setting['help'] ?? '');
        $setting['order'] = (int)($setting['order'] ?? self::DEFAULT_ORDER);
        $setting['required'] = (bool)($setting['required'] ?? false);
        $setting['feature'] = $feature;
        if ($setting['type'] === 'select' && !array_key_exists((string)$setting['default'], $setting['options'])) {
            throw new \LogicException("Default of '{$setting['key']}' is not one of its options");
        }
        if ($setting['type'] === 'multiselect') {
            $values = $setting['default'] === '' ? [] : explode(self::LIST_SEPARATOR, (string)$setting['default']);
            if (array_diff($values, array_map('strval', array_keys($setting['options']))) !== []) {
                throw new \LogicException("Default of '{$setting['key']}' is not a subset of its options");
            }
        }
        $setting['overridable'] = (bool)($setting['overridable'] ?? false);
        $setting['hidden'] = (bool)($setting['hidden'] ?? false);
        return $setting;
    }

    private function sort(): void
    {
        uasort($this->groups, static fn(array $a, array $b): int => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);
        $groupRank = array_flip(array_keys($this->groups));
        uasort(
            $this->settings,
            static fn(array $a, array $b): int =>
                [$groupRank[$a['group']], $a['order'], $a['key']] <=> [$groupRank[$b['group']], $b['order'], $b['key']]
        );
    }
}
