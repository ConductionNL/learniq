<?php

/**
 * The weighted grade average of a pupil row on the pupil list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilFigures;
use OCA\Learniq\Service\Pupil\PupilGrades;
use OCA\Learniq\Service\Pupil\PupilList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PupilGrades::class)]
#[UsesClass(PupilFigures::class)]
#[UsesClass(PupilList::class)]
class PupilGradesTest extends TestCase {

	/**
	 * A grade entry.
	 *
	 * @param mixed  $value     The grade value.
	 * @param string $lifecycle The entry's state.
	 * @param mixed  $weight    The weight, or null to leave it out.
	 * @param string $course    The course name.
	 * @param string $scale     The grade scale id.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(mixed $value, string $lifecycle='published', mixed $weight=null, string $course='Dutch', string $scale=''): array {
		$entry = ['value' => $value, 'lifecycle' => $lifecycle, 'courseName' => $course, 'gradeScaleId' => $scale];
		if ($weight !== null) {
			$entry['weight'] = $weight;
		}

		return $entry;
	}//end entry()

	/**
	 * The average weighs each counting grade by its weight and rounds to one decimal.
	 *
	 * @return void
	 */
	public function testTheAverageIsWeighted(): void {
		$result = (new PupilGrades())->grades(entries: [self::entry(value: 8.0, weight: 3), self::entry(value: 6.0, weight: 1)]);

		$this->assertSame(expected: 7.5, actual: $result['average']);
		$this->assertSame(expected: 0, actual: $result['insufficient']);
		$this->assertSame(expected: 0, actual: $result['insufficientSubjects']);
	}//end testTheAverageIsWeighted()

	/**
	 * Only published and revised grades count, and a pupil without any has no average.
	 *
	 * @return void
	 */
	public function testOnlyPublishedAndRevisedGradesCount(): void {
		$entries = [self::entry(value: 4.0, lifecycle: 'draft'), self::entry(value: 9.0, lifecycle: 'revised'), self::entry(value: 7.0)];
		$result  = (new PupilGrades())->grades(entries: $entries);

		$this->assertSame(expected: 8.0, actual: $result['average']);

		$none = (new PupilGrades())->grades(entries: [self::entry(value: 4.0, lifecycle: 'draft')]);
		$this->assertNull(actual: $none['average']);
		$this->assertSame(expected: 0, actual: $none['insufficient']);
	}//end testOnlyPublishedAndRevisedGradesCount()

	/**
	 * A grade below 5.5 is insufficient, once per entry and once per subject average.
	 *
	 * @return void
	 */
	public function testInsufficientGradesAreCounted(): void {
		$entries = [
			self::entry(value: 5.0, course: 'Maths'),
			self::entry(value: 4.0, course: 'Maths'),
			self::entry(value: 5.5, course: 'Dutch'),
			self::entry(value: 8.0, course: 'Art'),
		];
		$result  = (new PupilGrades())->grades(entries: $entries);

		$this->assertSame(expected: 2, actual: $result['insufficient']);
		$this->assertSame(expected: 1, actual: $result['insufficientSubjects']);
		$this->assertSame(expected: 5.6, actual: $result['average']);
	}//end testInsufficientGradesAreCounted()

	/**
	 * A grade on a skipped scale never counts, neither in the average nor in the tallies.
	 *
	 * @return void
	 */
	public function testASkippedScaleNeverCounts(): void {
		$entries = [self::entry(value: 3.0, scale: 'band'), self::entry(value: 8.0, scale: 'ten')];
		$result  = (new PupilGrades())->grades(entries: $entries, skipScales: ['band']);

		$this->assertSame(expected: 8.0, actual: $result['average']);
		$this->assertSame(expected: 0, actual: $result['insufficient']);
		$this->assertNull(actual: (new PupilGrades())->countingValue(entry: $entries[0], skipScales: ['band']));
		$this->assertSame(expected: 3.0, actual: (new PupilGrades())->countingValue(entry: $entries[0]));
	}//end testASkippedScaleNeverCounts()

	/**
	 * A value that is no number, or no value at all, does not count.
	 *
	 * @return void
	 */
	public function testANonNumericValueDoesNotCount(): void {
		$grades = new PupilGrades();

		$this->assertNull(actual: $grades->countingValue(entry: self::entry(value: '7.5')));
		$this->assertNull(actual: $grades->countingValue(entry: self::entry(value: null)));
		$this->assertNull(actual: $grades->countingValue(entry: ['lifecycle' => 'published']));
		$this->assertSame(expected: 7.0, actual: $grades->countingValue(entry: self::entry(value: 7)));
	}//end testANonNumericValueDoesNotCount()

	/**
	 * A positive numeric weight is used as it is; anything else weighs 1.
	 *
	 * @return void
	 */
	public function testAWeightIsPositiveOrOne(): void {
		$grades = new PupilGrades();

		$this->assertSame(expected: 2.5, actual: $grades->weightOf(entry: ['weight' => 2.5]));
		$this->assertSame(expected: 3.0, actual: $grades->weightOf(entry: ['weight' => 3]));
		$this->assertSame(expected: 1.0, actual: $grades->weightOf(entry: []));
		$this->assertSame(expected: 1.0, actual: $grades->weightOf(entry: ['weight' => 0]));
		$this->assertSame(expected: 1.0, actual: $grades->weightOf(entry: ['weight' => -2]));
		$this->assertSame(expected: 1.0, actual: $grades->weightOf(entry: ['weight' => '4']));
	}//end testAWeightIsPositiveOrOne()
}//end class
