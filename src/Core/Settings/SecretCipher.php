<?php

/**
 * Encryption port for secret settings (client_secret), so tests need no keys.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

interface SecretCipher
{
    /**
     * @param string $plain Non-empty secret.
     * @return string Ciphertext safe to store.
     * @throws \RuntimeException When encryption fails.
     */
    public function encrypt(string $plain): string;

    /**
     * @param string $cipherText Value produced by encrypt().
     * @return string The secret.
     * @throws \RuntimeException When the value cannot be decrypted (wrong key, tampered).
     */
    public function decrypt(string $cipherText): string;
}
