<?php

/**
 * An import was refused or failed. The message is an English source for xl(),
 * listed in features/03-mpi-search/translations.es.php; details holds the
 * OpenEMR validation messages when PatientService rejected the data.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class ImportException extends \RuntimeException
{
    /**
     * @param string       $message English source shown through xl().
     * @param list<string> $details Extra lines, already human readable.
     */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
