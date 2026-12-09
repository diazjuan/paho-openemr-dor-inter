<?php

/**
 * SecretCipher for tests: reversible, visibly different from the plain text.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SecretCipher;

final class ReversingCipher implements SecretCipher
{
    public function encrypt(string $plain): string
    {
        return 'enc:' . strrev($plain);
    }

    public function decrypt(string $cipherText): string
    {
        if (!str_starts_with($cipherText, 'enc:')) {
            throw new \RuntimeException('not encrypted');
        }
        return strrev(substr($cipherText, 4));
    }
}
