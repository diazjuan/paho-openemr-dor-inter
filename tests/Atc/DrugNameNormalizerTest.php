<?php

/**
 * DrugNameNormalizer: case, accents and spacing are ignored; invalid input
 * is rejected.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Atc/DrugNameNormalizerTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\DrugNameNormalizer;

require_once __DIR__ . '/../bootstrap.php';

check(DrugNameNormalizer::normalize('Losartán') === 'losartan', 'accent removed, lower case');
check(DrugNameNormalizer::normalize('  LOSARTAN  ') === 'losartan', 'upper case and outer spaces');
check(DrugNameNormalizer::normalize("Sales  de\trehidratación   ORAL") === 'sales de rehidratacion oral', 'inner white space collapsed');
check(DrugNameNormalizer::normalize('Acetaminofén') === DrugNameNormalizer::normalize('ACETAMINOFEN'), 'two spellings, one key');
check(DrugNameNormalizer::normalize('Ñame Ü') === 'name u', 'ñ and ü');
check(DrugNameNormalizer::normalize("Losarta\u{0301}n") === 'losartan', 'decomposed accent');
check(DrugNameNormalizer::normalize('Metformina 850 mg') === 'metformina 850 mg', 'dose kept');
check(DrugNameNormalizer::normalize("   \t ") === '', 'blank gives empty key');
checkThrows(fn() => DrugNameNormalizer::normalize("\xC3\x28"), \InvalidArgumentException::class, 'invalid UTF-8 rejected');
checkThrows(fn() => DrugNameNormalizer::normalize(str_repeat('a', DrugNameNormalizer::MAX_LENGTH + 1)), \InvalidArgumentException::class, 'too long rejected');
check(DrugNameNormalizer::normalize(str_repeat('a', DrugNameNormalizer::MAX_LENGTH)) === str_repeat('a', DrugNameNormalizer::MAX_LENGTH), 'maximum length accepted');
