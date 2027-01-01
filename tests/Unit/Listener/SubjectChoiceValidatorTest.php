<?php

/**
 * Learniq SubjectChoiceValidator unit tests.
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
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\SubjectChoiceValidator;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for SubjectChoiceValidator::handle() on SubjectChoice -> submitted.
 */
class SubjectChoiceValidatorTest extends TestCase {

	/**
	 * Recorded saveObject() calls.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * Every findAll config sent.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $queries = [];

	/**
	 * Recorded capacity outcomes.
	 *
	 * @var string
	 */
	private const GOLDEN = __DIR__ . '/golden/SubjectChoiceCapacity.json';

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
	 * @param array<string, mixed>|null $plan CurriculumPlan data returned by find().
	 * @param array<int, array<string,mixed>> $siblings Sibling SubjectChoice rows in an occupying state.
	 *
	 * @return SubjectChoiceValidator
	 */
	private function makeHandler(?array $plan, array $siblings = []): SubjectChoiceValidator {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($plan): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'curriculum-plan' && $plan !== null) {
					return OrEntityFactory::make($plan, 'curriculum-plan');
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($siblings) {
				$this->queries[] = $config;
				if (($config['filters']['schema'] ?? '') === 'subject-choice') {
					return $siblings;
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

		return new SubjectChoiceValidator($objectService, new NullLogger(), \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for a SubjectChoice -> submitted transition.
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
		$event->method('getTo')->willReturn('submitted');
		$event->method('getFrom')->willReturn('draft');

		return $event;
	}//end makeEvent()

	/**
	 * A choice satisfying every rule validates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-satisfying-every-rule-validates
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-learner-submits-a-valid-choice
	 */
	public function testValidChoiceMovesToValidated(): void {
		$plan = [
			'id' => 'plan-1',
			'electiveRules' => [
				'minElectives' => 2,
				'maxElectives' => 2,
			],
		];
		$handler = $this->makeHandler(plan: $plan);

		$choice = [
			'id' => 'choice-1',
			'curriculumPlanId' => 'plan-1',
			'selectedElectiveCourseIds' => ['course-a', 'course-b'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertCount(1, $this->savedObjects);
		self::assertSame('validated', $this->savedObjects[0]['object']['lifecycle']);
		self::assertSame([], $this->savedObjects[0]['object']['validationErrors']);

	}//end testValidChoiceMovesToValidated()

	/**
	 * A choice violating a mandatory combination is sent back for revision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-violating-a-mandatory-combination-is-sent-back-for-revision
	 */
	public function testMandatoryCombinationViolationMovesToNeedsRevision(): void {
		$plan = [
			'id' => 'plan-1',
			'electiveRules' => [
				'mandatoryCombinations' => [['course-x', 'course-y']],
			],
		];
		$handler = $this->makeHandler(plan: $plan);

		$choice = [
			'id' => 'choice-2',
			'curriculumPlanId' => 'plan-1',
			'selectedElectiveCourseIds' => ['course-x'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertSame('needs-revision', $this->savedObjects[0]['object']['lifecycle']);
		self::assertNotEmpty($this->savedObjects[0]['object']['validationErrors']);
		self::assertStringContainsString('course-y', $this->savedObjects[0]['object']['validationErrors'][0]);

	}//end testMandatoryCombinationViolationMovesToNeedsRevision()

	/**
	 * A choice exceeding a course's capacity is sent back for revision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-exceeding-a-course-s-capacity-is-sent-back-for-revision
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-choice-exceeding-a-courses-capacity-is-sent-back-for-revision
	 */
	public function testCapacityExceededMovesToNeedsRevision(): void {
		$plan = [
			'id' => 'plan-1',
			'electiveRules' => [
				'capacityByCourseId' => ['course-full' => 1],
			],
		];
		$siblings = [['id' => 'choice-other', 'selectedElectiveCourseIds' => ['course-full']]];
		$handler = $this->makeHandler(plan: $plan, siblings: $siblings);

		$choice = [
			'id' => 'choice-3',
			'curriculumPlanId' => 'plan-1',
			'selectedElectiveCourseIds' => ['course-full'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertSame('needs-revision', $this->savedObjects[0]['object']['lifecycle']);
		self::assertNotEmpty($this->savedObjects[0]['object']['validationErrors']);
		self::assertStringContainsString('course-full', $this->savedObjects[0]['object']['validationErrors'][0]);

	}//end testCapacityExceededMovesToNeedsRevision()

	/**
	 * Selecting more than one course from a mutuallyExclusive set fails validation.
	 *
	 * @return void
	 */
	public function testMutuallyExclusiveViolationMovesToNeedsRevision(): void {
		$plan = [
			'id' => 'plan-1',
			'electiveRules' => [
				'mutuallyExclusive' => [['course-x', 'course-y']],
			],
		];
		$handler = $this->makeHandler(plan: $plan);

		$choice = [
			'id' => 'choice-4',
			'curriculumPlanId' => 'plan-1',
			'selectedElectiveCourseIds' => ['course-x', 'course-y'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertSame('needs-revision', $this->savedObjects[0]['object']['lifecycle']);

	}//end testMutuallyExclusiveViolationMovesToNeedsRevision()

	/**
	 * Selecting fewer than minElectives fails validation.
	 *
	 * @return void
	 */
	public function testBelowMinElectivesMovesToNeedsRevision(): void {
		$plan = [
			'id' => 'plan-1',
			'electiveRules' => ['minElectives' => 2],
		];
		$handler = $this->makeHandler(plan: $plan);

		$choice = [
			'id' => 'choice-5',
			'curriculumPlanId' => 'plan-1',
			'selectedElectiveCourseIds' => ['course-a'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertSame('needs-revision', $this->savedObjects[0]['object']['lifecycle']);

	}//end testBelowMinElectivesMovesToNeedsRevision()

	/**
	 * Against a plan that asks for exactly two electives, a choice with one
	 * moves to needs-revision with an error naming the minimum.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-learner-picks-and-submits-their-electives-from-the-picker
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-learner-submits-too-few-electives
	 */
	public function testTooFewElectivesNameTheMinimum(): void {
		$plan    = ['id' => 'plan-1', 'electiveRules' => ['minElectives' => 2, 'maxElectives' => 2]];
		$choice  = ['id' => 'choice-sem', 'curriculumPlanId' => 'plan-1', 'selectedElectiveCourseIds' => ['course-a'], 'tenant_id' => 'tenant-a'];
		$handler = $this->makeHandler(plan: $plan);

		$handler->handle(event: $this->makeEvent(choiceData: $choice));

		$saved = $this->savedObjects[0]['object'];
		self::assertSame(expected: 'needs-revision', actual: $saved['lifecycle']);
		self::assertContains(needle: 'At least 2 elective(s) required (selected 1).', haystack: $saved['validationErrors']);
	}//end testTooFewElectivesNameTheMinimum()

	/**
	 * A plan with no electiveRules set validates unconditionally.
	 *
	 * @return void
	 */
	public function testNoElectiveRulesAlwaysValidates(): void {
		$plan = ['id' => 'plan-1'];
		$handler = $this->makeHandler(plan: $plan);

		$choice = [
			'id' => 'choice-6',
			'curriculumPlanId' => 'plan-1',
			'selectedElectiveCourseIds' => ['course-a', 'course-b', 'course-c'],
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($choice));

		self::assertSame('validated', $this->savedObjects[0]['object']['lifecycle']);

	}//end testNoElectiveRulesAlwaysValidates()

	/**
	 * A missing curriculumPlanId is skipped — no save.
	 *
	 * @return void
	 */
	public function testMissingCurriculumPlanIdSkips(): void {
		$handler = $this->makeHandler(plan: null);

		$choice = ['id' => 'choice-7', 'selectedElectiveCourseIds' => [], 'tenant_id' => 'tenant-a'];

		$handler->handle($this->makeEvent($choice));

		self::assertCount(0, $this->savedObjects);

	}//end testMissingCurriculumPlanIdSkips()

	/**
	 * A wrong schema is ignored.
	 *
	 * @return void
	 */
	public function testWrongSchemaIgnored(): void {
		$handler = $this->makeHandler(plan: null);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('admission');
		$event->method('getTo')->willReturn('submitted');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);

	}//end testWrongSchemaIgnored()

	/**
	 * A target state other than submitted is ignored.
	 *
	 * @return void
	 */
	public function testWrongTargetStateIgnored(): void {
		$handler = $this->makeHandler(plan: null);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('subject-choice');
		$event->method('getTo')->willReturn('locked');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);

	}//end testWrongTargetStateIgnored()

	/**
	 * A non-ObjectTransitionedEvent is ignored.
	 *
	 * @return void
	 */
	public function testNonMatchingEventTypeIgnored(): void {
		$handler = $this->makeHandler(plan: null);

		$handler->handle($this->createMock(Event::class));

		self::assertCount(0, $this->savedObjects);

	}//end testNonMatchingEventTypeIgnored()

	/**
	 * Capacity outcomes and sibling queries over tenants, limits and sibling shapes match the recorded set.
	 *
	 * @return void
	 */
	public function testCapacityMatchesGolden(): void {
		$siblings = [
			['id' => 'choice-9', 'selectedElectiveCourseIds' => ['course-a', 'course-b']],
			['uuid' => 'choice-8', 'selectedElectiveCourseIds' => ['course-a']],
			['id' => 'self', 'selectedElectiveCourseIds' => ['course-a', 'course-b', 'course-c']],
			['uuid' => 'self', 'selectedElectiveCourseIds' => ['course-c']],
			['id' => '', 'selectedElectiveCourseIds' => ['course-c']],
			['id' => 'choice-7', 'selectedElectiveCourseIds' => 'course-a'],
			OrEntityFactory::make(['id' => 'choice-6', 'selectedElectiveCourseIds' => ['course-b']], 'subject-choice'),
		];
		$limits = [
			'none' => null,
			'empty' => [],
			'not-array' => 'x',
			'mixed' => ['course-a' => 2, 'course-b' => 3, 'course-c' => '1', 'course-d' => 1],
			'roomy' => ['course-a' => 9, 'course-b' => 9, 'course-c' => 9],
			'tight' => ['course-a' => 1, 'course-b' => 1, 'course-c' => 1],
			'edge' => ['course-a' => 5, 'course-c' => 3],
		];
		$cases = [];
		foreach ($limits as $limitName => $capacity) {
			foreach (['tenant-a', ''] as $tenant) {
				$this->savedObjects = [];
				$this->queries = [];
				$plan = ['id' => 'plan-1', 'electiveRules' => ['capacityByCourseId' => $capacity]];
				$choice = ['id' => 'self', 'curriculumPlanId' => 'plan-1', 'selectedElectiveCourseIds' => ['course-a', 'course-c', 'course-d'], 'tenant_id' => $tenant];
				$this->makeHandler(plan: $plan, siblings: $siblings)->handle($this->makeEvent($choice));
				$cases[$limitName . ' tenant=' . $tenant] = ['saved' => $this->savedObjects, 'queries' => $this->queries];
			}
		}

		$actual = json_decode((string)json_encode($cases), true);
		if (getenv('RECORD_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, json_encode($actual, JSON_PRETTY_PRINT) . "\n");
		}

		foreach (json_decode((string)file_get_contents(self::GOLDEN), true) as $name => $expected) {
			self::assertSame($expected, $actual[$name], $name);
		}
	}//end testCapacityMatchesGolden()
	/**
	 * Each mandatory combination not fully selected names what it misses, in
	 * the combination's order; empty or malformed combinations are skipped.
	 *
	 * @return void
	 */
	public function testEveryMandatoryCombinationNamesWhatItMisses(): void {
		$cases = [
			'two missing, one complete, malformed skipped' => [
				[['course-x', 'course-y', 'course-z'], 'not-a-list', [], ['course-a'], ['course-q', 'course-a']],
				[
					'Mandatory combination not fully selected: missing course-y, course-z.',
					'Mandatory combination not fully selected: missing course-q.',
				],
			],
			'combinations not a list' => ['course-x', null],
		];

		foreach ($cases as $label => [$combinations, $errors]) {
			$this->savedObjects = [];
			$plan = ['id' => 'plan-1', 'electiveRules' => ['mandatoryCombinations' => $combinations]];
			$choice = ['id' => 'choice-2', 'curriculumPlanId' => 'plan-1', 'selectedElectiveCourseIds' => ['course-x', 'course-a'], 'tenant_id' => 'tenant-a'];

			$this->makeHandler(plan: $plan)->handle($this->makeEvent($choice));

			if ($errors === null) {
				self::assertSame('validated', $this->savedObjects[0]['object']['lifecycle'], $label);
				continue;
			}

			self::assertSame('needs-revision', $this->savedObjects[0]['object']['lifecycle'], $label);
			self::assertSame($errors, $this->savedObjects[0]['object']['validationErrors'], $label);
		}
	}//end testEveryMandatoryCombinationNamesWhatItMisses()

	/**
	 * Too many electives name the maximum; a malformed mutuallyExclusive
	 * block or group is ignored; a plan that cannot be found imposes no rule.
	 *
	 * @return void
	 */
	public function testMaximumMalformedExclusivityAndAMissingPlan(): void {
		$choice = ['id' => 'choice-max', 'curriculumPlanId' => 'plan-1', 'selectedElectiveCourseIds' => ['course-a', 'course-b', 'course-c'], 'tenant_id' => 'tenant-a'];
		$this->makeHandler(plan: ['id' => 'plan-1', 'electiveRules' => ['maxElectives' => 2, 'mutuallyExclusive' => 'course-a']])->handle($this->makeEvent($choice));
		self::assertSame('needs-revision', $this->savedObjects[0]['object']['lifecycle']);
		self::assertSame(['At most 2 elective(s) allowed (selected 3).'], $this->savedObjects[0]['object']['validationErrors']);

		$this->savedObjects = [];
		$this->makeHandler(plan: ['id' => 'plan-1', 'electiveRules' => ['mutuallyExclusive' => ['course-a', ['course-b', 'course-c']]]])->handle($this->makeEvent($choice));
		self::assertSame(['Mutually exclusive courses selected together: course-b, course-c.'], $this->savedObjects[0]['object']['validationErrors']);

		$this->savedObjects = [];
		$this->makeHandler(plan: null)->handle($this->makeEvent($choice));
		self::assertSame('validated', $this->savedObjects[0]['object']['lifecycle']);
	}//end testMaximumMalformedExclusivityAndAMissingPlan()
}//end class
