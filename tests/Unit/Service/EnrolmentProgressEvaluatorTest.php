<?php

/**
 * Learniq EnrolmentProgressEvaluator unit tests.
 *
 * @category Tests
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
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\EnrolmentProgressEvaluator;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The progress percentage is the completed share of the course's published lessons,
 * never a divide-by-zero, and a retake only counts the completions of its own enrolment.
 */
#[CoversClass(EnrolmentProgressEvaluator::class)]
class EnrolmentProgressEvaluatorTest extends TestCase {

	/**
	 * Build the evaluator over a store that holds the given completions and published lessons.
	 *
	 * @param array<int, array<string, mixed>> $completions The learner's lesson completions.
	 * @param int                              $published   How many published lessons the course has.
	 *
	 * @return EnrolmentProgressEvaluator
	 */
	private function evaluator(array $completions, int $published): EnrolmentProgressEvaluator {
		$objectService = $this->createStub(type: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $query) use ($completions, $published): array {
				if (($query['filters']['schema'] ?? '') === 'lesson-completion') {
					return $completions;
				}

				if (($query['filters']['lifecycle'] ?? '') !== 'published') {
					return [];
				}

				return array_fill(start_index: 0, count: $published, value: ['id' => 'lesson']);
			}
		);

		return new EnrolmentProgressEvaluator(objectService: $objectService);
	}//end evaluator()

	/**
	 * Three of four published lessons completed is 75 percent.
	 *
	 * @return void
	 */
	public function testPercentIsTheCompletedShareOfPublishedLessons(): void {
		$completions = [['lessonId' => 'a'], ['lessonId' => 'b'], ['lessonId' => 'c']];

		$result = $this->evaluator(completions: $completions, published: 4)->evaluate(learnerId: 'anna', courseId: 'course-1');

		$this->assertSame(
			expected: ['progressPercent' => 75, 'completedLessonCount' => 3, 'totalPublishedLessonCount' => 4],
			actual: $result
		);
	}//end testPercentIsTheCompletedShareOfPublishedLessons()

	/**
	 * The percentage is rounded to the nearest whole number.
	 *
	 * @return void
	 */
	public function testPercentIsRounded(): void {
		$completions = [['lessonId' => 'a']];

		$result = $this->evaluator(completions: $completions, published: 3)->evaluate(learnerId: 'anna', courseId: 'course-1');

		$this->assertSame(expected: 33, actual: $result['progressPercent']);
	}//end testPercentIsRounded()

	/**
	 * Before any lesson is completed the percentage is 0, not an error.
	 *
	 * @return void
	 */
	public function testNoCompletionsIsZeroPercent(): void {
		$result = $this->evaluator(completions: [], published: 5)->evaluate(learnerId: 'anna', courseId: 'course-1');

		$this->assertSame(expected: 0, actual: $result['progressPercent']);
		$this->assertSame(expected: 0, actual: $result['completedLessonCount']);
		$this->assertSame(expected: 5, actual: $result['totalPublishedLessonCount']);
	}//end testNoCompletionsIsZeroPercent()

	/**
	 * A course with no published lessons gives 0 percent instead of dividing by zero.
	 *
	 * @return void
	 */
	public function testNoPublishedLessonsIsZeroPercent(): void {
		$result = $this->evaluator(completions: [['lessonId' => 'a']], published: 0)->evaluate(learnerId: 'anna', courseId: 'course-1');

		$this->assertSame(expected: 0, actual: $result['progressPercent']);
		$this->assertSame(expected: 1, actual: $result['completedLessonCount']);
		$this->assertSame(expected: 0, actual: $result['totalPublishedLessonCount']);
	}//end testNoPublishedLessonsIsZeroPercent()

	/**
	 * With an enrolment, a completion tied to an earlier enrolment never counts, so a retake starts at zero.
	 *
	 * @return void
	 */
	public function testCompletionOfAnEarlierEnrolmentDoesNotCount(): void {
		$completions = [
			['lessonId' => 'a', 'enrolmentId' => 'enrolment-old'],
			['lessonId' => 'b', 'enrolmentId' => 'enrolment-new'],
		];
		$enrolment   = ['id' => 'enrolment-new', 'created' => '2026-12-01T10:00:00+00:00'];

		$result = $this->evaluator(completions: $completions, published: 2)->evaluate(
			learnerId: 'anna',
			courseId: 'course-1',
			enrolment: $enrolment
		);

		$this->assertSame(expected: 1, actual: $result['completedLessonCount']);
		$this->assertSame(expected: 50, actual: $result['progressPercent']);
	}//end testCompletionOfAnEarlierEnrolmentDoesNotCount()

	/**
	 * With an enrolment, each lesson counts once even when it was completed twice.
	 *
	 * @return void
	 */
	public function testEachLessonCountsOnce(): void {
		$completions = [
			['lessonId' => 'a', 'enrolmentId' => 'e-1'],
			['lessonId' => 'a', 'enrolmentId' => 'e-1'],
		];

		$result = $this->evaluator(completions: $completions, published: 2)->evaluate(
			learnerId: 'anna',
			courseId: 'course-1',
			enrolment: ['id' => 'e-1']
		);

		$this->assertSame(expected: 1, actual: $result['completedLessonCount']);
	}//end testEachLessonCountsOnce()

	/**
	 * Without an enrolment every completion row of the learner for the course counts.
	 *
	 * @return void
	 */
	public function testWithoutEnrolmentEveryRowCounts(): void {
		$completions = [
			['lessonId' => 'a', 'enrolmentId' => 'e-old'],
			['lessonId' => 'a', 'enrolmentId' => 'e-new'],
		];

		$result = $this->evaluator(completions: $completions, published: 4)->evaluate(learnerId: 'anna', courseId: 'course-1');

		$this->assertSame(expected: 2, actual: $result['completedLessonCount']);
	}//end testWithoutEnrolmentEveryRowCounts()

	/**
	 * A completion tied to an enrolment belongs to it only when the ids match, and never when the enrolment has no id.
	 *
	 * @return void
	 */
	public function testTiedCompletionBelongsOnlyToItsEnrolment(): void {
		$evaluator = $this->evaluator(completions: [], published: 0);

		$this->assertTrue(
			condition: $evaluator->belongsToEnrolment(completion: ['enrolmentId' => 'e-1'], enrolment: ['id' => 'e-1'])
		);
		$this->assertTrue(
			condition: $evaluator->belongsToEnrolment(completion: ['enrolmentId' => 'e-1'], enrolment: ['uuid' => 'e-1'])
		);
		$this->assertFalse(
			condition: $evaluator->belongsToEnrolment(completion: ['enrolmentId' => 'e-1'], enrolment: ['id' => 'e-2'])
		);
		$this->assertFalse(
			condition: $evaluator->belongsToEnrolment(completion: ['enrolmentId' => 'e-1'], enrolment: ['created' => '2026-12-01'])
		);
	}//end testTiedCompletionBelongsOnlyToItsEnrolment()

	/**
	 * An untied completion counts when it was completed at or after the enrolment was created, read from
	 * the register metadata or the plain field, and not when the dates are missing or earlier.
	 *
	 * @return void
	 */
	public function testUntiedCompletionCountsOnlyAfterTheEnrolmentStarted(): void {
		$evaluator = $this->evaluator(completions: [], published: 0);
		$enrolment = ['id' => 'e-1', '@self' => ['created' => '2026-12-01T10:00:00+00:00']];

		$this->assertTrue(
			condition: $evaluator->belongsToEnrolment(completion: ['completedAt' => '2026-12-01T10:00:00+00:00'], enrolment: $enrolment)
		);
		$plainCreated = ['created' => '2026-12-01T10:00:00+00:00'];
		$this->assertTrue(
			condition: $evaluator->belongsToEnrolment(completion: ['completedAt' => '2026-12-05T08:00:00+00:00'], enrolment: $plainCreated)
		);
		$this->assertFalse(
			condition: $evaluator->belongsToEnrolment(completion: ['completedAt' => '2026-11-30T23:00:00+00:00'], enrolment: $enrolment)
		);
		$this->assertFalse(
			condition: $evaluator->belongsToEnrolment(completion: ['lessonId' => 'a'], enrolment: $enrolment)
		);
		$this->assertFalse(
			condition: $evaluator->belongsToEnrolment(completion: ['completedAt' => '2026-12-05T08:00:00+00:00'], enrolment: ['id' => 'e-1'])
		);
	}//end testUntiedCompletionCountsOnlyAfterTheEnrolmentStarted()
}//end class
