<?php

/**
 * Learniq EvaluationInvitationProvisioningHandler unit tests.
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
 * @spec openspec/specs/course-evaluation/spec.md#requirement-persist-course-evaluation-domain-objects-in-openregister
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\EvaluationInvitationProvisioningHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCP\EventDispatcher\Event;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for EvaluationInvitationProvisioningHandler::handle() on EvaluationCampaign → open.
 */
#[CoversClass(\OCA\Learniq\Listener\EvaluationInvitationProvisioningHandler::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
class EvaluationInvitationProvisioningHandlerTest extends TestCase {

	/**
	 * Recorded saveObject() calls, captured by the ObjectService stub used per test.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * Recorded lookups: "find:<id>" and "findAll:<schema>", in call order.
	 *
	 * @var list<string>
	 */
	private array $lookups = [];

	/**
	 * Reset the capture buffer before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
		$this->lookups = [];

	}//end setUp()

	/**
	 * Build a handler with a stubbed ObjectService.
	 *
	 * @param array<int, array<string, mixed>> $cohorts Cohort rows returned by find()/findAll().
	 * @param array<int, array<string, mixed>> $existingInvitations Existing EvaluationInvitation rows for the campaign.
	 * @param LoggerInterface|null             $logger              The logger (default: a mock that expects nothing).
	 * @param bool                             $asEntities          Whether findAll() returns ObjectEntity rows instead of arrays.
	 *
	 * @return EvaluationInvitationProvisioningHandler
	 */
	private function makeHandler(
		array $cohorts,
		array $existingInvitations = [],
		?LoggerInterface $logger = null,
		bool $asEntities = false
	): EvaluationInvitationProvisioningHandler {
		$objectService = $this->createMock(ObjectService::class);

		$cohortsById = [];
		foreach ($cohorts as $cohort) {
			$cohortsById[$cohort['id']] = $cohort;
		}

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($cohortsById): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$this->lookups[] = 'find:'.$id;
				if ($schema === 'cohort' && isset($cohortsById[$id]) === true) {
					return OrEntityFactory::make($cohortsById[$id], 'cohort');
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($cohorts, $existingInvitations, $asEntities) {
				$this->lookups[] = 'findAll:'.$config['filters']['schema'];
				if ($config['filters']['schema'] === 'cohort') {
					$courseId = $config['filters']['courseId'] ?? null;
					$rows = array_values(array_filter($cohorts, static fn ($c) => ($c['courseId'] ?? null) === $courseId));
					if ($asEntities === true) {
						return OrEntityFactory::makeMany(rows: $rows, schema: 'cohort');
					}

					return $rows;
				}

				if ($config['filters']['schema'] === 'evaluation-invitation') {
					if ($asEntities === true) {
						return OrEntityFactory::makeMany(rows: $existingInvitations, schema: 'evaluation-invitation');
					}

					return $existingInvitations;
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

		return new EvaluationInvitationProvisioningHandler(
			$objectService,
			($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			\OCA\Learniq\Tests\Support\TransitionScope::resolver(),
		);

	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for an EvaluationCampaign → open transition.
	 *
	 * @param array<string, mixed> $campaignData The EvaluationCampaign's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $campaignData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($campaignData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('evaluation-campaign');
		$event->method('getTo')->willReturn('open');
		$event->method('getFrom')->willReturn('draft');

		return $event;
	}//end makeEvent()

	/**
	 * One EvaluationInvitation is provisioned per distinct learner across a
	 * multi-cohort campaign (a learner appearing in two qualifying cohorts
	 * gets exactly one invitation).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-persist-course-evaluation-domain-objects-in-openregister
	 */
	public function testOneInvitationPerLearnerAcrossMultiCohortCampaign(): void {
		$cohorts = [
			[
				'id' => 'cohort-1',
				'courseId' => 'course-1',
				'learnerIds' => ['learner-1', 'learner-2'],
			],
			[
				'id' => 'cohort-2',
				'courseId' => 'course-1',
				'learnerIds' => ['learner-2', 'learner-3'],
			],
		];

		$handler = $this->makeHandler(cohorts: $cohorts);

		$campaign = [
			'id' => 'campaign-1',
			'courseIds' => ['course-1'],
			'cohortIds' => [],
			'academicYear' => '2025-2026',
			'period' => 'Q1',
			'closesAt' => '2026-08-01T00:00:00+02:00',
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($campaign));

		$invitationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'evaluation-invitation'));
		self::assertCount(3, $invitationSaves, 'Exactly one invitation per distinct learner (learner-1, learner-2, learner-3)');

		$learnerIds = array_map(static fn ($s) => $s['object']['learnerId'], $invitationSaves);
		self::assertEqualsCanonicalizing(['learner-1', 'learner-2', 'learner-3'], $learnerIds);

		foreach ($invitationSaves as $save) {
			self::assertSame('campaign-1', $save['object']['campaignId']);
			self::assertSame('course-1', $save['object']['courseId']);
			self::assertFalse($save['object']['hasResponded']);
			self::assertSame('2026-08-01T00:00:00+02:00', $save['object']['campaignClosesAt']);
			self::assertSame('2025-2026', $save['object']['academicYear']);
			self::assertSame('Q1', $save['object']['period']);
		}

	}//end testOneInvitationPerLearnerAcrossMultiCohortCampaign()

	/**
	 * A duplicate/replayed open event does not create duplicate invitations
	 * for a learner who already has one for this campaign.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-persist-course-evaluation-domain-objects-in-openregister
	 */
	public function testNoDuplicateInvitationOnRepeatedOpenEvent(): void {
		$cohorts = [
			[
				'id' => 'cohort-1',
				'courseId' => 'course-1',
				'learnerIds' => ['learner-1', 'learner-2'],
			],
		];

		$existing = [
			['campaignId' => 'campaign-1', 'learnerId' => 'learner-1', 'hasResponded' => false],
		];

		$handler = $this->makeHandler(cohorts: $cohorts, existingInvitations: $existing);

		$campaign = [
			'id' => 'campaign-1',
			'courseIds' => ['course-1'],
			'cohortIds' => [],
			'academicYear' => '2025-2026',
			'period' => 'Q1',
			'closesAt' => '2026-08-01T00:00:00+02:00',
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($campaign));

		$invitationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'evaluation-invitation'));
		self::assertCount(1, $invitationSaves, 'Only the not-yet-invited learner-2 gets a new row');
		self::assertSame('learner-2', $invitationSaves[0]['object']['learnerId']);

	}//end testNoDuplicateInvitationOnRepeatedOpenEvent()

