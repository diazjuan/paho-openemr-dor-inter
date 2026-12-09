<?php

/**
 * TokenStore in the user's OpenEMR session, so one token serves several page
 * requests until it expires. The session is server side; the token is never
 * sent to the browser.
 *
 * The page must open the session writable ($sessionAllowWrite = true before
 * globals.php); with a read-only session the token simply lasts one request.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class SessionTokenStore implements TokenStore
{
    public const SESSION_KEY = 'paio_dor_platform_token';

    private SessionInterface $session;
    private MemoryTokenStore $memory;

    public function __construct(SessionInterface $session)
    {
        $this->session = $session;
        $this->memory = new MemoryTokenStore();
    }

    /**
     * @inheritdoc
     */
    public function get(string $scope, int $now): ?string
    {
        $inMemory = $this->memory->get($scope, $now);
        if ($inMemory !== null) {
            return $inMemory;
        }
        $entry = $this->session->get(self::SESSION_KEY);
        if (!is_array($entry) || ($entry['scope'] ?? null) !== $scope || (int)($entry['expires_at'] ?? 0) <= $now) {
            return null;
        }
        $token = (string)($entry['token'] ?? '');
        return $token === '' ? null : $token;
    }

    /**
     * @inheritdoc
     */
    public function put(string $scope, string $token, int $expiresAt): void
    {
        $this->memory->put($scope, $token, $expiresAt);
        $this->session->set(self::SESSION_KEY, ['scope' => $scope, 'token' => $token, 'expires_at' => $expiresAt]);
    }

    /**
     * @inheritdoc
     */
    public function clear(): void
    {
        $this->memory->clear();
        $this->session->remove(self::SESSION_KEY);
    }
}
