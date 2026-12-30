<?php

/**
 * Learniq LessonReleaseEvaluator lookup unit tests.
 *
 * Covers the two public lookups the evaluator and its callers share:
 * hasCompleted() (a completed or passed xAPI statement for the lesson) and
 * bestScore() (the best graded attempt), including the tenant filter that is
 * sent only when a tenant is known.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Release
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
 * @spec openspec/specs/course-management/spec.md#requirement-lesson-declares-per-learner-release-conditions
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Release;

use OCA\Learniq\Service\LessonReleaseEvaluator;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LessonReleaseEvaluator::hasCompleted() and ::bestScore().
 */
#[CoversClass(\OCA\Learniq\Service\LessonReleaseEvaluator::class)]
#[UsesClass(\OCA\Learniq\Service\AssessmentAccessPolicy::class)]
#[UsesClass(\OCA\Learniq\Service\ResultResponseSum::class)]
class LessonReleaseEvaluatorLookupTest extends TestCase {

	/**
	 * Build an evaluator whose findAll() returns the rows and records its query.
	 *
	 * @param array<int, mixed> $rows  Rows findAll() returns.
	 * @param array|null        $query Receives the findAll() argument.
	 *
	 * @return LessonReleaseEvaluator
	 */
	private function evaluatorReturning(array $rows, ?array &$query): LessonReleaseEvaluator {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use ($rows, &$query): array {
				$query = $config;
				return $rows;
			}
		);

		return new LessonReleaseEvaluator(objectService: $objectService);
	}//end evaluatorReturning()

	/**
	 * A completed statement counts as completion, and the query is scoped.
	 *
	 * @return void
	 */
	public function testHasCompletedIsTrueForACompletedStatement(): void {
		$query = null;
		$evaluator = $this->evaluatorReturning(rows: [
				['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/experienced']],
				['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed']],
			], query: $query);

		$this->assertTrue(condition: $evaluator->hasCompleted(lessonId: 'lesson-1', learnerId: 'learner-1', tenantId: 'tenant-1'));
		$this->assertSame(expected: 'lesson-1', actual: $query['filters']['lessonId']);
		$this->assertSame(expected: 'learner-1', actual: $query['filters']['verified_actor_id']);
		$this->assertSame(expected: 'tenant-1', actual: $query['filters']['tenant_id']);
		$this->assertSame(expected: 'learniq', actual: $query['filters']['register']);
		$this->assertSame(expected: 'xapi-statement', actual: $query['filters']['schema']);
	}//end testHasCompletedIsTrueForACompletedStatement()

	/**
	 * A passed statement counts as completion too.
	 *
	 * @return void
	 */
	public function testHasCompletedIsTrueForAPassedStatement(): void {
		$query = null;
		$evaluator = $this->evaluatorReturning(rows: [['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/passed']]], query: $query);

		$this->assertTrue(condition: $evaluator->hasCompleted(lessonId: 'lesson-1', learnerId: 'learner-1', tenantId: ''));
	}//end testHasCompletedIsTrueForAPassedStatement()

	/**
	 * Other verbs and malformed statements are not completion; no tenant, no tenant filter.
	 *
	 * @return void
	 */
	public function testHasCompletedIsFalseWithoutACompletionVerb(): void {
		$query = null;
		$evaluator = $this->evaluatorReturning(rows: [
				['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/attempted']],
				['actor' => 'no verb at all'],
			], query: $query);

		$this->assertFalse(condition: $evaluator->hasCompleted(lessonId: 'lesson-1', learnerId: 'learner-1', tenantId: ''));
		$this->assertArrayNotHasKey(key: 'tenant_id', array: $query['filters']);
	}//end testHasCompletedIsFalseWithoutACompletionVerb()

	/**
	 * Objects are read through jsonSerialize().
	 *
	 * @return void
	 */
	public function testHasCompletedReadsSerialisableObjects(): void {
		$query = null;
		$statement = new class implements \JsonSerializable {
			/**
			 * The statement as data.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed']];
			}
		};
		$evaluator = $this->evaluatorReturning(rows: [$statement], query: $query);

		$this->assertTrue(condition: $evaluator->hasCompleted(lessonId: 'lesson-1', learnerId: 'learner-1', tenantId: ''));
	}//end testHasCompletedReadsSerialisableObjects()

	/**
	 * The best graded attempt wins, and the query asks for graded results only.
	 *
	 * @return void
	 */
	public function testBestScoreIsTheHighestAttemptSum(): void {
		$query = null;
		$evaluator = $this->evaluatorReturning(rows: [
				['responses' => [['autoScore' => 2], ['manualScore' => 1.5]]],
				['responses' => [['autoScore' => 5]]],
				['responses' => [['autoScore' => 1]]],
			], query: $query);

		$this->assertSame(expected: 5.0, actual: $evaluator->bestScore(assessmentId: 'exam-1', learnerId: 'learner-1', tenantId: 'tenant-1'));
		$this->assertSame(expected: 'graded', actual: $query['filters']['lifecycle']);
		$this->assertSame(expected: 'exam-1', actual: $query['filters']['assessmentId']);
		$this->assertSame(expected: 'learner-1', actual: $query['filters']['learnerId']);
		$this->assertSame(expected: 'tenant-1', actual: $query['filters']['tenant_id']);
		$this->assertSame(expected: 'assessment-result', actual: $query['filters']['schema']);
	}//end testBestScoreIsTheHighestAttemptSum()

	/**
	 * No graded attempt means no score, which differs from a score of zero.
	 *
	 * @return void
	 */
	public function testBestScoreIsNullWithoutAttempts(): void {
		$query = null;
		$evaluator = $this->evaluatorReturning(rows: [], query: $query);

		$this->assertNull(actual: $evaluator->bestScore(assessmentId: 'exam-1', learnerId: 'learner-1', tenantId: ''));
		$this->assertArrayNotHasKey(key: 'tenant_id', array: $query['filters']);
	}//end testBestScoreIsNullWithoutAttempts()

	/**
	 * An attempt with no responses scores zero, not null.
	 *
	 * @return void
	 */
	public function testBestScoreIsZeroForAnAttemptWithoutResponses(): void {
		$query = null;
		$evaluator = $this->evaluatorReturning(rows: [['responses' => null]], query: $query);

		$this->assertSame(expected: 0.0, actual: $evaluator->bestScore(assessmentId: 'exam-1', learnerId: 'learner-1', tenantId: ''));
	}//end testBestScoreIsZeroForAnAttemptWithoutResponses()
}//end class