	/**
	 * A transition to a state other than `open` is ignored entirely.
	 *
	 * @return void
	 */
	public function testIgnoresNonOpenTransitions(): void {
		$handler = $this->makeHandler(cohorts: []);

		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn(['id' => 'campaign-1']);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('evaluation-campaign');
		$event->method('getTo')->willReturn('closed');

		$handler->handle($event);

		self::assertEmpty($this->savedObjects);

	}//end testIgnoresNonOpenTransitions()

	/**
	 * A cohort in scope with no courseId is skipped (logged, not fatal) —
	 * its learners receive no invitation.
	 *
	 * @return void
	 */
	public function testCohortWithNoCourseIdIsSkipped(): void {
		$cohorts = [
			[
				'id' => 'cohort-1',
				'courseId' => null,
				'learnerIds' => ['learner-1'],
			],
		];

		$handler = $this->makeHandler(cohorts: $cohorts);

		$campaign = [
			'id' => 'campaign-1',
			'courseIds' => [],
			'cohortIds' => ['cohort-1'],
			'academicYear' => '2025-2026',
			'period' => 'Q1',
			'closesAt' => '2026-08-01T00:00:00+02:00',
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($campaign));

		self::assertEmpty($this->savedObjects, 'No invitation can be provisioned without a courseId');

	}//end testCohortWithNoCourseIdIsSkipped()

