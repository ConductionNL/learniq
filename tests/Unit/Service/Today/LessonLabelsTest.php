<?php

/**
 * Unit tests for LessonLabels
 *
 * @category Test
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * How a lesson row on the teacher's today list is worded.
 */
#[CoversClass(LessonLabels::class)]
class LessonLabelsTest extends TestCase {

	/**
	 * Title cases: the lesson, the group and the title shown.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function titles(): array {
		return [
			'group is appended' => [['title' => 'Nederlands'], '3HV-B', 'Nederlands · 3HV-B'],
			'title already names the group' => [['title' => 'Nederlands 3HV-B'], '3HV-B', 'Nederlands 3HV-B'],
			'no group' => [['title' => 'Nederlands'], '', 'Nederlands'],
			'no title shows the group' => [[], '3HV-B', '3HV-B'],
			'blank title shows the group' => [['title' => '   '], '3HV-B', '3HV-B'],
			'title is trimmed' => [['title' => '  Wiskunde '], '', 'Wiskunde'],
			'nothing at all' => [[], '', ''],
		];
	}//end titles()

	/**
	 * The title names the group once, and never produces a dangling separator.
	 *
	 * @param array<string, mixed> $session  The lesson.
	 * @param string               $cohort   The group's name.
	 * @param string               $expected The title.
	 *
	 * @return void
	 */
	#[DataProvider('titles')]
	public function testTitleOf(array $session, string $cohort, string $expected): void {
		self::assertSame($expected, (new LessonLabels())->titleOf(session: $session, cohortName: $cohort));
	}//end testTitleOf()

	/**
	 * The lesson hour is text, and a lesson without one has none.
	 *
	 * @return void
	 */
	public function testHourText(): void {
		$labels = new LessonLabels();

		self::assertSame('3', $labels->hourText(hour: 3));
		self::assertSame('0', $labels->hourText(hour: 0));
		self::assertSame('', $labels->hourText(hour: null));
	}//end testHourText()
}//end class
