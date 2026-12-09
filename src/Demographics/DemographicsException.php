<?php

/**
 * The compare or the update cannot go on for a reason on the PAIO side: the
 * chart does not exist, it does not belong to the MPI patient, or OpenEMR
 * rejected the new values. The message is an English source for xl().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Demographics;

final class DemographicsException extends \RuntimeException
{
    /**
     * @param string       $message English source for xl().
     * @param list<string> $details Validation details from OpenEMR, shown as is.
     */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
