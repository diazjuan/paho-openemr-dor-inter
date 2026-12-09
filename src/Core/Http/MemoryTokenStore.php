<?php

/**
 * TokenStore that lives only as long as the PHP request (or the test).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class MemoryTokenStore implements TokenStore
{
    /** @var array{scope: string, token: string, expires_at: int}|null */
    private ?array $entry = null;

    /**
     * @inheritdoc
     */
    public function get(string $scope, int $now): ?string
    {
        if ($this->entry === null || $this->entry['scope'] !== $scope || $this->entry['expires_at'] <= $now) {
            return null;
        }
        return $this->entry['token'];
    }

    /**
     * @inheritdoc
     */
    public function put(string $scope, string $token, int $expiresAt): void
    {
        $this->entry = ['scope' => $scope, 'token' => $token, 'expires_at' => $expiresAt];
    }

    /**
     * @inheritdoc
     */
    public function clear(): void
    {
        $this->entry = null;
    }
}
