<?php

/**
 * Learniq PeerFeedbackAggregator unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/assignments/spec.md#scenario-the-feedback-summary-never-names-a-reviewer-whatever-the-anonymity
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\PeerFeedbackAggregator;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PeerFeedbackAggregator::handle() on PeerReview -> released.
 */
class PeerFeedbackAggregatorTest extends TestCase {

	/**
	 * Recorded saveObject() calls, captured by the ObjectService stub used per test.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * Reset the capture buffer before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
	}//end setUp()

	/**
	 * Build an aggregator wired to the given Assignment + released-PeerReview set.
	 *
	 * @param array<string,mixed> $assignment Assignment fixture (peerReviewAnonymity).
	 * @param array<int,array<string,mixed>> $releasedReviews Released PeerReview fixtures for the submission.
	 * @param array<string,mixed>|null $existingSummary Existing PeerFeedbackSummary, or null.
	 * @param mixed $learnerIds The Submission's learnerIds, or null when the Submission cannot be read.
	 *
	 * @return PeerFeedbackAggregator
	 */
	private function makeAggregator(
		array $assignment,
		array $releasedReviews,
		?array $existingSummary = null,
		mixed $learnerIds = ['learner-1']
	): PeerFeedbackAggregator {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($assignment, $learnerIds): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'assignment') {
					return OrEntityFactory::make($assignment, 'assignment');
				}

				if ($schema === 'submission' && $learnerIds !== null) {
					return OrEntityFactory::make(['id' => (string)$id, 'tenant_id' => 'tenant-1', 'learnerIds' => $learnerIds], 'submission');
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($releasedReviews, $existingSummary) {
				// Only released reviews are read, for the one submission.
				if (($config['filters']['schema'] ?? '') === 'peer-review' && ($config['filters']['lifecycle'] ?? '') === 'released') {
					return $releasedReviews;
				}

				if (($config['filters']['schema'] ?? '') === 'peer-feedback-summary') {
					return $existingSummary === null ? [] : [$existingSummary];
				}

				return [];
			}
		);

		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn(new DateTime('2026-07-14T10:00:00+00:00'));