	/**
	 * An event that is not a transition is ignored.
	 *
	 * @return void
	 */
	public function testIgnoresAnEventThatIsNotATransition(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->never())->method('info');

		$this->makeHandler(cohorts: [], logger: $logger)->handle(new Event());

		self::assertEmpty(actual: $this->savedObjects);
	}//end testIgnoresAnEventThatIsNotATransition()

	/**
	 * A campaign with neither id nor uuid provisions nothing and warns.
	 *
	 * @return void
	 */
	public function testACampaignWithoutAnIdWarnsAndProvisionsNothing(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains(string: 'has no id'));
		$cohorts = [['id' => 'cohort-1', 'courseId' => 'course-1', 'learnerIds' => ['learner-1']]];

		$this->makeHandler(cohorts: $cohorts, logger: $logger)->handle(
			$this->makeEvent(campaignData: ['courseIds' => ['course-1'], 'cohortIds' => ['cohort-1']])
		);

		self::assertEmpty(actual: $this->savedObjects);
	}//end testACampaignWithoutAnIdWarnsAndProvisionsNothing()

	/**
	 * Blank and unresolvable scope entries leave no cohort in scope: logged, nothing provisioned.
	 *
	 * @return void
	 */
	public function testAnUnresolvableScopeLogsAndProvisionsNothing(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains(string: 'no resolvable Cohort scope'),
			['campaignId' => 'campaign-1']
		);

		$this->makeHandler(cohorts: [], logger: $logger)->handle(
			$this->makeEvent(campaignData: ['id' => 'campaign-1', 'cohortIds' => ['', 'cohort-gone'], 'courseIds' => ['', 'course-without-cohorts']])
		);

		self::assertEmpty(actual: $this->savedObjects);
		self::assertSame(
			expected: ['find:cohort-gone', 'findAll:cohort'],
			actual: $this->lookups,
			message: 'Blank ids are not looked up; existing invitations are not fetched'
		);
	}//end testAnUnresolvableScopeLogsAndProvisionsNothing()

	/**
	 * A campaign identified by uuid, with a cohort named twice and also matched by course,
	 * and existing invitations returned as entities, invites each new learner once.
	 *
	 * @return void
	 */
	public function testOverlappingScopeAndEntityRowsInviteEachNewLearnerOnce(): void {
		$cohorts = [
			['id' => 'cohort-1', 'courseId' => 'course-1', 'learnerIds' => ['learner-1', '', 'learner-2']],
			['id' => 'cohort-2', 'courseId' => 'course-1', 'learnerIds' => ['learner-3']],
		];
		$existing = [
			['campaignId' => 'campaign-uuid', 'learnerId' => 'learner-1'],
			['campaignId' => 'campaign-uuid'],
		];

		$this->makeHandler(cohorts: $cohorts, existingInvitations: $existing, asEntities: true)->handle(
			$this->makeEvent(campaignData: ['uuid' => 'campaign-uuid', 'cohortIds' => ['cohort-1', 'cohort-1'], 'courseIds' => ['course-1']])
		);

		$invited = array_map(static fn ($s) => $s['object']['learnerId'], $this->savedObjects);
		self::assertSame(expected: ['learner-2', 'learner-3'], actual: $invited);
		self::assertSame(
			expected: ['find:cohort-1', 'findAll:cohort', 'findAll:evaluation-invitation'],
			actual: $this->lookups,
			message: 'A cohort named twice is fetched once'
		);
		self::assertSame(expected: 'campaign-uuid', actual: $this->savedObjects[0]['object']['campaignId']);
		self::assertSame(expected: 'cohort-1', actual: $this->savedObjects[0]['object']['cohortId']);
		self::assertSame(expected: 'cohort-2', actual: $this->savedObjects[1]['object']['cohortId']);
		self::assertNull(actual: $this->savedObjects[0]['object']['campaignClosesAt']);
		self::assertSame(expected: '', actual: $this->savedObjects[0]['object']['tenant_id']);
	}//end testOverlappingScopeAndEntityRowsInviteEachNewLearnerOnce()
}//end class
