<?php

/**
 * Learniq: the vo set's standing fields are what the roll-up writes.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Grading\SubjectStanding;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * scripts/example-sets/vo.py writes the standing fields itself; they must be
 * what SubjectStanding gives for the same breakdown and plan, so the seed
 * reads as the live roll-up would (vaartveld/Detail).
 */
#[CoversNothing]
class SubjectStandingSeedTest extends TestCase {

	/**
	 * Every current final grade of the vo set matches SubjectStanding.
	 *
	 * @return void
	 */
	public function testTheSeedIsWhatTheRollUpWrites(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/profiles/vo.json'), true);
		$objects = $set['x-openregister']['seedData']['objects'];
		$plans = array_column($objects['curriculum-plan'], null, 'uuid');
		$checked = 0;
		foreach ($objects['final-grade'] as $final) {
			if (($final['current'] ?? false) !== true) {
				continue;
			}

			$expected = (new SubjectStanding())->fieldsOf(breakdown: $final['breakdown'], plan: $plans[$final['curriculumPlanId']], dueAt: $final['nextTestDueAt']);
			foreach ($expected as $field => $value) {
				self::assertEquals($value, $final[$field], $final['slug'] . ' ' . $field);
			}

			$checked++;
		}

		self::assertSame(8, $checked);
	}//end testTheSeedIsWhatTheRollUpWrites()

	/**
	 * Board vaartveld/Detail: Wiskunde A at 5,2 needs a 6,0 on the test of 10 November.
	 *
	 * @return void
	 */
	public function testWiskundeAReadsAsTheBoard(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/profiles/vo.json'), true);
		$rows = array_values(array_filter(
			$set['x-openregister']['seedData']['objects']['final-grade'],
			static fn (array $row): bool => ($row['courseName'] ?? null) === 'Wiskunde A' && ($row['current'] ?? false) === true
		));

		self::assertCount(1, $rows);
		self::assertSame(6.0, $rows[0]['markNeeded']);
		self::assertSame('Toets hoofdstuk 3 en 4', $rows[0]['nextTestName']);
		self::assertSame('2026-11-10T08:30:00+01:00', $rows[0]['nextTestDueAt']);
		self::assertSame([5.1, 5.5, 5.9], [$rows[0]['ifLowerAverage'], $rows[0]['ifAverage'], $rows[0]['ifHigherAverage']]);
	}//end testWiskundeAReadsAsTheBoard()
}//end class
