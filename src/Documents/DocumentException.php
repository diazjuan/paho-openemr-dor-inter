<?php

/**
 * An ITI-67 or ITI-68 answer that is not the expected one: non-2xx status or
 * a body that is not the expected FHIR resource. Transport and token failures
 * stay DorClientException.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class DocumentException extends \RuntimeException
{
    /**
     * @param string      $operation  "search" (ITI-67) or "retrieve" (ITI-68).
     * @param string      $path       Request path shown to the user, without query values.
     * @param int         $httpStatus HTTP status, 200 when the body was the problem.
     * @param list<array> $issues     Parsed OperationOutcome issues.
     */
    public function __construct(
        public readonly string $operation,
        public readonly string $path,
        public readonly int $httpStatus,
        public readonly array $issues = []
    ) {
        parent::__construct("Document $operation failed: HTTP $httpStatus at $path");
    }
}
