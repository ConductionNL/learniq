<?php

/**
 * Learniq LessonProgress tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LessonProgress;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A completed xAPI statement becomes one lesson completion, and only for a verified learner.
 *
 * @spec openspec/specs/progress-tracking/spec.md#requirement-xapi-completion-statements-are-wired-into-per-lesson-completion-not-duplicated
 */
#[CoversClass(\OCA\Learniq\Service\LessonProgress::class)]
class LessonProgressTest extends TestCase {

	/**
	 * Rows findAll answers, keyed by the schema it is asked for.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * The objects saveObject received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The warnings the logger received.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * The service under test, over a fake object service.
	 *
	 * @var LessonProgress
	 */
	private LessonProgress $progress;

	/**
	 * Build the service over a fake object service that reads $this->rows and records saves.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows     = [];
		$this->saved    = [];
		$this->warnings = [];

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $query): array {
				return $this->rows[$query['filters']['schema']] ?? [];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				return $this->createMock(ObjectEntity::class);
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		$this->progress = new LessonProgress(objectService: $objects, logger: $logger);
	}//end setUp()

	/**
	 * A verb that is not a completion verb is ignored without any write.
	 *
	 * @return void
	 */
	public function testANonCompletionVerbWritesNothing(): void {
		$this->rows['lesson'] = [['id' => 'l1', 'courseId' => 'c1']];

		$this->progress->record(
			statement: ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/attempted'], 'lessonId' => 'l1', 'verified_actor_id' => 'u1'],
			completedAt: '2026-12-30T10:00:00+00:00'
		);

		$this->assertSame(expected: [], actual: $this->saved);
	}//end testANonCompletionVerbWritesNothing()

	/**
	 * A statement without a server-stamped actor is skipped and a warning is logged.
	 *
	 * @return void
	 */
	public function testAStatementWithoutAVerifiedActorIsSkippedWithAWarning(): void {
		$this->rows['lesson'] = [['id' => 'l1', 'courseId' => 'c1']];

		$this->progress->record(
			statement: ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed'], 'lessonId' => 'l1', 'actor' => ['name' => 'Mallory']],
			completedAt: '2026-12-30T10:00:00+00:00'
		);

		$this->assertSame(expected: [], actual: $this->saved);
		$this->assertCount(expectedCount: 1, haystack: $this->warnings);
		$this->assertStringContainsString(needle: 'verified_actor_id', haystack: $this->warnings[0]);
	}//end testAStatementWithoutAVerifiedActorIsSkippedWithAWarning()

	/**
	 * A lesson that cannot be found, or has no course, is skipped without a write.
	 *
	 * @return void
	 */
	public function testAnUnresolvableLessonWritesNothing(): void {
		$statement = ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed'], 'lessonId' => 'l1', 'verified_actor_id' => 'u1'];

		$this->progress->record(statement: $statement, completedAt: '2026-12-30T10:00:00+00:00');
		$this->assertSame(expected: [], actual: $this->saved);

		$this->rows['lesson'] = [['id' => 'l1']];
		$this->progress->record(statement: $statement, completedAt: '2026-12-30T10:00:00+00:00');
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnUnresolvableLessonWritesNothing()

	/**
	 * A completed statement stores one completion with the learner, lesson, course, active enrolment, score and time.
	 *
	 * @return void
	 */
	public function testACompletedStatementStoresOneCompletion(): void {
		$this->rows['lesson']    = [['id' => 'l1', 'courseId' => 'c1']];
		$this->rows['enrolment'] = [['id' => 'e1']];

		$this->progress->record(
			statement: [
				'verb'              => ['id' => 'http://adlnet.gov/expapi/verbs/completed'],
				'lessonId'          => 'l1',
				'verified_actor_id' => 'u1',
				'tenant_id'         => 't1',
				'result'            => ['score' => ['scaled' => 0.8]],
			],
			completedAt: '2026-12-30T10:00:00+00:00'
		);

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(
			expected: [
				'learnerId'   => 'u1',
				'lessonId'    => 'l1',
				'courseId'    => 'c1',
				'enrolmentId' => 'e1',
				'source'      => 'xapi',
				'verb'        => 'http://adlnet.gov/expapi/verbs/completed',
				'score'       => 0.8,
				'completedAt' => '2026-12-30T10:00:00+00:00',
				'tenant_id'   => 't1',
			],
			actual: $this->saved[0]
		);
	}//end testACompletedStatementStoresOneCompletion()

	/**
	 * A learner without an active or pending enrolment still gets a completion, with a null enrolment.
	 *
	 * @return void
	 */
	public function testACompletionWithoutAnEnrolmentKeepsANullEnrolmentId(): void {
		$this->rows['lesson'] = [['uuid' => 'l9', 'courseId' => 'c1']];

		$this->progress->record(
			statement: ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed'], 'lessonId' => 'l9', 'verified_actor_id' => 'u1'],
			completedAt: '2026-12-30T10:00:00+00:00'
		);

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertNull(actual: $this->saved[0]['enrolmentId']);
		$this->assertSame(expected: 'l9', actual: $this->saved[0]['lessonId']);
		$this->assertNull(actual: $this->saved[0]['score']);
	}//end testACompletionWithoutAnEnrolmentKeepsANullEnrolmentId()

	/**
	 * A second completion of the same lesson in the same enrolment updates the stored row, keeping its fields.
	 *
	 * @return void
	 */
	public function testARepeatedCompletionUpdatesTheExistingRow(): void {
		$this->rows['lesson']            = [['id' => 'l1', 'courseId' => 'c1']];
		$this->rows['enrolment']         = [['id' => 'e1']];
		$this->rows['lesson-completion'] = [
			['id' => 'x1', 'learnerId' => 'u1', 'lessonId' => 'l1', 'enrolmentId' => 'e0', 'note' => 'other enrolment'],
			['id' => 'x2', 'learnerId' => 'u1', 'lessonId' => 'l1', 'enrolmentId' => 'e1', 'note' => 'kept'],
		];

		$this->progress->record(
			statement: ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/passed'], 'lessonId' => 'l1', 'verified_actor_id' => 'u1'],
			completedAt: '2026-12-30T11:00:00+00:00'
		);

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'x2', actual: $this->saved[0]['id']);
		$this->assertSame(expected: 'kept', actual: $this->saved[0]['note']);
		$this->assertSame(expected: '2026-12-30T11:00:00+00:00', actual: $this->saved[0]['completedAt']);
		$this->assertSame(expected: 'http://adlnet.gov/expapi/verbs/passed', actual: $this->saved[0]['verb']);
	}//end testARepeatedCompletionUpdatesTheExistingRow()
}//end class
