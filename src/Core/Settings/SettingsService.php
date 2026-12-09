<?php

/**
 * Reads and writes module settings with their guide defaults.
 *
 * The only class that knows how a setting is stored. Every other class asks
 * for a typed value by key. Unset or unreadable values fall back to the
 * declared default, so a fresh install follows the guide (D13, D14).
 * Secrets are write-only: they can be set or cleared, and read back only by
 * code that needs them (DorHttpClient), never for display.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;

final class SettingsService
{
    private SettingsCatalogue $catalogue;
    private SettingsStore $store;
    private SecretCipher $cipher;

    /** @var array<string, string>|null Raw stored values, loaded once per instance. */
    private ?array $raw = null;

    public function __construct(SettingsCatalogue $catalogue, SettingsStore $store, SecretCipher $cipher)
    {
        $this->catalogue = $catalogue;
        $this->store = $store;
        $this->cipher = $cipher;
    }

    public function catalogue(): SettingsCatalogue
    {
        return $this->catalogue;
    }

    /**
     * Typed value of a setting, or its default when unset.
     *
     * @param string $key Declared setting key.
     * @return string|int|bool bool for type bool, int for type int, string otherwise.
     *         A secret that cannot be decrypted reads as "" and is logged by key only.
     * @throws \OutOfBoundsException When the key is not declared.
     */
    public function get(string $key): string|int|bool
    {
        $definition = $this->catalogue->definition($key);
        $raw = $this->rawValues();
        if (!array_key_exists($key, $raw)) {
            return $this->cast($definition, $definition['default']);
        }
        if ($definition['type'] === 'secret') {
            return $this->decryptSecret($key, $raw[$key]);
        }
        return $this->cast($definition, $raw[$key]);
    }

    /**
     * Items of a multiselect setting, in option order.
     *
     * @param string $key Declared multiselect key.
     * @return list<string> Selected option values; empty when none.
     * @throws \OutOfBoundsException When the key is not declared.
     * @throws \InvalidArgumentException When the setting is not a multiselect.
     */
    public function getList(string $key): array
    {
        if ($this->catalogue->definition($key)['type'] !== 'multiselect') {
            throw new \InvalidArgumentException('Not a multiselect setting: ' . $key);
        }
        $value = (string)$this->get($key);
        return $value === '' ? [] : explode(SettingsCatalogue::LIST_SEPARATOR, $value);
    }

    /**
     * Put every setting of one group back to its declared default.
     *
     * Secrets are left as they are: a guide default cannot replace a
     * credential, and clearing one is a separate, explicit action.
     *
     * @param string $groupId     Declared group id.
     * @param bool   $visibleOnly True for the Configuración page: settings hidden
     *                            from it (issue 21) keep their stored value.
     * @return list<string> Keys whose stored value changed.
     * @throws \OutOfBoundsException When the group is not declared.
     * @throws \RuntimeException When the store fails.
     */
    public function restoreDefaults(string $groupId, bool $visibleOnly = false): array
    {
        if (!isset($this->catalogue->groups()[$groupId])) {
            throw new \OutOfBoundsException('Unknown settings group: ' . $groupId);
        }
        $raw = $this->rawValues();
        $changed = [];
        $definitions = $visibleOnly ? $this->catalogue->visibleSettingsOfGroup($groupId) : $this->catalogue->settingsOfGroup($groupId);
        foreach ($definitions as $key => $definition) {
            if ($definition['type'] === 'secret') {
                continue;
            }
            $default = self::storedForm($definition['default']);
            if (!array_key_exists($key, $raw) || $raw[$key] === $default) {
                continue;
            }
            $this->store->write($key, $default);
            $changed[] = $key;
        }
        $this->raw = null;
        return $changed;
    }

    /**
     * @param string $key Declared secret key.
     * @return bool True when a non-empty secret is stored.
     */
    public function isSecretSet(string $key): bool
    {
        $raw = $this->rawValues();
        return ($raw[$key] ?? '') !== '';
    }

    /**
     * Validate submitted values for some groups without saving.
     *
     * @param array<string, string> $input    Setting key => submitted string.
     * @param list<string>          $groupIds Groups shown on the submitted form.
     * @return array<string, string> Setting key => English error message; empty when valid.
     */
    public function validate(array $input, array $groupIds): array
    {
        return $this->check($input, $groupIds)['errors'];
    }

    /**
     * Validate and store the settings of the given groups. Nothing is stored
     * when any value is invalid.
     *
     * A blank secret keeps the stored secret; a key listed in $clearSecrets
     * removes it. Keys in $readOnly are validated like the others but never
     * written.
     *
     * @param array<string, string> $input        Setting key => submitted string.
     * @param list<string>          $groupIds     Groups shown on the submitted form.
     * @param list<string>          $clearSecrets Secret keys the user asked to clear.
     * @param list<string>          $readOnly     Keys to validate without storing.
     * @return array{errors: array<string, string>, changed: list<string>}
     * @throws \RuntimeException When the store or the cipher fails.
     */
    public function save(array $input, array $groupIds, array $clearSecrets = [], array $readOnly = []): array
    {
        $checked = $this->check($input, $groupIds);
        if ($checked['errors'] !== []) {
            return ['errors' => $checked['errors'], 'changed' => []];
        }
        $changed = [];
        $raw = $this->rawValues();
        foreach ($checked['values'] as $key => $value) {
            if (in_array($key, $readOnly, true)) {
                continue;
            }
            $isSecret = $this->catalogue->definition($key)['type'] === 'secret';
            if ($isSecret && in_array($key, $clearSecrets, true)) {
                $stored = '';
            } elseif ($isSecret) {
                if ($value === '') {
                    continue;
                }
                $stored = $this->cipher->encrypt($value);
            } else {
                $stored = $value;
            }
            if (($raw[$key] ?? null) === $stored) {
                continue;
            }
            $this->store->write($key, $stored);
            $changed[] = $key;
        }
        $this->raw = null;
        return ['errors' => [], 'changed' => $changed];
    }

    /**
     * Save the Configuración page (issue 21).
     *
     * Settings hidden from the page are not posted. Their current value
     * (stored, else default) replaces whatever the post holds for them, so
     * they are validated with the same rules as before and never written: a
     * hidden checkbox that is not posted keeps its value, and a crafted post
     * cannot change a hidden setting.
     *
     * @param array<string, string> $input        Posted setting key => string.
     * @param list<string>          $clearSecrets Secret keys the user asked to clear.
     * @return array{errors: array<string, string>, changed: list<string>} As save(); an
     *         error may name a hidden key whose stored value no longer passes validation.
     * @throws \RuntimeException When the store or the cipher fails.
     */
    public function saveForm(array $input, array $clearSecrets = []): array
    {
        $hidden = [];
        foreach ($this->catalogue->settings() as $key => $definition) {
            if (!$definition['hidden']) {
                continue;
            }
            $hidden[] = $key;
            $input[$key] = $definition['type'] === 'secret' ? '' : self::storedForm($this->get($key));
        }
        return $this->save($input, array_keys($this->catalogue->groups()), $clearSecrets, $hidden);
    }

    /**
     * Connection values for DorHttpClient.
     *
     * @return ConnectionSettings
     * @throws \OutOfBoundsException When a connection setting is not declared.
     */
    public function connection(): ConnectionSettings
    {
        return new ConnectionSettings(
            (string)$this->get('base_url'),
            [
                ConnectionSettings::TOKEN => (string)$this->get('token_path'),
                ConnectionSettings::FHIR => (string)$this->get('fhir_path'),
                ConnectionSettings::PUBLISH => (string)$this->get('publish_path'),
                ConnectionSettings::SEARCH => (string)$this->get('search_path'),
                ConnectionSettings::RETRIEVE => (string)$this->get('retrieve_path'),
            ],
            (string)$this->get('client_id'),
            (string)$this->get('client_secret'),
            (bool)$this->get('verify_tls'),
            (int)$this->get('connect_timeout'),
            (int)$this->get('read_timeout')
        );
    }

    /**
     * Groups and settings with the values to show in a form. Secrets carry
     * only whether they are set. Hidden settings are left out, and so is a
     * group with no visible setting (issue 21).
     *
     * @return list<array{group: array, settings: list<array>}>
     */
    public function formModel(): array
    {
        $model = [];
        foreach ($this->catalogue->groups() as $groupId => $group) {
            $rows = [];
            foreach ($this->catalogue->visibleSettingsOfGroup($groupId) as $key => $definition) {
                $row = $definition;
                if ($definition['type'] === 'secret') {
                    $row['value'] = '';
                    $row['is_set'] = $this->isSecretSet($key);
                } else {
                    $row['value'] = $this->get($key);
                }
                $rows[] = $row;
            }
            if ($rows !== []) {
                $model[] = ['group' => $group, 'settings' => $rows];
            }
        }
        return $model;
    }

    /**
     * @return array{errors: array<string, string>, values: array<string, string>}
     */
    private function check(array $input, array $groupIds): array
    {
        $errors = [];
        $values = [];
        foreach ($groupIds as $groupId) {
            foreach ($this->catalogue->settingsOfGroup((string)$groupId) as $key => $definition) {
                $submitted = $input[$key] ?? '';
                if (!is_string($submitted)) {
                    $errors[$key] = 'Invalid value.';
                    continue;
                }
                if ($definition['type'] === 'secret' && $definition['required'] && $submitted === '' && $this->isSecretSet($key)) {
                    $definition['required'] = false;
                }
                [$value, $error] = SettingValidator::check($definition, $submitted);
                if ($error !== null) {
                    $errors[$key] = $error;
                    continue;
                }
                $values[$key] = (string)$value;
            }
        }
        return ['errors' => $errors, 'values' => $values];
    }

    /** Stored string of a default or typed value: bools as "1"/"0", the rest as text. */
    private static function storedForm(mixed $default): string
    {
        if (is_bool($default)) {
            return $default ? '1' : '0';
        }
        return (string)$default;
    }

    private function cast(array $definition, mixed $value): string|int|bool
    {
        return match ($definition['type']) {
            'bool' => $value === true || $value === '1' || $value === 1,
            'int' => (int)$value,
            default => (string)$value,
        };
    }

    private function decryptSecret(string $key, string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        try {
            return $this->cipher->decrypt($stored);
        } catch (\RuntimeException $e) {
            error_log('[PAIO DOR] Secret setting could not be decrypted: ' . $key);
            return '';
        }
    }

    /**
     * @return array<string, string>
     */
    private function rawValues(): array
    {
        if ($this->raw === null) {
            $this->raw = $this->store->readAll();
        }
        return $this->raw;
    }
}
