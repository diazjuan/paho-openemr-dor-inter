<?php

/**
 * Refusal of an IPS item import. The reason drives the Spanish message on the
 * review screen and the audit row; nothing is created when it is thrown.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

final class ImportIpsException extends \RuntimeException
{
    /** The document or a selected item belongs to another patient. */
    public const PATIENT_MISMATCH = 'patient_mismatch';
    /** The confirm carried no item to import. */
    public const NOTHING_SELECTED = 'nothing_selected';
    /** A selected id is not an importable item of this document. */
    public const UNKNOWN_ITEM = 'unknown_item';
    /** The document is not an IPS, or was not listed for this chart. */
    public const NOT_IPS = 'not_ips';
    /** Setting ips_item_import is off. */
    public const DISABLED = 'disabled';

    public readonly string $reason;

    /**
     * @param string $reason One of the constants above.
     * @param string $detail English detail for logs and audit; never shown with patient identifiers.
     */
    public function __construct(string $reason, string $detail = '')
    {
        parent::__construct($detail !== '' ? $detail : $reason);
        $this->reason = $reason;
    }
}
