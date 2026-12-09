<?php

/**
 * One DocumentReference of an ITI-67 searchset, reduced to what the list
 * shows and what ITI-68 needs. indexId and documentId are different ids and
 * never replace each other (spec "Identifier Rules").
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class NetworkDocument
{
    /**
     * @param string $indexId          DocumentReference.id in the index registry.
     * @param string $documentId       Mediator retrieval id from content.attachment.url; '' when none could be taken.
     * @param string $typeCode         LOINC code of DocumentReference.type.
     * @param string $typeDisplay      Display of that coding as sent.
     * @param string $status           DocumentReference.status.
     * @param string $date             DocumentReference.date as sent (FHIR instant or date).
     * @param string $organization     custodian or author display from the index; '' when absent.
     * @param string $masterIdentifier masterIdentifier.value, for example urn:uuid:...
     * @param string $contentType      content.attachment.contentType.
     */
    public function __construct(
        public readonly string $indexId,
        public readonly string $documentId,
        public readonly string $typeCode,
        public readonly string $typeDisplay,
        public readonly string $status,
        public readonly string $date,
        public readonly string $organization,
        public readonly string $masterIdentifier,
        public readonly string $contentType
    ) {
    }

    /**
     * @param string $organization Organization found in the document or a previous visit.
     * @return self Copy with that organization.
     */
    public function withOrganization(string $organization): self
    {
        return new self(
            $this->indexId,
            $this->documentId,
            $this->typeCode,
            $this->typeDisplay,
            $this->status,
            $this->date,
            $organization,
            $this->masterIdentifier,
            $this->contentType
        );
    }
}
