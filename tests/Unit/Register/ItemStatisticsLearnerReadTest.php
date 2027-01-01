<?php

/**
 * A learner cannot read an item's psychometric statistics.
 *
 * ItemStatistics holds the classical-test-theory figures of one item within
 * one assessment (p-value, item-total correlation, distractor analysis). The
 * register grants read to staff groups only and marks the schema read-only,
 * so a learner account is refused by the object API's authorization block.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assessment/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Pins the staff-only read and the write limits of the ItemStatistics schema.
 */
class ItemStatisticsLearnerReadTest extends TestCase {

	/**
	 * The ItemStatistics schema of the shipped register.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		$register = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json'),
			associative: true
		);

		return $register['components']['schemas']['ItemStatistics'];
	}//end schema()

	/**
	 * The read grant names staff groups and none a learner or guardian belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-learner-cannot-read-an-items-psychometric-statistics
	 */
	public function testALearnerCannotReadAnItemsPsychometricStatistics(): void {
		$read = self::schema()['authorization']['read'] ?? [];

		self::assertNotSame([], $read, 'The schema must name who may read, or the default would apply.');
		foreach (['learners', 'pupils', 'students', 'guardians', 'parents', 'public', 'authenticated'] as $audience) {
			self::assertNotContains($audience, $read, $audience . ' must not read item statistics');
		}

		self::assertContains('instructors', $read);
	}//end testALearnerCannotReadAnItemsPsychometricStatistics()

	/**
	 * The schema is derived data: read-only for everyone, and only staff groups may write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-learner-cannot-read-an-items-psychometric-statistics
	 */
	public function testTheStatisticsAreReadOnlyAndStaffWritten(): void {
		$schema = self::schema();
		$authorization = $schema['authorization'];

		self::assertTrue($schema['x-openregister']['readOnly']);
		foreach (['create', 'update'] as $action) {
			self::assertNotContains('learners', $authorization[$action] ?? [], $action);
			self::assertEmpty(array_diff($authorization[$action] ?? [], ['instructors', 'hr', 'compliance-officers', 'team-leads']), $action);
		}
	}//end testTheStatisticsAreReadOnlyAndStaffWritten()
}//end class
