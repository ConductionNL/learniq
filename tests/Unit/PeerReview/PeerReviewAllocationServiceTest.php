<?php

/**
 * Learniq PeerReviewAllocationService unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\PeerReview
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
 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\PeerReview;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\PeerReviewAllocationService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PeerReviewAllocationService::allocate().
 */
class PeerReviewAllocationServiceTest extends TestCase {

	private const ASSIGNMENT_ID = 'assignment-1';

	/**
	 * Recorded saveObject() calls, captured by the ObjectService stub used per test.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * Recorded findAll() calls: config and RBAC flag.
	 *
	 * @var array<int, array{config: array<string, mixed>, rbac: bool}>
	 */
	private array $reads = [];

	/**
	 * Reset the capture buffer before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
		$this->reads = [];
	}//end setUp()

	/**
	 * Build a service wired to the given Assignment/Submissions/existing-PeerReviews.
	 *
	 * @param array<string,mixed> $assignment Assignment fixture.
	 * @param array<int,array<string,mixed>> $submissions Submission fixtures.
	 * @param array<int,array<string,mixed>> $existingReviews Existing PeerReview fixtures.
	 *
	 * @return PeerReviewAllocationService
	 */
	private function makeService(array $assignment, array $submissions, array $existingReviews = []): PeerReviewAllocationService {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($assignment) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'assignment' && $id === self::ASSIGNMENT_ID) {
					return OrEntityFactory::make($assignment, 'assignment');
				}

