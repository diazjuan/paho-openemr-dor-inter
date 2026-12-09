<?php

/**
 * PractitionerValidator: guide codes only, id value required with a type,
 * cédula format, second surname characters.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Practitioner/PractitionerValidatorTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\PractitionerValidator;

require_once __DIR__ . '/../bootstrap.php';

function row(array $values): array
{
    return $values + ['id_type' => '', 'id_value' => '', 'specialty_code' => '', 'second_surname' => ''];
}

$ok = PractitionerValidator::check(row(['id_type' => 'EX', 'id_value' => ' EX-TEST-0001 ', 'specialty_code' => 'PED', 'second_surname' => ' Fuentes ']));
check($ok['errors'] === [], 'valid EX row accepted');
check($ok['values'] === ['id_type' => 'EX', 'id_value' => 'EX-TEST-0001', 'specialty_code' => 'PED', 'second_surname' => 'Fuentes'], 'values trimmed');

$empty = PractitionerValidator::check(row([]));
check($empty['errors'] === [] && $empty['values'] === ['id_type' => null, 'id_value' => null, 'specialty_code' => null, 'second_surname' => null], 'empty row clears the profile');

$ced = PractitionerValidator::check(row(['id_type' => 'CED', 'id_value' => '402-6941832-7']));
check($ced['errors'] === [] && $ced['values']['id_value'] === '40269418327', 'cédula with dashes stored as 11 digits');
check(isset(PractitionerValidator::check(row(['id_type' => 'CED', 'id_value' => '12345']))['errors']['id_value']), 'short cédula rejected');
check(isset(PractitionerValidator::check(row(['id_type' => 'CED', 'id_value' => '4026941832A']))['errors']['id_value']), 'cédula with a letter rejected');

check(isset(PractitionerValidator::check(row(['id_type' => 'PAS']))['errors']['id_value']), 'id value required when a type is chosen');
check(isset(PractitionerValidator::check(row(['id_value' => 'X123']))['errors']['id_type']), 'id value without a type rejected');
check(isset(PractitionerValidator::check(row(['id_type' => 'NSS', 'id_value' => '1']))['errors']['id_type']), 'type outside VSTipoIdentifProfDO rejected (NSS is patient only)');
check(isset(PractitionerValidator::check(row(['id_type' => 'PAS', 'id_value' => 'AB 123']))['errors']['id_value']), 'space in passport rejected');
check(isset(PractitionerValidator::check(row(['id_type' => 'EX', 'id_value' => str_repeat('A', 65)]))['errors']['id_value']), 'id value over 64 rejected');
check(PractitionerValidator::check(row(['id_type' => 'PAS', 'id_value' => 'RD4820193']))['errors'] === [], 'passport accepted');

check(isset(PractitionerValidator::check(row(['specialty_code' => 'NEURO']))['errors']['specialty_code']), 'specialty outside CSEspecialidadDO rejected');
foreach (['MG', 'MI', 'PED', 'GINOBS', 'CARD', 'ENF', 'FARM'] as $code) {
    check(PractitionerValidator::check(row(['specialty_code' => $code]))['errors'] === [], "specialty $code accepted");
}

check(PractitionerValidator::check(row(['second_surname' => "De la Cruz O'Neil-Peña"]))['errors'] === [], 'compound surname with accents accepted');
check(isset(PractitionerValidator::check(row(['second_surname' => 'Pérez<script>']))['errors']['second_surname']), 'markup in surname rejected');
check(isset(PractitionerValidator::check(row(['second_surname' => '123']))['errors']['second_surname']), 'digits in surname rejected');
check(isset(PractitionerValidator::check(row(['second_surname' => str_repeat('a', 61)]))['errors']['second_surname']), 'surname over 60 rejected');
check(isset(PractitionerValidator::check(['id_type' => ['EX']])['errors']['id_type']), 'array value rejected');
