<?php

/**
 * IpsDefaultAuthor::choose (issue 22): care team member with a complete
 * profile first, else the logged-in user; logged_in mode ignores the team.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Ips/IpsDefaultAuthorTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsDefaultAuthor;

require_once __DIR__ . '/../bootstrap.php';

const ADMIN = 1;
$complete = static fn(int $id): bool => in_array($id, [5, 6], true);

check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, ADMIN, [5], $complete) === 5, 'care team member with complete profile is chosen');
check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, ADMIN, [7, 6, 5], $complete) === 6, 'first complete member in order, incomplete skipped');
check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, ADMIN, [7], $complete) === ADMIN, 'no complete member: logged-in user');
check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, ADMIN, [], $complete) === ADMIN, 'no care team: logged-in user');
check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, ADMIN, [0, -3], $complete) === ADMIN, 'invalid ids ignored');
check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_LOGGED_IN, ADMIN, [5], $complete) === ADMIN, 'logged_in mode ignores the care team');
$late = array_merge(array_fill(0, IpsDefaultAuthor::MAX_MEMBERS, 7), [5]);
check(IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, ADMIN, $late, $complete) === ADMIN, 'members past MAX_MEMBERS are not read');
checkThrows(static fn() => IpsDefaultAuthor::choose('other', ADMIN, [], $complete), \InvalidArgumentException::class, 'unknown mode rejected');
checkThrows(static fn() => IpsDefaultAuthor::choose(IpsDefaultAuthor::MODE_CARE_TEAM, 0, [], $complete), \InvalidArgumentException::class, 'logged-in id must be positive');
