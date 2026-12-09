<?php

/**
 * Writes the module's Spanish translations into OpenEMR's translation tables.
 *
 * Each feature ships features/<NN-slug>/translations.es.php mapping the
 * English source passed to xl()/xlt() to its Spanish text (D20). The same
 * text is written for Spanish (Latin American) and Spanish (Spain).
 *
 * Ownership rule: a definition is inserted when missing or empty, and updated
 * only when it still equals the text the module wrote last time (tracked in
 * paio_dor_translation). A definition a person or another module changed is
 * kept. Core strings that already have a translation are therefore never
 * overwritten.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Install;

final class TranslationInstaller
{
    /** lang_languages.lang_description values that receive the Spanish file. */
    public const SPANISH_LANGUAGES = ['Spanish (Latin American)', 'Spanish (Spain)'];

    /** Upper bound per feature file, to keep one install request short. */
    public const MAX_ENTRIES_PER_FEATURE = 2000;

    /**
     * @param array<string, array<string, string>> $mapsByFeature Feature folder => [English => Spanish].
     * @return array{inserted: int, updated: int, kept: int, skipped: int}
     * @throws \UnexpectedValueException When a feature file has too many entries.
     */
    public static function install(array $mapsByFeature): array
    {
        $counts = ['inserted' => 0, 'updated' => 0, 'kept' => 0, 'skipped' => 0];
        $langIds = self::languageIds();
        if ($langIds === []) {
            error_log('[PAIO DOR] No Spanish language rows found; translations not installed');
            return $counts;
        }
        foreach ($mapsByFeature as $feature => $map) {
            if (count($map) > self::MAX_ENTRIES_PER_FEATURE) {
                throw new \UnexpectedValueException('Too many translations in feature ' . $feature);
            }
            foreach ($map as $english => $spanish) {
                if (!is_string($english) || trim($english) === '' || !is_string($spanish) || trim($spanish) === '') {
                    $counts['skipped']++;
                    continue;
                }
                $consId = self::constantId($english);
                foreach ($langIds as $langId) {
                    $counts[self::writeDefinition($consId, $langId, $spanish)]++;
                }
            }
        }
        return $counts;
    }

    /**
     * @return list<int>
     */
    private static function languageIds(): array
    {
        $ids = [];
        foreach (self::SPANISH_LANGUAGES as $description) {
            $row = sqlQuery('SELECT lang_id FROM lang_languages WHERE lang_description = ?', [$description]);
            if (!empty($row['lang_id'])) {
                $ids[] = (int)$row['lang_id'];
            }
        }
        return $ids;
    }

    /** lang_constants.constant_name uses a binary collation, so "=" is an exact match. */
    private static function constantId(string $english): int
    {
        $row = sqlQuery('SELECT cons_id FROM lang_constants WHERE constant_name = ? ORDER BY cons_id LIMIT 1', [$english]);
        if (!empty($row['cons_id'])) {
            return (int)$row['cons_id'];
        }
        return (int)sqlInsert('INSERT INTO lang_constants (constant_name) VALUES (?)', [$english]);
    }

    /**
     * @return string Counter name: inserted, updated or kept.
     */
    private static function writeDefinition(int $consId, int $langId, string $spanish): string
    {
        $current = sqlQuery('SELECT def_id, definition FROM lang_definitions WHERE cons_id = ? AND lang_id = ? ORDER BY def_id LIMIT 1', [$consId, $langId]);
        $shipped = sqlQuery('SELECT definition FROM paio_dor_translation WHERE cons_id = ? AND lang_id = ?', [$consId, $langId]);
        $shippedText = isset($shipped['definition']) ? (string)$shipped['definition'] : null;
        if (empty($current['def_id'])) {
            sqlStatement('INSERT INTO lang_definitions (cons_id, lang_id, definition) VALUES (?, ?, ?)', [$consId, $langId, $spanish]);
            $outcome = 'inserted';
        } elseif ((string)$current['definition'] === $spanish) {
            $outcome = 'kept';
        } elseif (trim((string)$current['definition']) === '' || $shippedText === (string)$current['definition']) {
            sqlStatement('UPDATE lang_definitions SET definition = ? WHERE def_id = ?', [$spanish, (int)$current['def_id']]);
            $outcome = 'updated';
        } else {
            // Someone else owns this text; leave it and do not claim it.
            return 'kept';
        }
        sqlStatement(
            'INSERT INTO paio_dor_translation (cons_id, lang_id, definition) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE definition = VALUES(definition)',
            [$consId, $langId, $spanish]
        );
        return $outcome;
    }
}
