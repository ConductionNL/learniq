<?php

/**
 * Learniq ApplicationConversionHandler unit tests.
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
 * @spec openspec/specs/enrolment/spec.md#requirement-an-accepted-application-converts-into-a-learnerprofile-and-enrolments
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\ApplicationConversionHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\EventDispatcher\Event;
use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for ApplicationConversionHandler::handle() on Application -> placed.
 */
class ApplicationConversionHandlerTest extends TestCase {
	use RegisterSchemaPayloads;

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
	 * @param array<string, mixed>|null $programme Programme data returned by find(), or null.
	 *
	 * @return ApplicationConversionHandler
	 */
	private function makeHandler(?array $programme): ApplicationConversionHandler {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($programme) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'programme' && $programme !== null) {
					return OrEntityFactory::make($programme, 'programme');
				}

				return null;
			}
		);

		$counter = ['learner-profile' => 0, 'enrolment' => 0];
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true) use (&$counter): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->rbacWrites[] = ['schema' => (string)$schema, 'rbac' => $_rbac];
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $object,
				];

				if ($schema === 'learner-profile') {
					$counter['learner-profile']++;
					return OrEntityFactory::make(
						array_merge($object, ['id' => 'profile-' . $counter['learner-profile']]),
						(string)$schema,
						(string)$register
					);
				}

				if ($schema === 'enrolment') {
					$counter['enrolment']++;
					return OrEntityFactory::make(
						array_merge($object, ['id' => 'enrolment-' . $counter['enrolment']]),
						(string)$schema,
						(string)$register
					);
				}

				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$transitionEngine = $this->createMock(TransitionEngine::class);
		$transitionEngine->method('transition')->willReturnCallback(
			function (string $objectId, string $action): ObjectEntity {
				$this->transitions[] = ['objectId' => $objectId, 'action' => $action];
				return OrEntityFactory::make(['id' => $objectId], 'admission');
			}
		);

		return new ApplicationConversionHandler($objectService, $transitionEngine, new NullLogger(), \OCA\Learniq\Tests\Support\TransitionScope::resolver(), new \OCA\Learniq\Service\Programme\ProgrammeRequirements());
	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for an Application -> placed transition.
	 *
	 * @param array<string, mixed> $applicationData The Application's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $applicationData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($applicationData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('admission');
		$event->method('getTo')->willReturn('placed');
		$event->method('getFrom')->willReturn('intake-completed');

		return $event;
	}//end makeEvent()

	/**
	 * Placement creates a LearnerProfile (guardianRefs stamped) and one Enrolment per
	 * Programme course, stamps both reference fields, and drives the Application to converted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-placement-creates-a-learnerprofile-and-enrolments
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-an-admission-created-enrolment-carries-the-admission-source
	 */
	public function testPlacementCreatesLearnerProfileAndEnrolments(): void {
		$programme = ['id' => 'programme-1', 'courseIds' => ['course-a', 'course-b', 'course-c']];
		$handler = $this->makeHandler(programme: $programme);

		$application = [
			'id' => 'app-1',
			'programmeId' => 'programme-1',
			'guardianRef' => 'guardian-ref-1',
			'applicantGivenName' => 'Kim',
			'applicantFamilyName' => 'Jansen',
			'tenant_id' => 'tenant-a',
			'lifecycle' => 'placed',
		];

		$handler->handle($this->makeEvent($application));

		$profileSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'learner-profile'));
		self::assertCount(1, $profileSaves);
		self::assertSame(['guardian-ref-1'], $profileSaves[0]['object']['guardianRefs']);
		self::assertSame(['learner'], $profileSaves[0]['object']['roles']);
		self::assertSame('Kim', $profileSaves[0]['object']['givenName']);

		$enrolmentSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'enrolment'));
		self::assertCount(3, $enrolmentSaves);
		foreach ($enrolmentSaves as $save) {
			self::assertSame('admission', $save['object']['source']);
		}

		$applicationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'admission'));
		self::assertCount(1, $applicationSaves);
		self::assertSame('profile-1', $applicationSaves[0]['object']['convertedLearnerProfileId']);
		self::assertCount(3, $applicationSaves[0]['object']['convertedEnrolmentIds']);

		self::assertCount(1, $this->transitions);
		self::assertSame('app-1', $this->transitions[0]['objectId']);
		self::assertSame('convert', $this->transitions[0]['action']);

	}//end testPlacementCreatesLearnerProfileAndEnrolments()

	/**
	 * Placement enrols each part with the programme's default and names the
	 * programme, so the learner's programme progress can find the parts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/enrolment-programme-mandatory-per-person/specs/programme-mandatory-parts/spec.md#scenario-an-author-marks-a-part-optional
	 * @spec   openspec/specs/programme-mandatory-parts/spec.md#scenario-an-author-marks-a-part-optional
	 */
	public function testPlacementEnrolsEachPartWithTheProgrammeDefault(): void {
		$programme = ['id' => 'programme-1', 'courseIds' => ['course-a', 'course-b', 'course-c'], 'mandatoryCourseIds' => ['course-a', 'course-b']];
		$handler = $this->makeHandler(programme: $programme);

		$handler->handle($this->makeEvent(['id' => 'app-1', 'programmeId' => 'programme-1', 'applicantGivenName' => 'Kim', 'tenant_id' => 'tenant-a', 'lifecycle' => 'placed']));

		$enrolments = array_column(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'enrolment'), 'object');
		self::assertSame(['course-a' => true, 'course-b' => true, 'course-c' => false], array_column($enrolments, 'mandatory', 'courseId'));
		self::assertSame(['programme-1'], array_values(array_unique(array_column($enrolments, 'programmeId'))));
		foreach ($enrolments as $enrolment) {
			self::assertNull(self::schemaError(slug: 'enrolment', payload: array_merge($enrolment, ['programmeId' => '00000000-0000-4000-8000-00000000000a', 'courseId' => '00000000-0000-4000-8000-00000000000b', 'tenant_id' => '00000000-0000-4000-8000-00000000000c'])), 'the written enrolment fits the Enrolment schema');
		}
	}//end testPlacementEnrolsEachPartWithTheProgrammeDefault()

	/**
	 * No NC user account or LMS provisioning side effect — only OpenRegister writes happen
	 * (no unexpected schema is saved).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-an-accepted-application-converts-into-a-learnerprofile-and-enrolments
	 */
	public function testNoUnexpectedSideEffectSchemasWritten(): void {
		$programme = ['id' => 'programme-1', 'courseIds' => ['course-a']];
		$handler = $this->makeHandler(programme: $programme);

		$application = ['id' => 'app-2', 'programmeId' => 'programme-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'placed'];

		$handler->handle($this->makeEvent($application));

		$writtenSchemas = array_unique(array_column($this->savedObjects, 'schema'));
		sort($writtenSchemas);
		self::assertSame(['admission', 'enrolment', 'learner-profile'], $writtenSchemas);

	}//end testNoUnexpectedSideEffectSchemasWritten()

	/**
	 * A missing guardianRef leaves guardianRefs empty rather than containing a null entry.
	 *
	 * @return void
	 */
	public function testMissingGuardianRefLeavesGuardianRefsEmpty(): void {
		$programme = ['id' => 'programme-1', 'courseIds' => []];
		$handler = $this->makeHandler(programme: $programme);

		$application = ['id' => 'app-3', 'programmeId' => 'programme-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'placed'];

		$handler->handle($this->makeEvent($application));

		$profileSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'learner-profile'));
		self::assertSame([], $profileSaves[0]['object']['guardianRefs']);

	}//end testMissingGuardianRefLeavesGuardianRefsEmpty()

	/**
	 * A missing Application id aborts conversion — nothing is saved or transitioned.
	 *
	 * @return void
	 */
	public function testMissingApplicationIdAborts(): void {
		$handler = $this->makeHandler(programme: ['id' => 'programme-1', 'courseIds' => ['course-a']]);

		$handler->handle($this->makeEvent(['programmeId' => 'programme-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'placed']));

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testMissingApplicationIdAborts()

	/**
	 * A wrong schema is ignored.
	 *
	 * @return void
	 */
	public function testWrongSchemaIgnored(): void {
		$handler = $this->makeHandler(programme: null);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('subject-choice');
		$event->method('getTo')->willReturn('placed');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testWrongSchemaIgnored()

	/**
	 * A target state other than `placed` is ignored.
	 *
	 * @return void
	 */
	public function testWrongTargetStateIgnored(): void {
		$handler = $this->makeHandler(programme: null);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('admission');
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
		$handler = $this->makeHandler(programme: null);

		$handler->handle($this->createMock(Event::class));

		self::assertCount(0, $this->savedObjects);
		self::assertCount(0, $this->transitions);

	}//end testNonMatchingEventTypeIgnored()

	/**
	 * Admissions staff place the applicant; they may not create a LearnerProfile or an
	 * Enrolment, so those are written as the system. The Admission itself stays under the
	 * caller's rights.
	 *
	 * @return void
	 */
	public function testLearnerProfileAndEnrolmentsAreWrittenAsTheSystem(): void {
		$this->testPlacementCreatesLearnerProfileAndEnrolments();

		$writes = array_values(array_filter($this->rbacWrites, static fn (array $w): bool => $w['schema'] === 'learner-profile'));
		self::assertNotEmpty($writes, 'no learner-profile write');
		foreach ($writes as $write) {
			self::assertFalse($write['rbac'], 'learner-profile is written with _rbac: false');
		}

		$writes = array_values(array_filter($this->rbacWrites, static fn (array $w): bool => $w['schema'] === 'enrolment'));
		self::assertNotEmpty($writes, 'no enrolment write');
		foreach ($writes as $write) {
			self::assertFalse($write['rbac'], 'enrolment is written with _rbac: false');
		}

		$writes = array_values(array_filter($this->rbacWrites, static fn (array $w): bool => $w['schema'] === 'admission'));
		self::assertNotEmpty($writes, 'no admission write');
		foreach ($writes as $write) {
			self::assertTrue($write['rbac'], 'admission is written with _rbac: true');
		}
	}//end testLearnerProfileAndEnrolmentsAreWrittenAsTheSystem()

	/**
	 * Placement into a programme that is gone, or whose course list is not a
	 * list, still creates the learner profile but no enrolment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-placement-creates-a-learnerprofile-and-enrolments
	 */
	public function testAMissingOrMalformedProgrammeCreatesNoEnrolments(): void {
		foreach ([null, ['id' => 'programme-1', 'courseIds' => 'course-a']] as $programme) {
			$this->savedObjects = [];
			$handler = $this->makeHandler(programme: $programme);

			$handler->handle($this->makeEvent(['id' => 'app-9', 'programmeId' => 'programme-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'placed']));

			$schemas = array_column($this->savedObjects, 'schema');
			self::assertContains('learner-profile', $schemas);
			self::assertNotContains('enrolment', $schemas);
		}
	}//end testAMissingOrMalformedProgrammeCreatesNoEnrolments()
}//end class
