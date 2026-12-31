<?php

/**
 * Register test for who may read and write BPV placements and workplace supervisors.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bpv/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * The authorization blocks of BpvPlacement and Praktijkopleider grant the BPV staff groups,
 * the named coach and the learner only what the spec says, and never delete.
 */
final class BpvAccessBlocksTest extends TestCase {

	private const STAFF_READ = ['instructors', 'hr', 'compliance-officers', 'team-leads', 'coordinators', 'administration-managers'];

	private const STAFF_WRITE = ['instructors', 'hr', 'compliance-officers', 'team-leads', 'coordinators'];

	/**
	 * The authorization block of one schema.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function authorization(string $schema): array {
		$register = json_decode(json: (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json'), associative: true);

		return $register['components']['schemas'][$schema]['authorization'];
	}

	/**
	 * The plain group names of a rule list, without the matched ones.
	 *
	 * @param array<int, mixed> $rules The rules of one action.
	 *
	 * @return array<int, string>
	 */
	private static function plainGroups(array $rules): array {
		return array_values(array: array_filter(array: $rules, callback: 'is_string'));
	}

	/**
	 * Staff read and write placements, nobody deletes, and the coordinators group is among the readers.
	 *
	 * @return void
	 */
	public function testACoordinatorReadsPlacementsAndStaffWriteThem(): void {
		$authorization = self::authorization(schema: 'BpvPlacement');

		$this->assertSame(expected: self::STAFF_READ, actual: self::plainGroups(rules: $authorization['read']));
		$this->assertContains(needle: 'coordinators', haystack: self::plainGroups(rules: $authorization['read']));
		$this->assertSame(expected: self::STAFF_WRITE, actual: $authorization['create']);
		$this->assertSame(expected: self::STAFF_WRITE, actual: $authorization['update']);
		$this->assertArrayNotHasKey(key: 'delete', array: $authorization);
	}//end testACoordinatorReadsPlacementsAndStaffWriteThem()

	/**
	 * The named coach and the learner are matched by their own user id and no open group reads placements.
	 *
	 * @return void
	 */
	public function testTheNamedCoachAndTheLearnerReadOnlyTheirOwnPlacement(): void {
		$read = self::authorization(schema: 'BpvPlacement')['read'];

		$this->assertContains(needle: ['group' => 'authenticated', 'match' => ['schoolCoachId' => '$userId']], haystack: $read);
		$this->assertContains(needle: ['group' => 'authenticated', 'match' => ['learnerId' => '$userId']], haystack: $read);
		foreach ($read as $rule) {
			if (is_array($rule) === true) {
				$this->assertNotEmpty(actual: $rule['match'], message: 'an authenticated rule must always match a field to the user');
			}
		}

		$this->assertNotContains(needle: 'authenticated', haystack: self::plainGroups(rules: $read));
	}//end testTheNamedCoachAndTheLearnerReadOnlyTheirOwnPlacement()

	/**
	 * Only staff read and register supervisors, so a learner sees no contact details, and nobody deletes.
	 *
	 * @return void
	 */
	public function testOnlyStaffReadAndRegisterSupervisorsAndNoLearnerSeesContactDetails(): void {
		$authorization = self::authorization(schema: 'Praktijkopleider');

		$this->assertSame(expected: self::STAFF_READ, actual: $authorization['read']);
		$this->assertSame(expected: self::STAFF_WRITE, actual: $authorization['create']);
		$this->assertSame(expected: self::STAFF_WRITE, actual: $authorization['update']);
		$this->assertArrayNotHasKey(key: 'delete', array: $authorization);
	}//end testOnlyStaffReadAndRegisterSupervisorsAndNoLearnerSeesContactDetails()

	/**
	 * A supervisor has no Nextcloud account, so no rule matches a field to a user.
	 *
	 * @return void
	 */
	public function testASupervisorCarriesNoSelfMatchBecauseTheyHaveNoAccount(): void {
		$authorization = self::authorization(schema: 'Praktijkopleider');

		foreach ($authorization as $action => $rules) {
			foreach ($rules as $rule) {
				$this->assertIsString(actual: $rule, message: 'the ' . $action . ' rules of a supervisor are plain groups');
			}
		}
	}//end testASupervisorCarriesNoSelfMatchBecauseTheyHaveNoAccount()
}//end class
