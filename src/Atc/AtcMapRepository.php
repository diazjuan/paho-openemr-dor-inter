<?php

/**
 * Reads and writes paio_dor_atc_map, the drug name to ATC table (D9).
 *
 * Rows are keyed by the normalized drug name (DrugNameNormalizer), unique in
 * the table, so two spellings of one name cannot hold different codes.
 * Every query uses bound parameters; only class constants are interpolated.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

final class AtcMapRepository
{
    public const TABLE = 'paio_dor_atc_map';

    /** Columns returned by every read, in display order. */
    public const FIELDS = ['id', 'drug_name', 'name_key', 'atc_code', 'atc_display', 'source', 'created_by', 'created_at', 'updated_by', 'updated_at'];

    public const SOURCE_CURATED = 'curated';
    public const SOURCE_USER = 'user';

    /** Upper bound of rows listed on one screen; the filter narrows larger tables. */
    public const MAX_LIST = 2000;

    /** Column sizes in schema.sql. */
    public const MAX_DRUG_NAME = DrugNameNormalizer::MAX_LENGTH;
    public const MAX_DISPLAY = 255;

    /**
     * @param string $filter Optional text; matches the normalized name or the code.
     * @return list<array<string, mixed>> Rows ordered by name, at most MAX_LIST.
     */
    public function all(string $filter = ''): array
    {
        $sql = 'SELECT ' . implode(', ', self::FIELDS) . ' FROM ' . self::TABLE;
        $binds = [];
        $filter = trim($filter);
        if ($filter !== '') {
            $sql .= ' WHERE name_key LIKE ? OR atc_code LIKE ?';
            $like = '%' . addcslashes(DrugNameNormalizer::normalize($filter), '%_\\') . '%';
            $binds = [$like, '%' . addcslashes(strtoupper($filter), '%_\\') . '%'];
        }
        $sql .= ' ORDER BY name_key LIMIT ' . self::MAX_LIST;
        $rows = [];
        $result = sqlStatement($sql, $binds);
        while (($row = sqlFetchArray($result)) && count($rows) < self::MAX_LIST) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param int $id Row id.
     * @return array<string, mixed>|null The row, or null for a non-positive id or no row.
     */
    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = sqlQuery('SELECT ' . implode(', ', self::FIELDS) . ' FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
        return is_array($row) && isset($row['id']) ? $row : null;
    }

    /**
     * @param string $drugName Drug name in any spelling.
     * @return array<string, mixed>|null The row whose normalized name matches, or null.
     * @throws \InvalidArgumentException When the name cannot be normalized.
     */
    public function findByName(string $drugName): ?array
    {
        $key = DrugNameNormalizer::normalize($drugName);
        if ($key === '') {
            return null;
        }
        $row = sqlQuery('SELECT ' . implode(', ', self::FIELDS) . ' FROM ' . self::TABLE . ' WHERE name_key = ?', [$key]);
        return is_array($row) && isset($row['id']) ? $row : null;
    }

    /**
     * Insert a row, or update row $id. The caller validated the code shape.
     *
     * @param int|null $id       Row to update; null inserts.
     * @param string   $drugName Name as entered; stored as typed and as its key.
     * @param string   $code     ATC code, already normalized.
     * @param string   $display  ATC name of the code.
     * @param int      $userId   users.id of the editor.
     * @param string   $source   SOURCE_USER or SOURCE_CURATED.
     * @return array{id: int, created: bool}
     * @throws \InvalidArgumentException Empty or too long name or display, unknown source,
     *         a name already mapped in another row, or an id that does not exist.
     */
    public function save(?int $id, string $drugName, string $code, string $display, int $userId, string $source = self::SOURCE_USER): array
    {
        $drugName = trim($drugName);
        $display = trim($display);
        $key = DrugNameNormalizer::normalize($drugName);
        if ($key === '' || mb_strlen($drugName, 'UTF-8') > self::MAX_DRUG_NAME) {
            throw new \InvalidArgumentException('Enter the drug name (up to 191 characters).');
        }
        if ($display === '' || mb_strlen($display, 'UTF-8') > self::MAX_DISPLAY) {
            throw new \InvalidArgumentException('Enter the ATC name (up to 255 characters).');
        }
        if (!in_array($source, [self::SOURCE_USER, self::SOURCE_CURATED], true)) {
            throw new \InvalidArgumentException('Unknown source ' . $source);
        }
        $existing = $this->findByName($drugName);
        if ($existing !== null && (int)$existing['id'] !== (int)$id) {
            throw new \InvalidArgumentException('This drug name is already mapped.');
        }
        $actor = $userId > 0 ? $userId : null;
        if ($id === null) {
            $newId = sqlInsert(
                'INSERT INTO ' . self::TABLE . ' (name_key, drug_name, atc_code, atc_display, source, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [$key, $drugName, $code, $display, $source, $actor]
            );
            return ['id' => (int)$newId, 'created' => true];
        }
        if ($this->find($id) === null) {
            throw new \InvalidArgumentException('The row no longer exists.');
        }
        sqlStatement(
            'UPDATE ' . self::TABLE . ' SET name_key = ?, drug_name = ?, atc_code = ?, atc_display = ?, source = ?, updated_by = ?, updated_at = NOW() WHERE id = ?',
            [$key, $drugName, $code, $display, $source, $actor, $id]
        );
        return ['id' => $id, 'created' => false];
    }

    /**
     * @param int $id Row id.
     * @return bool True when the row existed and was deleted.
     */
    public function delete(int $id): bool
    {
        if ($this->find($id) === null) {
            return false;
        }
        sqlStatement('DELETE FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
        return true;
    }
}
