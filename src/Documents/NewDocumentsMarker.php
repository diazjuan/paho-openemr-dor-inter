<?php

/**
 * "Nuevo" marker logic (spec F3 step 2, D2): a document is new when it was
 * first listed for the chart at or after the start of the current care.
 * Pure, no database, so it is tested directly.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class NewDocumentsMarker
{
    /**
     * @param list<NetworkDocument>                 $documents Documents of the current listing.
     * @param callable(string): (array|null)        $findSeen  documentId => paio_dor_document_seen row or null.
     * @param string                                $boundary  "Y-m-d H:i:s", from CareStartRepository::boundary().
     * @return array<string, true> documentId => true for every new document.
     */
    public static function newIds(array $documents, callable $findSeen, string $boundary): array
    {
        $new = [];
        foreach ($documents as $document) {
            if ($document->documentId === '') {
                continue;
            }
            $row = $findSeen($document->documentId);
            // A document with no seen row was never recorded, so it cannot have been shown before.
            $firstSeen = is_array($row) ? (string)($row['first_seen_at'] ?? '') : '';
            if ($firstSeen === '' || self::atOrAfter($firstSeen, $boundary)) {
                $new[$document->documentId] = true;
            }
        }
        return $new;
    }

    /** Both values are "Y-m-d H:i:s" from the same clock, so text order is time order. */
    private static function atOrAfter(string $time, string $boundary): bool
    {
        return strcmp($time, $boundary) >= 0;
    }
}
