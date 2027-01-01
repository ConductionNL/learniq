<?php

/**
 * Learniq lesson labels unit tests: a lesson's title and hour on a teacher's today.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\LessonLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The title and hour labels of a lesson.
 */
#[CoversClass(LessonLabels::class)]
class LessonLabelsTest extends TestCase {

	/**
	 * A title without the cohort name gets the cohort appended after a middle dot.
	 *
	 * @return void
	 */
	public function testATitleGetsItsCohortAppended(): void {
		self::assertSame(
			expected: 'Biology · 3B',
			actual: (new LessonLabels())->titleOf(session: ['title' => '  Biology '], cohortName: '3B')
		);
	}//end testATitleGetsItsCohortAppended()

	/**
	 * A title that already names the cohort stays as it is, trimmed.
	 *
	 * @return void
	 */
	public function testATitleThatNamesItsCohortIsNotRepeated(): void {
		self::assertSame(
			expected: 'Biology 3B',
			actual: (new LessonLabels())->titleOf(session: ['title' => 'Biology 3B '], cohortName: '3B')
		);
	}//end testATitleThatNamesItsCohortIsNotRepeated()

	/**
	 * Without a cohort the title stands alone; without a title the cohort does.
	 *
	 * @return void
	 */
	public function testAMissingTitleOrCohortLeavesTheOther(): void {
		$labels = new LessonLabels();

		self::assertSame(expected: 'Biology', actual: $labels->titleOf(session: ['title' => 'Biology'], cohortName: ''));
		self::assertSame(expected: '3B', actual: $labels->titleOf(session: [], cohortName: '3B'));
		self::assertSame(expected: '', actual: $labels->titleOf(session: ['title' => ' '], cohortName: ''));
	}//end testAMissingTitleOrCohortLeavesTheOther()

	/**
	 * An hour reads as its number, and no hour as an empty text.
	 *
	 * @return void
	 */
	public function testTheHourReadsAsItsNumberOrNothing(): void {
		$labels = new LessonLabels();

		self::assertSame(expected: '3', actual: $labels->hourText(hour: 3));
		self::assertSame(expected: '0', actual: $labels->hourText(hour: 0));
		self::assertSame(expected: '', actual: $labels->hourText(hour: null));
	}//end testTheHourReadsAsItsNumberOrNothing()
}//end class
