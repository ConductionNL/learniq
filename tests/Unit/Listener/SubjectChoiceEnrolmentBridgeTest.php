<?php

/**
 * Learniq SubjectChoiceEnrolmentBridge unit tests.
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
 * @spec openspec/specs/school-structure/spec.md#requirement-an-approved-subject-choice-feeds-enrolment
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\SubjectChoiceEnrolmentBridge;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for SubjectChoiceEnrolmentBridge::handle() on SubjectChoice approved -> locked.
 */
class SubjectChoiceEnrolmentBridgeTest extends TestCase {

	/**
	 * The `_rbac` argument of every saveObject() call, per schema.
	 *
	 * @var array<int, array{schema: string, rbac: bool}>
	 */
	private array $rbacWrites = [];

	/**
	 * Recorded saveObject() calls.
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
	 * Build a handler with stubbed collaborators.
	 *
	 * @param array<int, array<string,mixed>> $existingEnrolments Existing Enrolment rows for the learner.
	 *
	 * @return SubjectChoiceEnrolmentBridge
	 */
	private function makeHandler(array $existingEnrolments = []): SubjectChoiceEnrolmentBridge {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($existingEnrolments) {
				if (($config['filters']['schema'] ?? '') === 'enrolment') {
					return $existingEnrolments;
				}

				return [];
			}
		);

		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->rbacWrites[] = ['schema' => (string)$schema, 'rbac' => $_rbac];
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		return new SubjectChoiceEnrolmentBridge($objectService, new NullLogger(), \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for a SubjectChoice approved -> locked transition.
	 *
	 * @param array<string, mixed> $choiceData The SubjectChoice's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $choiceData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($choiceData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('subject-choice');
		$event->method('getFrom')->willReturn('approved');
		$event->method('getTo')->willReturn('locked');

		return $event;
	}//end makeEvent()

