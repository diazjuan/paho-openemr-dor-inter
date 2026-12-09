<?php

/**
 * Where DorHttpClient keeps the platform access token between calls.
 *
 * Implementations keep the token in memory or in the PHP session only, never
 * in the database, files, logs or audit rows (spec "Security").
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

interface TokenStore
{
    /**
     * @param string $scope Identifies the base URL and client the token was issued for.
     * @param int    $now   Current Unix time in seconds.
     * @return string|null The token when one exists for $scope and has not expired.
     */
    public function get(string $scope, int $now): ?string;

    /**
     * @param string $scope     See get().
     * @param string $token     Access token.
     * @param int    $expiresAt Unix time in seconds after which the token must not be used.
     */
    public function put(string $scope, string $token, int $expiresAt): void;

    /** Forget any stored token. */
    public function clear(): void;
}
