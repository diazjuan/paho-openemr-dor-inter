<?php

/**
 * The clinician's PDF choice for one publication (D3a), read from the
 * request of Publicar IPS, Validar or Publicar. Immutable.
 *
 * Request fields: pdf_form=1 marks that the picker was sent (otherwise the
 * checkbox takes the default of the settings), pdf_attach=1 is the
 * checkbox, pdf_ids[] are documents.id values.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

final class PdfSelection
{
    /** Ids read from one request; more than any limit allows, so "too many" is still detected. */
    public const MAX_IDS_READ = 50;

    /**
     * @param bool      $attach True when the checkbox is on and attaching is allowed.
     * @param list<int> $ids    Selected documents.id, unique, positive, in request order.
     */
    public function __construct(public readonly bool $attach, public readonly array $ids)
    {
        foreach ($ids as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new \InvalidArgumentException('PDF ids must be positive integers');
            }
        }
    }

    /**
     * @param array            $input   $_GET or $_POST.
     * @param PdfAttachOptions $options Settings.
     * @return self Nothing attached when the setting disallows it or the checkbox is off.
     */
    public static function fromRequest(array $input, PdfAttachOptions $options): self
    {
        if (!$options->allowed) {
            return new self(false, []);
        }
        $submitted = ($input['pdf_form'] ?? '') === '1';
        $attach = $submitted ? ($input['pdf_attach'] ?? '') === '1' : $options->defaultChecked;
        $raw = is_array($input['pdf_ids'] ?? null) ? array_slice(array_values($input['pdf_ids']), 0, self::MAX_IDS_READ) : [];
        $ids = [];
        foreach ($raw as $value) {
            $id = is_string($value) && ctype_digit($value) ? (int)$value : (is_int($value) ? $value : 0);
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return new self($attach, $ids);
    }

    /** @return list<int> Ids that take effect: none when the checkbox is off. */
    public function effectiveIds(): array
    {
        return $this->attach ? $this->ids : [];
    }
}
