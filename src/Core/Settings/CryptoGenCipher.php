<?php

/**
 * SecretCipher using OpenEMR's CryptoGen standard encryption.
 *
 * encryptStandard() always encrypts with the site drive key, unlike
 * encryptForDatabase(), which stores plain text when database encryption is
 * off. The issue requires the client_secret to be encrypted in every case.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

use OpenEMR\Common\Crypto\CryptoGen;

final class CryptoGenCipher implements SecretCipher
{
    private CryptoGen $cryptoGen;

    public function __construct(?CryptoGen $cryptoGen = null)
    {
        $this->cryptoGen = $cryptoGen ?? new CryptoGen();
    }

    /**
     * @inheritdoc
     */
    public function encrypt(string $plain): string
    {
        if ($plain === '') {
            throw new \RuntimeException('Refusing to encrypt an empty secret');
        }
        return $this->cryptoGen->encryptStandard($plain);
    }

    /**
     * @inheritdoc
     */
    public function decrypt(string $cipherText): string
    {
        $plain = $this->cryptoGen->decryptStandard($cipherText);
        if ($plain === false) {
            throw new \RuntimeException('Stored secret could not be decrypted');
        }
        return $plain;
    }
}
