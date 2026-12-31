<?php

/**
 * Tests for the rows the primary school example set carries.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * The po example set holds the Hulstkamp siblings and no company rows.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-primary-school-set-has-a-guardian-with-two-children
 */
final class ExampleSetPoRowsTest extends TestCase {

	/**
	 * The po example set, per schema.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function po(): array {
		$set = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/profiles/po.json'), true);
		return $set['x-openregister']['seedData']['objects'];
	}//end po()

	/**
	 * Guardian Fatima Hulstkamp is the guardian of exactly Vera and Sami, so her switcher offers two children.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-child-switcher-has-two-children
	 */
	public function testTheGuardianOfTheHulstkampsHasTwoChildren(): void {
		$profiles = self::po()['learner-profile'];
		$fatima   = array_values(array_filter($profiles, static fn (array $p): bool => ($p['givenName'] ?? '') === 'Fatima' && ($p['familyName'] ?? '') === 'Hulstkamp'));
		self::assertCount(1, $fatima);

		$children = array_values(array_filter($profiles, static fn (array $p): bool => in_array($fatima[0]['uuid'], $p['guardianRefs'] ?? [], true) && in_array('learner', $p['roles'] ?? [], true)));
		$names    = array_column($children, 'givenName');
		sort($names);

		self::assertSame(['Sami', 'Vera'], $names);
	}//end testTheGuardianOfTheHulstkampsHasTwoChildren()

	/**
	 * The primary school set shares no course, cohort or learner with the company sets, and the register holds no example rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-clean-primary-school-install-holds-no-company-rows
	 */
	public function testThePrimarySchoolSetHoldsNoCompanyRows(): void {
		$po       = self::po();
		$company  = [];
		$profiles = dirname(__DIR__, 3) . '/lib/Settings/profiles/';
		foreach (['corporate', 'training'] as $name) {
			$set = json_decode((string)file_get_contents($profiles . $name . '.json'), true);
			foreach ($set['x-openregister']['seedData']['objects'] as $schema => $rows) {
				foreach ($rows as $row) {
					$company[$schema][] = $row;
				}
			}
		}

		$courseNames = array_column($company['course'], 'name');
		$cohortNames = array_column($company['cohort'], 'name');
		$people      = array_map(static fn (array $p): string => ($p['givenName'] ?? '') . ' ' . ($p['familyName'] ?? ''), $company['learner-profile']);

		self::assertNotEmpty($courseNames);
		self::assertSame([], array_values(array_intersect(array_column($po['course'], 'name'), $courseNames)));
		self::assertSame([], array_values(array_intersect(array_column($po['cohort'], 'name'), $cohortNames)));
		$poPeople = array_map(static fn (array $p): string => ($p['givenName'] ?? '') . ' ' . ($p['familyName'] ?? ''), $po['learner-profile']);
		self::assertSame([], array_values(array_intersect($poPeople, $people)));

		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json'), true);
		$schemas  = array_map(static fn (array $o): string => (string)($o['@self']['schema'] ?? ''), $register['components']['objects'] ?? []);
		self::assertSame([], array_values(array_intersect($schemas, ['course', 'cohort', 'learner-profile', 'staff', 'programme', 'enrolment'])));
	}//end testThePrimarySchoolSetHoldsNoCompanyRows()

	/**
	 * Groep 7 has one Gym session from 13.15 to 14.00 uur in the Gymzaal on the story's day.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-veras-group-has-gym-on-the-storys-day
	 */
	public function testGroupSevenHasGymAtQuarterPastOneInTheGymzaal(): void {
		$objects = self::po();
		$cohort  = array_values(array_filter($objects['cohort'], static fn (array $c): bool => $c['name'] === 'Groep 7'));
		self::assertCount(1, $cohort);

		$gym = array_values(array_filter($objects['session'], static fn (array $s): bool => $s['cohortId'] === $cohort[0]['uuid'] && $s['title'] === 'Gym'));
		self::assertCount(1, $gym);
		self::assertSame('13:15', substr($gym[0]['startsAt'], 11, 5));
		self::assertSame('14:00', substr($gym[0]['endsAt'], 11, 5));
		self::assertSame('Gymzaal', $gym[0]['location']);
		self::assertSame(substr($gym[0]['startsAt'], 0, 10), substr($gym[0]['endsAt'], 0, 10));
	}//end testGroupSevenHasGymAtQuarterPastOneInTheGymzaal()
}//end class
