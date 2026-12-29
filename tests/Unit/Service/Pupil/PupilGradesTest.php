<?php

/**
 * The weighted grade average of a pupil row on the list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilGrades;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilGrades::class)]
#[UsesClass(\OCA\Learniq\Service\Pupil\PupilFigures::class)]
#[UsesClass(\OCA\Learniq\Service\Pupil\PupilList::class)]
class PupilGradesTest extends TestCase {

	/**
	 * The average is weighted, counts published and revised grades only, and counts the insufficient ones.
	 *
	 * @return void
	 */
	public function testTheAverageIsWeightedOverTheCountingGrades(): void {
		$entries = [
			['courseName' => 'Maths', 'lifecycle' => 'published', 'value' => 8, 'weight' => 2],
			['courseName' => 'Maths', 'lifecycle' => 'revised', 'value' => 4.0, 'weight' => 1],
			['courseName' => 'Maths', 'lifecycle' => 'draft', 'value' => 1],
			['courseName' => 'Maths', 'lifecycle' => 'published', 'value' => 'ten'],
		];

		$grades = (new PupilGrades())->grades(entries: $entries);

		$this->assertSame(expected: ['average' => 6.7, 'insufficient' => 1, 'insufficientSubjects' => 0], actual: $grades);
	}

	/**
	 * A subject whose own average is insufficient is counted apart from the single insufficient grades.
	 *
	 * @return void
	 */
	public function testInsufficientSubjectsAreCounted(): void {
		$entries = [
			['courseName' => 'Maths', 'lifecycle' => 'published', 'value' => 8],
			['courseName' => 'Art', 'lifecycle' => 'published', 'value' => 4],
			['courseId' => 'c9', 'lifecycle' => 'published', 'value' => 5],
		];

		$grades = (new PupilGrades())->grades(entries: $entries);

		$this->assertSame(expected: ['average' => 5.7, 'insufficient' => 2, 'insufficientSubjects' => 2], actual: $grades);
	}

	/**
	 * A grade on a skipped scale does not count; a 5,5 is not insufficient.
	 *
	 * @return void
	 */
	public function testSkippedScalesDoNotCountAndFiveAndAHalfIsEnough(): void {
		$entries = [
			['courseName' => 'Maths', 'lifecycle' => 'published', 'value' => 5.5],
			['courseName' => 'Maths', 'lifecycle' => 'published', 'value' => 1, 'gradeScaleId' => 'band'],
		];

		$grades = (new PupilGrades())->grades(entries: $entries, skipScales: ['band']);

		$this->assertSame(expected: ['average' => 5.5, 'insufficient' => 0, 'insufficientSubjects' => 0], actual: $grades);
	}

	/**
	 * Without any counting grade there is no average.
	 *
	 * @return void
	 */
	public function testWithoutCountingGradesThereIsNoAverage(): void {
		$grades = (new PupilGrades())->grades(entries: [['lifecycle' => 'draft', 'value' => 7]]);

		$this->assertSame(expected: ['average' => null, 'insufficient' => 0, 'insufficientSubjects' => 0], actual: $grades);
		$this->assertSame(
			expected: ['average' => null, 'insufficient' => 0, 'insufficientSubjects' => 0],
			actual: (new PupilGrades())->grades(entries: [])
		);
	}

	/**
	 * Only a published or revised numeric grade on a counted scale has a value.
	 *
	 * @param array<string, mixed> $entry  The grade entry.
	 * @param float|null           $expect The expected value.
	 *
	 * @return void
	 */
	#[DataProvider('countingEntries')]
	public function testCountingValue(array $entry, ?float $expect): void {
		$this->assertSame(expected: $expect, actual: (new PupilGrades())->countingValue(entry: $entry, skipScales: ['band']));
	}

	/**
	 * The grade entries and the value each counts for.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: float|null}>
	 */
	public static function countingEntries(): array {
		return [
			'published integer'  => [['lifecycle' => 'published', 'value' => 7], 7.0],
			'revised float'      => [['lifecycle' => 'revised', 'value' => 6.5], 6.5],
			'draft'              => [['lifecycle' => 'draft', 'value' => 7], null],
			'no lifecycle'       => [['value' => 7], null],
			'string value'       => [['lifecycle' => 'published', 'value' => '7'], null],
			'no value'           => [['lifecycle' => 'published'], null],
			'skipped scale'      => [['lifecycle' => 'published', 'value' => 7, 'gradeScaleId' => 'band'], null],
			'another scale'      => [['lifecycle' => 'published', 'value' => 7, 'gradeScaleId' => 'ten'], 7.0],
		];
	}

	/**
	 * A positive numeric weight is kept, anything else weighs 1.
	 *
	 * @param array<string, mixed> $entry  The grade entry.
	 * @param float                $expect The expected weight.
	 *
	 * @return void
	 */
	#[DataProvider('weights')]
	public function testWeightOf(array $entry, float $expect): void {
		$this->assertSame(expected: $expect, actual: (new PupilGrades())->weightOf(entry: $entry));
	}

	/**
	 * The grade entries and the weight each has.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: float}>
	 */
	public static function weights(): array {
		return [
			'integer weight' => [['weight' => 2], 2.0],
			'float weight'   => [['weight' => 1.5], 1.5],
			'no weight'      => [[], 1.0],
			'zero'           => [['weight' => 0], 1.0],
			'negative'       => [['weight' => -3], 1.0],
			'string'         => [['weight' => '2'], 1.0],
		];
	}
}
