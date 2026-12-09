<?php

/**
 * Rows of the "Últimas publicaciones" table on Inicio, read from
 * paio_dor_publication (newest attempts of every patient, success or error).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Home\RecentPublicationsSource;

final class RecentPublications implements RecentPublicationsSource
{
    /**
     * @inheritdoc
     */
    public function latest(int $limit): array
    {
        return array_map([self::class, 'row'], (new PublicationRepository())->latest($limit));
    }

    /**
     * @param array $row PublicationRepository::latest() row.
     * @return array{date: string, patient: string, identifier: string, document: string, status: string, ok: bool, url: string}
     */
    public static function row(array $row): array
    {
        $ok = ($row['status'] ?? '') === PublicationRepository::STATUS_OK;
        $identifier = (string)($row['identifier_value'] ?? '');
        $document = (string)($row['index_id'] ?? '') !== '' ? 'IPS · ' . $row['index_id'] : 'IPS';
        if ((string)($row['replaced_index_id'] ?? '') !== '') {
            $document .= ' (' . xl('replaces index id') . ' ' . $row['replaced_index_id'] . ')';
        }
        return [
            'date' => substr((string)($row['attempted_at'] ?? ''), 0, 16),
            'patient' => trim((string)($row['fname'] ?? '') . ' ' . (string)($row['lname'] ?? '')),
            'identifier' => $identifier !== '' ? $identifier : (string)($row['ss'] ?? ''),
            'document' => $document,
            'status' => $ok ? xl('Published') : xl('Error'),
            'ok' => $ok,
            'url' => 'ips/index.php?pid=' . (int)$row['pid'] . '&publication=' . (int)$row['id'] . '#paio-dor-publish-result',
        ];
    }
}
