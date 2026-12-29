<?php

/**
 * A pupil's counting grades: weighted average and how many are insufficient.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilGrades;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilGrades::class)]
#[UsesClass(\OCA\Learniq\Service\Pupil\PupilFigures::class)]
#[UsesClass(\OCA\Learniq\Service\Pupil\PupilList::class)]
class PupilGradesTest extends TestCase {

	/**
	 * Only published and revised numeric grades count, and a skipped scale does not.
	 *
	 * @return void
	 */
	public function testOnlyPublishedAndRevisedNumbersCount(): void {
		$grades = new PupilGrades();

		$this->assertSame(7.5, $grades->countingValue(['value' => 7.5, 'lifecycle' => 'published']));
		$this->assertSame(6.0, $grades->countingValue(['value' => 6, 'lifecycle' => 'revised']));
		$this->assertNull($grades->countingValue(['value' => 7, 'lifecycle' => 'draft']));
		$this->assertNull($grades->countingValue(['value' => 7]));
		$this->assertNull($grades->countingValue(['value' => '7', 'lifecycle' => 'published']));
		$this->assertNull($grades->countingValue(['value' => null, 'lifecycle' => 'published']));
		$this->assertNull($grades->countingValue(['value' => 7, 'lifecycle' => 'published', 'gradeScaleId' => 'letters'], ['letters']));
		$this->assertSame(7.0, $grades->countingValue(['value' => 7, 'lifecycle' => 'published', 'gradeScaleId' => 'numbers'], ['letters']));
	}//end testOnlyPublishedAndRevisedNumbersCount()

	/**
	 * A weight is a positive number; anything else weighs one.
	 *
	 * @return void
	 */
	public function testAWeightIsPositiveOrOne(): void {
		$grades = new PupilGrades();

		$this->assertSame(2.0, $grades->weightOf(['weight' => 2]));
		$this->assertSame(0.5, $grades->weightOf(['weight' => 0.5]));
		$this->assertSame(1.0, $grades->weightOf(['weight' => 0]));
		$this->assertSame(1.0, $grades->weightOf(['weight' => -3]));
		$this->assertSame(1.0, $grades->weightOf(['weight' => '2']));
		$this->assertSame(1.0, $grades->weightOf([]));
	}//end testAWeightIsPositiveOrOne()

	/**
	 * The average is weighted over counting grades; insufficient grades and subjects are counted.
	 *
	 * @return void
	 */
	public function testTheAverageIsWeightedAndInsufficientOnesAreCounted(): void {
		$entries = [
			['value' => 8, 'weight' => 2, 'lifecycle' => 'published', 'courseName' => 'Maths'],
			['value' => 4, 'lifecycle' => 'revised', 'courseName' => 'Maths'],
			['value' => 5, 'lifecycle' => 'published', 'courseName' => 'Dutch'],
			['value' => 3, 'lifecycle' => 'draft', 'courseName' => 'Dutch'],
			['value' => 2, 'lifecycle' => 'published', 'courseName' => 'Art', 'gradeScaleId' => 'letters'],
		];

		$result = (new PupilGrades())->grades($entries, ['letters']);

		$this->assertSame(['average' => 6.3, 'insufficient' => 2, 'insufficientSubjects' => 1], $result);
	}//end testTheAverageIsWeightedAndInsufficientOnesAreCounted()

	/**
	 * With no counting grade there is no average and nothing is insufficient.
	 *
	 * @return void
	 */
	public function testNoCountingGradeGivesNoAverage(): void {
		$result = (new PupilGrades())->grades([['value' => 3, 'lifecycle' => 'draft']]);

		$this->assertSame(['average' => null, 'insufficient' => 0, 'insufficientSubjects' => 0], $result);
		$this->assertSame(['average' => null, 'insufficient' => 0, 'insufficientSubjects' => 0], (new PupilGrades())->grades([]));
	}//end testNoCountingGradeGivesNoAverage()

	/**
	 * A grade below 5.5 is insufficient and 5.5 itself is not, once per entry and once per subject average.
	 *
	 * @return void
	 */
	public function testAFiveAndAHalfIsSufficient(): void {
		$entries = [
			['value' => 5.0, 'lifecycle' => 'published', 'courseName' => 'Maths'],
			['value' => 4.0, 'lifecycle' => 'published', 'courseName' => 'Maths'],
			['value' => 5.5, 'lifecycle' => 'published', 'courseName' => 'Dutch'],
			['value' => 8.0, 'lifecycle' => 'published', 'courseName' => 'Art'],
		];

		$result = (new PupilGrades())->grades($entries);

		$this->assertSame(['average' => 5.6, 'insufficient' => 2, 'insufficientSubjects' => 1], $result);
	}//end testAFiveAndAHalfIsSufficient()
}//end class