		return new PeerFeedbackAggregator($objectService, $timeFactory, \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end makeAggregator()

	/**
	 * Build a mocked ObjectTransitionedEvent for a PeerReview -> released transition.
	 *
	 * @param array<string,mixed> $peerReview The PeerReview's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $peerReview): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($peerReview);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('peer-review');
		$event->method('getTo')->willReturn('released');
		$event->method('getFrom')->willReturn('submitted');

		return $event;
	}//end makeEvent()

	/**
	 * Every anonymity mode the Assignment can carry.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function anonymityModes(): array {
		return [
			'blind'        => ['blind'],
			'double-blind' => ['double-blind'],
			'open'         => ['open'],
		];
	}//end anonymityModes()

	/**
	 * The summary the learner reads carries the comments and scores but no
	 * reviewer user id and no PeerReview id, whatever the anonymity mode.
	 *
	 * @param string $anonymity The Assignment's peerReviewAnonymity.
	 *
	 * @return void
	 *
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-the-feedback-summary-never-names-a-reviewer-whatever-the-anonymity
	 * @spec openspec/specs/assignments/spec.md#scenario-a-learner-opens-the-feedback-on-their-work
	 */
	#[DataProvider('anonymityModes')]
	public function testTheSummaryCarriesNoReviewerIdentity(string $anonymity): void {
		$assignment = ['id' => 'assignment-1', 'peerReviewAnonymity' => $anonymity];
		$reviews = [
			[
				'id' => 'pr-1',
				'submissionId' => 'sub-1',
				'reviewerId' => 'reviewer-a',
				'totalScore' => 8,
				'comments' => 'Good',
				'rubricScores' => [['criterionId' => 'c-1', 'points' => 4]]
			],
		];

		$aggregator = $this->makeAggregator($assignment, $reviews);
		$aggregator->handle($this->makeEvent(['id' => 'pr-1', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));

		self::assertCount(1, $this->savedObjects);
		self::assertSame('peer-feedback-summary', $this->savedObjects[0]['schema']);
		$summary = $this->savedObjects[0]['object'];
		self::assertSame(
			expected: [['comments' => 'Good', 'rubricScores' => [['criterionId' => 'c-1', 'points' => 4]]]],
			actual: $summary['feedbackItems']
		);
		$serialised = (string)json_encode($summary);
		self::assertStringNotContainsString(needle: 'reviewer-a', haystack: $serialised);
		self::assertStringNotContainsString(needle: 'pr-1', haystack: $serialised);
		self::assertStringNotContainsString(needle: 'reviewerId', haystack: $serialised);
	}//end testTheSummaryCarriesNoReviewerIdentity()

	/**
	 * The summary names the Submission's own learners, the people its read
	 * rule lets in; empty and non-string entries and repeats are dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-another-learners-summary
	 */
	public function testTheSummaryNamesTheSubmissionsLearners(): void {
		$reviews = [
			['id' => 'pr-1', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-a', 'totalScore' => 8, 'comments' => 'Good', 'rubricScores' => []],
		];

		$aggregator = $this->makeAggregator(
			assignment: ['id' => 'assignment-1'],
			releasedReviews: $reviews,
			existingSummary: null,
			learnerIds: ['fenna', '', 7, 'sem', 'fenna']
		);
		$aggregator->handle($this->makeEvent(['id' => 'pr-1', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));

		$summary = $this->savedObjects[0]['object'];
		self::assertSame(expected: ['fenna', 'sem'], actual: $summary['learnerIds']);
		self::assertSame(expected: 'tenant-1', actual: $summary['tenant_id']);
	}//end testTheSummaryNamesTheSubmissionsLearners()

	/**
	 * A Submission that cannot be read leaves the summary readable by staff
	 * only: no learner is named and no tenant is guessed.
	 *
	 * @return void
	 */
	public function testAnUnreadableSubmissionNamesNoLearner(): void {
		$reviews = [
			['id' => 'pr-1', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-a', 'totalScore' => 8, 'comments' => 'Good', 'rubricScores' => []],
		];

		$aggregator = $this->makeAggregator(assignment: ['id' => 'assignment-1'], releasedReviews: $reviews, existingSummary: null, learnerIds: null);
		$aggregator->handle($this->makeEvent(['id' => 'pr-1', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));

		$summary = $this->savedObjects[0]['object'];
		self::assertSame(expected: [], actual: $summary['learnerIds']);
		self::assertSame(expected: '', actual: $summary['tenant_id']);
	}//end testAnUnreadableSubmissionNamesNoLearner()

	/**
	 * reviewCount and averageScore recompute correctly across multiple released reviews.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-a-teacher-releases-a-submitted-peerreview
	 */
	public function testReviewCountAndAverageScoreRecomputeCorrectly(): void {
		$assignment = ['id' => 'assignment-1', 'peerReviewAnonymity' => 'open'];
		$reviews = [
			['id' => 'pr-1', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-a', 'totalScore' => 6, 'comments' => null, 'rubricScores' => []],
			['id' => 'pr-2', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-b', 'totalScore' => 8, 'comments' => null, 'rubricScores' => []],
		];

		$aggregator = $this->makeAggregator($assignment, $reviews);
		$aggregator->handle($this->makeEvent(['id' => 'pr-2', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));

		$summary = $this->savedObjects[0]['object'];
		self::assertSame(2, $summary['reviewCount']);
		self::assertSame(7.0, $summary['averageScore']);
		self::assertCount(2, $summary['feedbackItems']);
	}//end testReviewCountAndAverageScoreRecomputeCorrectly()

	/**
	 * Reviews without a numeric total score leave the average empty, and a
	 * review with a non-numeric one is left out of the mean.
	 *
	 * @return void
	 */
	public function testAReviewWithoutANumericScoreLeavesTheAverageOut(): void {
		$assignment = ['id' => 'assignment-1', 'peerReviewAnonymity' => 'open'];
		$unscored = [
			['id' => 'pr-1', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-a', 'totalScore' => null, 'comments' => 'Fine', 'rubricScores' => []],
		];

		$aggregator = $this->makeAggregator($assignment, $unscored);
		$aggregator->handle($this->makeEvent(['id' => 'pr-1', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));
		self::assertNull($this->savedObjects[0]['object']['averageScore']);
		self::assertCount(1, $this->savedObjects[0]['object']['feedbackItems']);

		$this->savedObjects = [];
		$mixed = [
			['id' => 'pr-1', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-a', 'totalScore' => 'n/a', 'comments' => null, 'rubricScores' => []],
			['id' => 'pr-2', 'submissionId' => 'sub-1', 'reviewerId' => 'reviewer-b', 'totalScore' => 9, 'comments' => null, 'rubricScores' => []],
		];
		$aggregator = $this->makeAggregator($assignment, $mixed);
		$aggregator->handle($this->makeEvent(['id' => 'pr-2', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));
		self::assertSame(9.0, $this->savedObjects[0]['object']['averageScore']);
	}//end testAReviewWithoutANumericScoreLeavesTheAverageOut()

	/**
	 * A transition to a state other than `released` is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-nothing-released-yet
	 */
	public function testIgnoresNonReleasedTransitions(): void {
		$aggregator = $this->makeAggregator(['id' => 'assignment-1', 'peerReviewAnonymity' => 'open'], []);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('peer-review');
		$event->method('getTo')->willReturn('submitted');

		$aggregator->handle($event);

		self::assertEmpty($this->savedObjects);
	}//end testIgnoresNonReleasedTransitions()

	/**
	 * A non-ObjectTransitionedEvent is ignored.
	 *
	 * @return void
	 */
	public function testIgnoresUnrelatedEvent(): void {
		$aggregator = $this->makeAggregator(['id' => 'assignment-1', 'peerReviewAnonymity' => 'open'], []);
		$aggregator->handle($this->createMock(Event::class));

		self::assertEmpty($this->savedObjects);
	}//end testIgnoresUnrelatedEvent()

	/**
	 * A learnerIds field that is not a list names no learner.
	 *
	 * @return void
	 */
	public function testALearnerIdsFieldThatIsNoListNamesNoLearner(): void {
		$reviews = [['id' => 'pr-1', 'submissionId' => 'sub-1', 'totalScore' => 8, 'comments' => 'Good', 'rubricScores' => []]];

		$aggregator = $this->makeAggregator(assignment: ['id' => 'assignment-1'], releasedReviews: $reviews, existingSummary: null, learnerIds: 'fenna');
		$aggregator->handle($this->makeEvent(['id' => 'pr-1', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));

		self::assertSame(expected: [], actual: $this->savedObjects[0]['object']['learnerIds']);
		self::assertSame(expected: 'tenant-1', actual: $this->savedObjects[0]['object']['tenant_id']);
	}//end testALearnerIdsFieldThatIsNoListNamesNoLearner()

	/**
	 * An existing summary is updated in place: its id and tenant are kept.
	 *
	 * @return void
	 */
	public function testAnExistingSummaryKeepsItsIdAndTenant(): void {
		$reviews = [['id' => 'pr-1', 'submissionId' => 'sub-1', 'totalScore' => 6, 'comments' => null, 'rubricScores' => []]];
		$existing = ['id' => 'summary-1', 'submissionId' => 'sub-1', 'tenant_id' => 'tenant-old', 'reviewCount' => 0];

		$aggregator = $this->makeAggregator(assignment: ['id' => 'assignment-1'], releasedReviews: $reviews, existingSummary: $existing);
		$aggregator->handle($this->makeEvent(['id' => 'pr-1', 'submissionId' => 'sub-1', 'assignmentId' => 'assignment-1']));

		$summary = $this->savedObjects[0]['object'];
		self::assertSame(expected: 'summary-1', actual: $summary['id']);
		self::assertSame(expected: 'tenant-old', actual: $summary['tenant_id']);
		self::assertSame(expected: 1, actual: $summary['reviewCount']);
	}//end testAnExistingSummaryKeepsItsIdAndTenant()
}//end class
