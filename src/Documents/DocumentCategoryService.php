<?php

/**
 * OpenEMR Documents category for received files (setting documents_category,
 * default "Red Nacional", created by features/09-attach/schema.sql). A
 * different name set later is created here on first use, with the same
 * nested-set insert the core upgrade scripts use, under a named lock so two
 * requests cannot create it twice.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

class DocumentCategoryService
{
    /** Named lock held while a category is created; seconds to wait for it. */
    private const LOCK_NAME = 'paio_dor_document_category';
    private const LOCK_WAIT_SECONDS = 5;

    /** Same access rule as the core document categories. */
    private const ACO_SPEC = 'patients|docs';

    /**
     * @param string $name Category name, 1 to 64 characters.
     * @return int categories.id, created when missing.
     * @throws \InvalidArgumentException When the name is empty or too long.
     * @throws \RuntimeException         When the category cannot be read or created.
     */
    public function ensure(string $name): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 64) {
            throw new \InvalidArgumentException('Category name must be 1 to 64 characters');
        }
        $id = $this->find($name);
        if ($id !== null) {
            return $id;
        }
        $lock = sqlQuery('SELECT GET_LOCK(?, ?) AS got', [self::LOCK_NAME, self::LOCK_WAIT_SECONDS]);
        if ((int)($lock['got'] ?? 0) !== 1) {
            throw new \RuntimeException('Category lock not acquired');
        }
        try {
            return $this->find($name) ?? $this->create($name);
        } finally {
            sqlQuery('SELECT RELEASE_LOCK(?) AS released', [self::LOCK_NAME]);
        }
    }

    /** @return int|null categories.id of the first category with this name. */
    public function find(string $name): ?int
    {
        $row = sqlQuery('SELECT id FROM categories WHERE name = ? ORDER BY id LIMIT 1', [$name]);
        return (is_array($row) && (int)($row['id'] ?? 0) > 0) ? (int)$row['id'] : null;
    }

    private function create(string $name): int
    {
        $root = sqlQuery("SELECT id, rght FROM categories WHERE name = 'Categories' AND parent = 0");
        if (!is_array($root) || empty($root['id'])) {
            throw new \RuntimeException('Root document category not found');
        }
        $max = sqlQuery('SELECT MAX(id) AS max_id FROM categories');
        $id = (int)($max['max_id'] ?? 0) + 1;
        $rght = (int)$root['rght'];
        $ok = sqlStatement(
            "INSERT INTO categories (`id`, `name`, `value`, `parent`, `lft`, `rght`, `aco_spec`) VALUES (?, ?, '', ?, ?, ?, ?)",
            [$id, $name, (int)$root['id'], $rght, $rght + 1, self::ACO_SPEC]
        ) !== false
            && sqlStatement('UPDATE categories SET rght = rght + 2 WHERE id = ?', [(int)$root['id']]) !== false
            && sqlStatement('UPDATE categories_seq SET id = (SELECT MAX(id) FROM categories)') !== false;
        if (!$ok) {
            throw new \RuntimeException('Category not created');
        }
        return $id;
    }
}
