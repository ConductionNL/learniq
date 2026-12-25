<?php

/**
 * Learniq ExemptionGrantHandler unit tests.
 *
 * Covers: ExemptionCase → granted creates a GradeEntry (sourceKind: exemption,
 * value: null, exemptionCaseId set), drives it through the *existing* publish
 * transition (via TransitionEngine, not a raw field write), back-links
 * resultingGradeEntryId, and ignores unrelated events/transitions.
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
 * @spec openspec/specs/exam-board/spec.md#requirement-a-granted-exemption-feeds-grading-through-the-existing-publish-path
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\ExemptionGrantHandler;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for ExemptionGrantHandler::handle() on ExemptionCase → granted.
 */
class ExemptionGrantHandlerTest extends TestCase {

	private const PROFILE_1 = '7c7c7c7c-0000-4000-8000-000000000001';
	private const PROFILE_2 = '7c7c7c7c-0000-4000-8000-000000000002';

	/**
	 * Recorded saveObject() calls.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * Recorded transition() calls.
	 *
	 * @var array<int, array{objectId: string, action: string}>
	 */
	private array $transitions = [];

	/**
	 * Reset capture buffers before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
		$this->transitions = [];

	}//end setUp()

	/**
	 * Build a handler with stubbed collaborators.
	 *
	 * @param array<string,mixed>|ObjectEntity $savedGradeEntry What ObjectService::saveObject() returns for
	 *                                                          the grade-entry save. An array is wrapped in a
	 *                                                          real ObjectEntity, matching OpenRegister's
	 *                                                          non-nullable `saveObject(): ObjectEntity`.
	 *
	 * @return ExemptionGrantHandler
	 */
	private function makeHandler(array|ObjectEntity $savedGradeEntry, ?string $planScaleId = null): ExemptionGrantHandler {
		$objectService = $this->createMock(ObjectService::class);
		if ($planScaleId !== null) {
			$objectService->method('find')->willReturn(OrEntityFactory::make(['gradeScaleId' => $planScaleId], 'curriculum-plan'));
		}

		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use ($savedGradeEntry): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				if ((string)$schema === 'grade-entry') {
					if ($savedGradeEntry instanceof ObjectEntity) {
						return $savedGradeEntry;
					}

					return OrEntityFactory::make($savedGradeEntry, 'grade-entry');
				}

				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		$transitionEngine = $this->createMock(TransitionEngine::class);
		$transitionEngine->method('transition')->willReturnCallback(
			function (string $objectId, string $action): ObjectEntity {
				$this->transitions[] = ['objectId' => $objectId, 'action' => $action];
				return OrEntityFactory::make(['id' => $objectId], 'grade-entry');
			}
		);

		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->method('userIdOf')->willReturnCallback(
			static fn (string $learnerRef): ?string => $learnerRef === self::PROFILE_2 ? 'learner-2' : null
		);

		return new ExemptionGrantHandler($objectService, $transitionEngine, new NullLogger(), $profiles, \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for an ExemptionCase → granted transition.
	 *
	 * @param array<string, mixed> $caseData The ExemptionCase's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $caseData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($caseData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('exemption-case');
		$event->method('getTo')->willReturn('granted');
		$event->method('getFrom')->willReturn('in-assessment');

		return $event;
	}//end makeEvent()

	/**
	 * A granted ExemptionCase creates a GradeEntry (sourceKind: exemption, value: null,
	 * exemptionCaseId set) and drives it through the existing publish transition, then
	 * back-links resultingGradeEntryId onto the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#scenario-granting-an-exemption-creates-and-publishes-a-gradeentry
	 */
	public function testGrantedCaseCreatesAndPublishesGradeEntry(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-1', 'sourceKind' => 'exemption']);

		$case = [
			'id' => 'case-1',
			'learnerId' => self::PROFILE_1,
			'learnerUserId' => 'learner-1',
			'curriculumPlanId' => 'plan-1',
			'componentId' => 'comp-a',
			'tenant_id' => 'tenant-a',
			'decidedBy' => 'board-member-1',
			'lifecycle' => 'granted',
		];

		$handler->handle($this->makeEvent($case));

		$gradeEntrySaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'grade-entry'));
		self::assertCount(1, $gradeEntrySaves);
		self::assertSame('exemption', $gradeEntrySaves[0]['object']['sourceKind']);
		self::assertNull($gradeEntrySaves[0]['object']['value']);
		self::assertSame('case-1', $gradeEntrySaves[0]['object']['exemptionCaseId']);
		self::assertSame('learner-1', $gradeEntrySaves[0]['object']['learnerId'], 'GradeEntry.learnerId is the user id, not the profile uuid.');
		self::assertSame('plan-1', $gradeEntrySaves[0]['object']['curriculumPlanId']);
		self::assertSame('comp-a', $gradeEntrySaves[0]['object']['componentId']);
		// Newly-created concept entry — the *existing* publish transition drives it forward.
		self::assertSame('concept', $gradeEntrySaves[0]['object']['lifecycle']);

		self::assertCount(1, $this->transitions);
		self::assertSame('entry-1', $this->transitions[0]['objectId']);
		self::assertSame('publish', $this->transitions[0]['action']);

