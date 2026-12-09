<?php

/**
 * Republish behaviour (D7, issue 13): picks the DocumentReference a new IPS
 * replaces. With "replace" the target is the index_id of PAIO's last
 * successful publication for the chart; error attempts never count because
 * nothing of theirs is on the platform. With "add" there is no target, so no
 * relatesTo is sent.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

final class RepublishPolicy
{
    /** Stored values of the setting republish_mode (features/13-republish/settings.php). */
    public const MODE_REPLACE = 'replace';
    public const MODE_ADD = 'add';

    /**
     * @param string                $mode       Setting republish_mode: replace or add.
     * @param PublicationRepository $repository History of the chart.
     * @param int                   $pid        patient_data.pid, positive.
     * @return string|null index_id to replace; null when the mode is add or the chart has no successful publication.
     * @throws \InvalidArgumentException When the mode is unknown or pid is not positive.
     */
    public static function replaceTarget(string $mode, PublicationRepository $repository, int $pid): ?string
    {
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid must be positive');
        }
        if ($mode === self::MODE_ADD) {
            return null;
        }
        if ($mode !== self::MODE_REPLACE) {
            throw new \InvalidArgumentException('Unknown republish mode');
        }
        $last = $repository->lastSuccessful($pid);
        $indexId = trim((string)($last['index_id'] ?? ''));
        return $indexId === '' ? null : $indexId;
    }
}
