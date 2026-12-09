<?php

/**
 * AtcCode: level 4 and 5 shapes, parsing of OpenEMR code fields.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Atc/AtcCodeTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCode;

require_once __DIR__ . '/../bootstrap.php';

check(AtcCode::normalize('R03AC02') === 'R03AC02', '5th level accepted');
check(AtcCode::normalize(' a07ca ') === 'A07CA', '4th level accepted, upper cased and trimmed');
check(AtcCode::normalize('A07CA00') === 'A07CA00', 'A07CA00 has a valid shape; the index check is in schema.sql, not here');
check(AtcCode::normalize('A07') === null, '2nd level rejected');
check(AtcCode::normalize('A07C') === null, '3rd level rejected');
check(AtcCode::normalize('R03AC0') === null, '6 characters rejected');
check(AtcCode::normalize('R03AC02X') === null, '8 characters rejected');
check(AtcCode::normalize('103AC02') === null, 'digit first rejected');
check(AtcCode::normalize('') === null, 'empty rejected');

check(AtcCode::firstFromCodeField('ATC:R03AC02') === 'R03AC02', 'single ATC entry');
check(AtcCode::firstFromCodeField('RXCUI:1049630;ATC:a07ca') === 'A07CA', 'ATC after another type');
check(AtcCode::firstFromCodeField(' atc : N02BE01 ') === 'N02BE01', 'type key case-insensitive, spaces trimmed');
check(AtcCode::firstFromCodeField('ATC:bad;ATC:C09CA01') === 'C09CA01', 'invalid ATC skipped, next one used');
check(AtcCode::firstFromCodeField('RXCUI:1049630') === null, 'no ATC entry');
check(AtcCode::firstFromCodeField('R03AC02') === null, 'code without type ignored');
check(AtcCode::firstFromCodeField(null) === null && AtcCode::firstFromCodeField('') === null, 'null and empty');
check(AtcCode::firstFromCodeField('ATC-X:R03AC02', 'ATC-X') === 'R03AC02', 'other type key');
