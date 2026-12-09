<?php

/**
 * The MPI answered, but not with a usable result: a non-2xx status or a body
 * that is not the expected FHIR resource. Transport and token failures are
 * DorClientException instead.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class MpiException extends \RuntimeException
{
    /**
     * @param string      $operation  "search", "read", "match" or "documents", for the message and the audit row.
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
        parent::__construct("MPI $operation failed: HTTP $httpStatus at $path");
    }
}
