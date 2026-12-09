<?php

/**
 * Discovers the per-feature registration files under features/<NN-slug>/.
 *
 * Each feature owns one folder named "<NN>-<slug>" (NN = two digits, normally
 * the issue number). The folder may hold any of these optional files:
 *
 *   schema.sql           OpenEMR SQL Upgrade syntax, applied in folder order.
 *   settings.php         returns ['groups' => [...], 'settings' => [...]].
 *   home.php             returns ['cards' => [...], 'recent_publications' => class-string].
 *   translations.es.php  returns [English source => Spanish text].
 *
 * Folder order is the load order, so a later feature can rely on tables and
 * settings of an earlier one. The contract is documented in docs/ARCHITECTURE.md.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature;

final class FeatureRegistry
{
    /** Folder name rule: two digits, dash, lowercase slug. */
    public const FOLDER_PATTERN = '/^\d{2}-[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Upper bound on feature folders; two digits allow at most 100. */
    public const MAX_FEATURES = 100;

    /** File names a feature folder may contain. */
    public const FILE_SCHEMA = 'schema.sql';
    public const FILE_SETTINGS = 'settings.php';
    public const FILE_HOME = 'home.php';
    public const FILE_TRANSLATIONS_ES = 'translations.es.php';

    /** @var string Absolute path of the features/ folder. */
    private string $featuresDir;

    /**
     * @param string $featuresDir Absolute path of the module's features/ folder.
     * @throws \InvalidArgumentException When the folder does not exist.
     */
    public function __construct(string $featuresDir)
    {
        if (!is_dir($featuresDir)) {
            throw new \InvalidArgumentException('Features folder not found: ' . $featuresDir);
        }
        $this->featuresDir = rtrim($featuresDir, '/');
    }

    /**
     * Feature folder names in load order.
     *
     * Folders whose name breaks FOLDER_PATTERN are skipped and logged, so a
     * stray folder cannot change the load order silently.
     *
     * @return list<string> For example ['01-base', '03-mpi-search'].
     * @throws \RuntimeException When the folder cannot be read or holds too many features.
     */
    public function features(): array
    {
        $entries = scandir($this->featuresDir);
        if ($entries === false) {
            throw new \RuntimeException('Cannot read features folder: ' . $this->featuresDir);
        }
        $names = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || !is_dir($this->featuresDir . '/' . $entry)) {
                continue;
            }
            if (preg_match(self::FOLDER_PATTERN, $entry) !== 1) {
                error_log('[PAIO DOR] Ignoring feature folder with an invalid name: ' . $entry);
                continue;
            }
            $names[] = $entry;
        }
        if (count($names) > self::MAX_FEATURES) {
            throw new \RuntimeException('Too many feature folders: ' . count($names));
        }
        sort($names, SORT_STRING);
        return $names;
    }

    /**
     * Absolute paths of one registration file across all features, in load order.
     *
     * @param string $fileName One of the FILE_* constants.
     * @return array<string, string> Feature folder name => absolute file path.
     * @throws \InvalidArgumentException When $fileName is not a known registration file.
     */
    public function files(string $fileName): array
    {
        $known = [self::FILE_SCHEMA, self::FILE_SETTINGS, self::FILE_HOME, self::FILE_TRANSLATIONS_ES];
        if (!in_array($fileName, $known, true)) {
            throw new \InvalidArgumentException('Unknown feature file: ' . $fileName);
        }
        $paths = [];
        foreach ($this->features() as $feature) {
            $path = $this->featuresDir . '/' . $feature . '/' . $fileName;
            if (is_file($path)) {
                $paths[$feature] = $path;
            }
        }
        return $paths;
    }

    /**
     * Include every PHP registration file of one kind and return its arrays.
     *
     * @param string $fileName FILE_SETTINGS, FILE_HOME or FILE_TRANSLATIONS_ES.
     * @return array<string, array> Feature folder name => returned array.
     * @throws \UnexpectedValueException When a file does not return an array.
     */
    public function loadArrays(string $fileName): array
    {
        if ($fileName === self::FILE_SCHEMA) {
            throw new \InvalidArgumentException('schema.sql is not a PHP file');
        }
        $result = [];
        foreach ($this->files($fileName) as $feature => $path) {
            $data = require $path;
            if (!is_array($data)) {
                throw new \UnexpectedValueException('Feature file must return an array: ' . $feature . '/' . $fileName);
            }
            $result[$feature] = $data;
        }
        return $result;
    }

    /**
     * Fingerprint of every registration file (name, size, modification time).
     *
     * Used by the installer to notice new or changed schema and translation
     * files without hashing their content on each request.
     *
     * @return string SHA-1 hex digest.
     */
    public function fingerprint(): string
    {
        $parts = [];
        foreach ([self::FILE_SCHEMA, self::FILE_TRANSLATIONS_ES] as $fileName) {
            foreach ($this->files($fileName) as $feature => $path) {
                $parts[] = $feature . '/' . $fileName . ':' . (string)filesize($path) . ':' . (string)filemtime($path);
            }
        }
        return sha1(implode('|', $parts));
    }
}