	/**
	 * Locking a subject choice enrols the learner in the chosen electives.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-locking-a-subject-choice-enrols-the-learner-in-the-chosen-electives
	 */
	public function testLockCreatesEnrolments(): void {
		$handler = $this->makeHandler(existingEnrolments: []);

		$choice = [
			'id' => 'choice-1',
			'learnerId' => 'learner-1',
			'selectedElectiveCourseIds' => ['course-a', 'course-b'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertCount(2, $this->savedObjects);
		foreach ($this->savedObjects as $save) {
			self::assertSame('enrolment', $save['schema']);
			self::assertSame('subject-choice', $save['object']['source']);
			self::assertSame('learner-1', $save['object']['learnerId']);
		}

		$courseIds = array_column(array_column($this->savedObjects, 'object'), 'courseId');
		sort($courseIds);
		self::assertSame(['course-a', 'course-b'], $courseIds);

	}//end testLockCreatesEnrolments()

	/**
	 * No duplicate Enrolment is created for a course the learner is already enrolled in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-an-approved-subject-choice-feeds-enrolment
	 */
	public function testNoDuplicateEnrolmentForAlreadyEnrolledCourse(): void {
		$handler = $this->makeHandler(existingEnrolments: [['courseId' => 'course-a']]);

		$choice = [
			'id' => 'choice-2',
			'learnerId' => 'learner-1',
			'selectedElectiveCourseIds' => ['course-a', 'course-b'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertCount(1, $this->savedObjects);
		self::assertSame('course-b', $this->savedObjects[0]['object']['courseId']);

	}//end testNoDuplicateEnrolmentForAlreadyEnrolledCourse()

	/**
	 * Empty selectedElectiveCourseIds is a no-op.
	 *
	 * @return void
	 */
	public function testEmptySelectionIsNoop(): void {
		$handler = $this->makeHandler();

		$choice = ['id' => 'choice-3', 'learnerId' => 'learner-1', 'selectedElectiveCourseIds' => [], 'tenant_id' => 'tenant-a'];

		$handler->handle($this->makeEvent($choice));

		self::assertCount(0, $this->savedObjects);

	}//end testEmptySelectionIsNoop()

	/**
	 * A missing learnerId is a no-op.
	 *
	 * @return void
	 */
	public function testMissingLearnerIdIsNoop(): void {
		$handler = $this->makeHandler();

		$choice = ['id' => 'choice-4', 'selectedElectiveCourseIds' => ['course-a'], 'tenant_id' => 'tenant-a'];

		$handler->handle($this->makeEvent($choice));

		self::assertCount(0, $this->savedObjects);

	}//end testMissingLearnerIdIsNoop()

	/**
	 * A transition NOT from `approved` is ignored.
	 *
	 * @return void
	 */
	public function testNotFromApprovedIgnored(): void {
		$handler = $this->makeHandler();

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('subject-choice');
		$event->method('getFrom')->willReturn('validated');
		$event->method('getTo')->willReturn('locked');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);

	}//end testNotFromApprovedIgnored()

	/**
	 * A wrong schema is ignored.
	 *
	 * @return void
	 */
	public function testWrongSchemaIgnored(): void {
		$handler = $this->makeHandler();

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('admission');
		$event->method('getFrom')->willReturn('approved');
		$event->method('getTo')->willReturn('locked');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);

	}//end testWrongSchemaIgnored()

	/**
	 * A non-ObjectTransitionedEvent is ignored.
	 *
	 * @return void
	 */
	public function testNonMatchingEventTypeIgnored(): void {
		$handler = $this->makeHandler();

		$handler->handle($this->createMock(Event::class));

		self::assertCount(0, $this->savedObjects);

	}//end testNonMatchingEventTypeIgnored()

	/**
	 * A coordinator locks the choice and may not create an Enrolment, so the enrolments are
	 * written as the system.
	 *
	 * @return void
	 */
	public function testEnrolmentsAreWrittenAsTheSystem(): void {
		$this->testLockCreatesEnrolments();

		$writes = array_values(array_filter($this->rbacWrites, static fn (array $w): bool => $w['schema'] === 'enrolment'));
		self::assertNotEmpty($writes, 'no enrolment write');
		foreach ($writes as $write) {
			self::assertFalse($write['rbac'], 'enrolment is written with _rbac: false');
		}
	}//end testEnrolmentsAreWrittenAsTheSystem()

	/**
	 * Only an approved -> locked transition of a learniq subject choice
	 * enrols: another target state or another register enrols nobody, while
	 * the same choice under approved -> locked does.
	 *
	 * @return void
	 */
	public function testOnlyLockingAnApprovedChoiceInLearniqEnrols(): void {
		$choice = ['id' => 'sc-9', 'learnerId' => 'ann', 'selectedElectiveCourseIds' => ['course-a'], 'tenant_id' => 't-1'];
		foreach ([['learniq', 'approved', 'rejected'], ['elsewhere', 'approved', 'locked']] as [$register, $from, $to]) {
			$objectEntity = $this->createMock(ObjectEntity::class);
			$objectEntity->method('jsonSerialize')->willReturn($choice);
			$event = $this->createMock(ObjectTransitionedEvent::class);
			$event->method('getObject')->willReturn($objectEntity);
			$event->method('getRegister')->willReturn($register);
			$event->method('getSchema')->willReturn('subject-choice');
			$event->method('getFrom')->willReturn($from);
			$event->method('getTo')->willReturn($to);

			$this->makeHandler(existingEnrolments: [])->handle($event);
			self::assertCount(0, $this->savedObjects, $register . ' ' . $from . ' -> ' . $to);
		}

		$this->makeHandler(existingEnrolments: [])->handle($this->makeEvent(choiceData: $choice));
		self::assertCount(1, $this->savedObjects);
	}//end testOnlyLockingAnApprovedChoiceInLearniqEnrols()

	/**
	 * An existing enrolment the store returns as an entity is read through
	 * its serialised form, so its course is not enrolled again.
	 *
	 * @return void
	 */
	public function testAnExistingEnrolmentEntityIsNotDuplicated(): void {
		$handler = $this->makeHandler(existingEnrolments: [OrEntityFactory::make(['courseId' => 'course-a'], 'enrolment', 'learniq')]);

		$handler->handle($this->makeEvent(['id' => 'choice-9', 'learnerId' => 'learner-1', 'selectedElectiveCourseIds' => ['course-a', 'course-b'], 'tenant_id' => 'tenant-a']));

		self::assertSame(['course-b'], array_column(array_column($this->savedObjects, 'object'), 'courseId'));
	}//end testAnExistingEnrolmentEntityIsNotDuplicated()
}//end class