		$caseSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'exemption-case'));
		self::assertCount(1, $caseSaves);
		self::assertSame('entry-1', $caseSaves[0]['object']['resultingGradeEntryId']);

	}//end testGrantedCaseCreatesAndPublishesGradeEntry()

	/**
	 * An ExemptionCase carries no grade scale, so the exemption GradeEntry takes the one of the plan
	 * the case is about; without it the GradeEntry fails validation and a granted exemption never grades.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#scenario-granting-an-exemption-creates-and-publishes-a-gradeentry
	 */
	public function testTheGradeEntryTakesTheGradeScaleOfThePlan(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-9', 'sourceKind' => 'exemption'], planScaleId: 'scale-from-plan');

		$handler->handle(
			$this->makeEvent(
				[
					'id' => 'case-9',
					'learnerId' => self::PROFILE_2,
					'curriculumPlanId' => 'plan-1',
					'componentId' => 'comp-a',
					'tenant_id' => 'tenant-a',
				]
			)
		);

		self::assertSame('scale-from-plan', $this->savedObjects[0]['object']['gradeScaleId']);

	}//end testTheGradeEntryTakesTheGradeScaleOfThePlan()

	/**
	 * A GradeEntry that comes back without an id is neither published nor linked onto the case.
	 *
	 * @return void
	 */
	public function testAGradeEntryWithoutAnIdIsNotPublished(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['sourceKind' => 'exemption']);
		$handler = $this->makeHandler(savedGradeEntry: $entity);

		$handler->handle(
			$this->makeEvent(
				[
					'id' => 'case-3',
					'learnerId' => self::PROFILE_2,
					'curriculumPlanId' => 'plan-1',
					'componentId' => 'comp-a',
					'gradeScaleId' => 'scale-1',
					'tenant_id' => 'tenant-a',
				]
			)
		);

		self::assertCount(1, $this->savedObjects);
		self::assertSame('grade-entry', $this->savedObjects[0]['schema']);
		self::assertSame('learner-2', $this->savedObjects[0]['object']['learnerId']);
		self::assertSame('scale-1', $this->savedObjects[0]['object']['gradeScaleId']);
		self::assertSame('examboard', $this->savedObjects[0]['object']['grader']);
		self::assertSame([], $this->transitions);

	}//end testAGradeEntryWithoutAnIdIsNotPublished()

	/**
	 * A GradeEntry save that returns an ObjectEntity (not a plain array) is handled identically.
	 *
	 * @return void
	 */
	public function testHandlesObjectEntityReturnFromSaveObject(): void {
		$entity = OrEntityFactory::make(['id' => 'entry-2'], 'grade-entry');

		$handler = $this->makeHandler(savedGradeEntry: $entity);

		$case = [
			'id' => 'case-2',
			'learnerId' => self::PROFILE_2,
			'curriculumPlanId' => 'plan-2',
			'componentId' => 'comp-b',
			'tenant_id' => 'tenant-a',
			'lifecycle' => 'granted',
		];

		$handler->handle($this->makeEvent($case));

		$gradeEntrySaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'grade-entry'));
		self::assertSame('learner-2', $gradeEntrySaves[0]['object']['learnerId'], 'Without learnerUserId the profile names the user.');
		self::assertCount(1, $this->transitions);
		self::assertSame('entry-2', $this->transitions[0]['objectId']);
		self::assertSame('publish', $this->transitions[0]['action']);

	}//end testHandlesObjectEntityReturnFromSaveObject()

	/**
	 * A case without a user id for its learner's profile creates no GradeEntry.
	 *
	 * @return void
	 */
	public function testALearnerWithoutAUserGetsNoGradeEntry(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-9']);

		$handler->handle($this->makeEvent(['id' => 'case-9', 'learnerId' => '7c7c7c7c-0000-4000-8000-000000000099', 'curriculumPlanId' => 'plan-1', 'componentId' => 'comp-a', 'tenant_id' => 'tenant-a']));

		self::assertSame([], $this->savedObjects);
		self::assertSame([], $this->transitions);
	}//end testALearnerWithoutAUserGetsNoGradeEntry()

	/**
	 * Missing learnerId/curriculumPlanId/componentId is skipped — no GradeEntry created.
	 *
	 * @return void
	 */
	public function testMissingRequiredFieldsSkips(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-3']);

		$case = ['id' => 'case-3', 'lifecycle' => 'granted'];

		$handler->handle($this->makeEvent($case));

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testMissingRequiredFieldsSkips()

	/**
	 * A non-ExemptionCase event (wrong schema) is ignored.
	 *
	 * @return void
	 */
	public function testWrongSchemaIgnored(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-4']);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('fraud-case');
		$event->method('getTo')->willReturn('granted');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testWrongSchemaIgnored()

	/**
	 * A transition to a state other than `granted` is ignored.
	 *
	 * @return void
	 */
	public function testWrongTargetStateIgnored(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-5']);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('exemption-case');
		$event->method('getTo')->willReturn('rejected');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testWrongTargetStateIgnored()

	/**
	 * A non-ObjectTransitionedEvent is ignored.
	 *
	 * @return void
	 */
	public function testNonMatchingEventTypeIgnored(): void {
		$handler = $this->makeHandler(savedGradeEntry: ['id' => 'entry-6']);

		$handler->handle($this->createMock(Event::class));

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testNonMatchingEventTypeIgnored()
}//end class