				return null;
			}
		);

		// Answers the way OpenRegister does: register and schema are read ONLY
		// from `filters` (ObjectService::prepareFindAllConfig()); passed at the
		// top level they are inert and the read finds nothing.
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true) use ($submissions, $existingReviews) {
				$this->reads[] = ['config' => $config, 'rbac' => $_rbac];
				$filters = ($config['filters'] ?? []);
				if (($filters['register'] ?? null) !== 'learniq') {
					return [];
				}

				if (($filters['schema'] ?? '') === 'submission') {
					return $submissions;
				}

				if (($filters['schema'] ?? '') === 'peer-review') {
					return $existingReviews;
				}

				return [];
			}
		);

		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $object,
					'rbac' => $_rbac,
				];
				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		return new PeerReviewAllocationService($objectService, $this->createMock(LoggerInterface::class));
	}//end makeService()

	/**
	 * Five solo Submissions, one per learner.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function fiveSoloSubmissions(): array {
		return [
			['id' => 'sub-1', 'learnerIds' => ['learner-a'], 'submittedAt' => '2026-01-01T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-2', 'learnerIds' => ['learner-b'], 'submittedAt' => '2026-01-02T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-3', 'learnerIds' => ['learner-c'], 'submittedAt' => '2026-01-03T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-4', 'learnerIds' => ['learner-d'], 'submittedAt' => '2026-01-04T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-5', 'learnerIds' => ['learner-e'], 'submittedAt' => '2026-01-05T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
		];
	}//end fiveSoloSubmissions()

	/**
	 * Round-robin allocates exactly peerReviewersPerSubmission reviewers per
	 * Submission and never assigns a learner to review their own Submission.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-round-robin-allocates-the-configured-reviewer-count-while-excluding-self
	 */
	public function testRoundRobinAssignsExactCountExcludingSelf(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'round-robin',
			'peerReviewersPerSubmission' => 2,
		];
		$submissions = $this->fiveSoloSubmissions();

		$service = $this->makeService($assignment, $submissions);
		$result = $service->allocate(self::ASSIGNMENT_ID);

		self::assertSame(10, $result['createdCount']);

		$bySubmission = [];
		foreach ($this->savedObjects as $saved) {
			self::assertSame('peer-review', $saved['schema']);
			$bySubmission[$saved['object']['submissionId']][] = $saved['object']['reviewerId'];
		}

		self::assertCount(5, $bySubmission);

		$submissionsById = [];
		foreach ($submissions as $submission) {
			$submissionsById[$submission['id']] = $submission;
		}

		foreach ($bySubmission as $submissionId => $reviewerIds) {
			self::assertCount(2, $reviewerIds, "submission {$submissionId} should have exactly 2 reviewers");
			self::assertCount(2, array_unique($reviewerIds), "submission {$submissionId} should not get duplicate reviewers");

			$ownLearnerIds = $submissionsById[$submissionId]['learnerIds'];
			foreach ($reviewerIds as $reviewerId) {
				self::assertNotContains(
					$reviewerId,
					$ownLearnerIds,
					"reviewer {$reviewerId} must not review their own submission {$submissionId}"
				);
			}
		}
	}//end testRoundRobinAssignsExactCountExcludingSelf()

	/**
	 * Random strategy applies the same self-exclusion rule as round-robin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
	 */
	public function testRandomExcludesSelf(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'random',
			'peerReviewersPerSubmission' => 2,
		];
		$submissions = $this->fiveSoloSubmissions();

		$service = $this->makeService($assignment, $submissions);
		$result = $service->allocate(self::ASSIGNMENT_ID);

		self::assertSame('random', $result['strategy']);
		self::assertGreaterThan(0, $result['createdCount']);

		$submissionsById = [];
		foreach ($submissions as $submission) {
			$submissionsById[$submission['id']] = $submission;
		}

		foreach ($this->savedObjects as $saved) {
			$submissionId = $saved['object']['submissionId'];
			$reviewerId = $saved['object']['reviewerId'];
			$ownLearnerIds = $submissionsById[$submissionId]['learnerIds'];

			self::assertNotContains($reviewerId, $ownLearnerIds);
		}
	}//end testRandomExcludesSelf()

	/**
	 * Manual strategy is a no-op: no PeerReview rows are created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-manual-strategy-performs-no-automatic-allocation
	 */
	public function testManualStrategyCreatesNothing(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'manual',
			'peerReviewersPerSubmission' => 2,
		];

		$service = $this->makeService($assignment, $this->fiveSoloSubmissions());
		$result = $service->allocate(self::ASSIGNMENT_ID);

		self::assertSame('manual', $result['strategy']);
		self::assertSame(0, $result['createdCount']);
		self::assertEmpty($this->savedObjects);
	}//end testManualStrategyCreatesNothing()

	/**
	 * Re-running allocate() when every Submission already has its full complement
	 * of PeerReviews is a no-op — no new rows, no duplicate pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-re-running-allocation-is-idempotent
	 */
	public function testReRunningAllocationIsIdempotentOnceFull(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'round-robin',
			'peerReviewersPerSubmission' => 2,
		];
		$submissions = $this->fiveSoloSubmissions();

		// Every submission already has 2 existing PeerReviews (any lifecycle state
		// counts toward the quota — there is no `cancelled` state).
		$existingReviews = [];
		foreach ($submissions as $index => $submission) {
			$existingReviews[] = ['submissionId' => $submission['id'], 'reviewerId' => "existing-reviewer-{$index}-1"];
			$existingReviews[] = ['submissionId' => $submission['id'], 'reviewerId' => "existing-reviewer-{$index}-2"];
		}

		$service = $this->makeService($assignment, $submissions, $existingReviews);
		$result = $service->allocate(self::ASSIGNMENT_ID);

		self::assertSame(0, $result['createdCount']);
		self::assertEmpty($this->savedObjects);
	}//end testReRunningAllocationIsIdempotentOnceFull()

	/**
	 * A group Submission excludes every group member from reviewing it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
	 */
	public function testGroupSubmissionExcludesEveryGroupMember(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'round-robin',
			'peerReviewersPerSubmission' => 2,
		];
		$submissions = [
			['id' => 'sub-group', 'learnerIds' => ['learner-a', 'learner-b'], 'submittedAt' => '2026-01-01T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-c', 'learnerIds' => ['learner-c'], 'submittedAt' => '2026-01-02T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-d', 'learnerIds' => ['learner-d'], 'submittedAt' => '2026-01-03T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
		];

		$service = $this->makeService($assignment, $submissions);
		$service->allocate(self::ASSIGNMENT_ID);

		$groupReviewers = [];
		foreach ($this->savedObjects as $saved) {
			if ($saved['object']['submissionId'] === 'sub-group') {
				$groupReviewers[] = $saved['object']['reviewerId'];
			}
		}

		self::assertCount(2, $groupReviewers);
		self::assertNotContains('learner-a', $groupReviewers);
		self::assertNotContains('learner-b', $groupReviewers);
	}//end testGroupSubmissionExcludesEveryGroupMember()

	/**
	 * Every read names its schema under `filters`, and reads and writes run as
	 * the system: the controller has already authorized the teacher, and
	 * `instructors` may neither read nor create PeerReview rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-allocation-reads-and-writes-as-the-system-after-the-controllers-check
	 */
	public function testReadsNestTheSchemaAndRunAsTheSystem(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'round-robin',
			'peerReviewersPerSubmission' => 2,
		];

		$result = $this->makeService($assignment, $this->fiveSoloSubmissions())->allocate(self::ASSIGNMENT_ID);

		self::assertSame(10, $result['createdCount']);
		self::assertCount(2, $this->reads);
		foreach ($this->reads as $read) {
			self::assertArrayNotHasKey('register', $read['config']);
			self::assertArrayNotHasKey('schema', $read['config']);
			self::assertSame('learniq', $read['config']['filters']['register']);
			self::assertSame(self::ASSIGNMENT_ID, $read['config']['filters']['assignmentId']);
			self::assertGreaterThan(0, $read['config']['limit']);
			self::assertFalse($read['rbac']);
		}

		foreach ($this->savedObjects as $saved) {
			self::assertFalse($saved['rbac']);
		}
	}//end testReadsNestTheSchemaAndRunAsTheSystem()

	/**
	 * A draft is neither reviewed nor supplies a reviewer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-allocation-reads-and-writes-as-the-system-after-the-controllers-check
	 */
	public function testDraftsAreNeitherReviewedNorReviewers(): void {
		$assignment = [
			'id' => self::ASSIGNMENT_ID,
			'peerReviewAllocationStrategy' => 'round-robin',
			'peerReviewersPerSubmission' => 2,
		];
		$submissions = $this->fiveSoloSubmissions();
		$submissions[4]['lifecycle'] = 'draft';
		$submissions[3]['lifecycle'] = 'late';
		$submissions[2]['lifecycle'] = 'returned';

		$result = $this->makeService($assignment, $submissions)->allocate(self::ASSIGNMENT_ID);

		self::assertSame(4, $result['submissionsProcessed']);
		self::assertSame(8, $result['createdCount']);
		foreach ($this->savedObjects as $saved) {
			self::assertNotSame('sub-5', $saved['object']['submissionId']);
			self::assertNotSame('learner-e', $saved['object']['reviewerId']);
		}
	}//end testDraftsAreNeitherReviewedNorReviewers()

	/**
	 * A missing assignment allocates nothing; any other read failure is not read as missing.
	 *
	 * @return void
	 */
	public function testOnlyAMissingAssignmentReadsAsNothingToAllocate(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willThrowException(new DoesNotExistException('Object not found'));
		$objectService->expects($this->never())->method('saveObject');
		$service = new PeerReviewAllocationService($objectService, $this->createMock(LoggerInterface::class));

		self::assertSame(
			['strategy' => 'round-robin', 'submissionsProcessed' => 0, 'createdCount' => 0],
			$service->allocate(assignmentId: self::ASSIGNMENT_ID)
		);

		$failing = $this->createMock(ObjectService::class);
		$failing->method('find')->willThrowException(new RuntimeException('database gone'));
		$this->expectExceptionMessage('database gone');
		(new PeerReviewAllocationService($failing, $this->createMock(LoggerInterface::class)))->allocate(assignmentId: self::ASSIGNMENT_ID);
	}//end testOnlyAMissingAssignmentReadsAsNothingToAllocate()

	/**
	 * A submission whose learners are not a list has no reviewer in the pool and excludes nobody.
	 *
	 * @return void
	 */
	public function testASubmissionWithoutALearnerListAddsNoReviewer(): void {
		$assignment  = ['id' => self::ASSIGNMENT_ID, 'peerReviewAllocationStrategy' => 'round-robin', 'peerReviewersPerSubmission' => 1];
		$submissions = [
			['id' => 'sub-1', 'learnerIds' => ['learner-a'], 'submittedAt' => '2026-01-01T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
			['id' => 'sub-odd', 'learnerIds' => 'learner-z', 'submittedAt' => '2026-01-02T00:00:00+00:00', 'tenant_id' => 'tenant-1', 'lifecycle' => 'submitted'],
		];

		$this->makeService($assignment, $submissions)->allocate(self::ASSIGNMENT_ID);

		$pairs = array_map(static fn (array $saved): array => [$saved['object']['submissionId'], $saved['object']['reviewerId']], $this->savedObjects);
		self::assertSame([['sub-odd', 'learner-a']], $pairs);
	}//end testASubmissionWithoutALearnerListAddsNoReviewer()
}//end class
