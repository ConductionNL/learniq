<?php

/**
 * Learniq point award scenarios, asserted on the awards a transition creates.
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
 * @spec openspec/specs/engagement/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTime;
use DateTimeZone;
use OCA\Learniq\Grading\GradeFormulaEvaluator;
use OCA\Learniq\Listener\PointAwardTriggerHandler;
use OCA\Learniq\Tests\Support\LegacyObjectArgs;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each test names the engagement scenario it proves and asserts the awards
 * that were saved, not the calls that were made.
 */
#[CoversClass(\OCA\Learniq\Listener\PointAwardTriggerHandler::class)]
#[UsesClass(\OCA\Learniq\Listener\PointAwardScope::class)]
#[UsesClass(\OCA\Learniq\Listener\PointAwardSource::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
class PointAwardScenariosTest extends TestCase {

	/**
	 * Completing an enrolment awards the active rule's points once, referencing the enrolment.
	 *
	 * Scenario: Completing mandatory training awards enrolment-completed points.
	 *
	 * @return void
	 */
	public function testCompletingAnEnrolmentAwardsTheRulePoints(): void {
		$saved = $this->transition(
			'enrolment',
			'completed',
			['id' => 'e-1', 'learnerId' => 'ann', 'tenant_id' => 't-1'],
			['enrolment-completed' => [['id' => 'pr-1', 'points' => 10]]],
		);

		$this->assertCount(1, $saved);
		$this->assertSame('ann', $saved[0]['learnerId']);
		$this->assertSame('pr-1', $saved[0]['pointRuleId']);
		$this->assertSame('e-1', $saved[0]['sourceObjectId']);
		$this->assertSame('enrolment', $saved[0]['sourceKind']);
		$this->assertSame(10.0, $saved[0]['points']);
	}//end testCompletingAnEnrolmentAwardsTheRulePoints()

	/**
	 * An on-time submission awards points to its learner; a late one awards nothing.
	 *
	 * Scenario: An on-time submission awards submission-on-time points, a late one does not.
	 *
	 * @return void
	 */
	public function testOnlyAnOnTimeSubmissionAwardsPoints(): void {
		$rules = ['submission-on-time' => [['id' => 'pr-7', 'points' => 5]]];

		$onTime = $this->transition('submission', 'submitted', ['id' => 'sub-1', 'isLate' => false, 'learnerIds' => ['ann']], $rules);
		$late   = $this->transition('submission', 'submitted', ['id' => 'sub-2', 'isLate' => true, 'learnerIds' => ['ann']], $rules);

		$this->assertCount(1, $onTime);
		$this->assertSame('sub-1', $onTime[0]['sourceObjectId']);
		$this->assertSame(5.0, $onTime[0]['points']);
		$this->assertSame([], $late);
	}//end testOnlyAnOnTimeSubmissionAwardsPoints()

	/**
	 * A published passing grade awards points that reference the curriculum plan.
	 *
	 * Scenario: A passing GradeEntry awards finalgrade-passed points.
	 *
	 * @return void
	 */
	public function testAPassingGradeAwardsPointsForTheCurriculumPlan(): void {
		$entry = ['learnerId' => 'ann', 'curriculumPlanId' => 'cp-1'];
		$rules = ['finalgrade-passed' => [['id' => 'pr-9', 'points' => 20]]];

		$passed = $this->transition('grade-entry', 'published', $entry, $rules, [], true);
		$failed = $this->transition('grade-entry', 'published', $entry, $rules, [], false);

		$this->assertCount(1, $passed);
		$this->assertSame('cp-1', $passed[0]['sourceObjectId']);
		$this->assertSame(20.0, $passed[0]['points']);
		$this->assertSame([], $failed);
	}//end testAPassingGradeAwardsPointsForTheCurriculumPlan()

	/**
	 * Republishing a revised grade for the same plan does not create a second award.
	 *
	 * Scenario: Republishing a revised GradeEntry does not duplicate the award.
	 *
	 * @return void
	 */
	public function testRepublishingAGradeDoesNotDuplicateTheAward(): void {
		$entry    = ['learnerId' => 'ann', 'curriculumPlanId' => 'cp-1'];
		$rules    = ['finalgrade-passed' => [['id' => 'pr-9', 'points' => 20]]];
		$existing = [['learnerId' => 'ann', 'pointRuleId' => 'pr-9', 'sourceObjectId' => 'cp-1']];

		$saved = $this->transition('grade-entry', 'published', $entry, $rules, $existing, true);

		$this->assertSame([], $saved);
	}//end testRepublishingAGradeDoesNotDuplicateTheAward()

	/**
	 * Run the handler for one transition and return the point awards it saved.
	 *
	 * @param string                                     $schema   The transitioned schema.
	 * @param string                                     $to       The target state.
	 * @param array<string, mixed>                       $data     The object data.
	 * @param array<string, list<array<string, mixed>>>  $rules    Active point rules by kind.
	 * @param list<array<string, mixed>>                 $existing Awards that already exist.
	 * @param bool                                       $passed   Whether the grade evaluator passes.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function transition(string $schema, string $to, array $data, array $rules, array $existing=[], bool $passed=false): array {
		$saved   = [];
		$service = $this->createMock(ObjectService::class);
		$service->method('findAll')->willReturnCallback(
			static function (...$args) use ($rules, $existing): array {
				$filters = $args[0]['filters'];
				if ($filters['schema'] === 'point-rule') {
					return array_map(
						static fn (array $rule) => OrEntityFactory::make($rule, 'point-rule'),
						($rules[$filters['kind']] ?? [])
					);
				}

				foreach ($existing as $award) {
					if ($award['learnerId'] === $filters['learnerId'] && $award['pointRuleId'] === $filters['pointRuleId'] && $award['sourceObjectId'] === $filters['sourceObjectId']) {
						return [OrEntityFactory::make($award, 'point-award')];
					}
				}

				return [];
			}
		);
		$service->method('saveObject')->willReturnCallback(
			static function (...$args) use (&$saved) {
				$args   = LegacyObjectArgs::positional(method: 'saveObject', args: $args);
				$params = LegacyObjectArgs::parameters(ObjectService::class, 'saveObject');
				$named  = [];
				foreach ($args as $i => $value) {
					$named[$params[$i]->getName()] = $value;
				}

				$saved[] = $named['object'];
				return OrEntityFactory::make($named['object'], (string) $named['schema']);
			}
		);
		$evaluator = $this->createMock(GradeFormulaEvaluator::class);
		$evaluator->method('evaluate')->willReturn(['passed' => $passed]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-03-04T05:06:07', new DateTimeZone('UTC')));

		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($entity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn($schema);
		$event->method('getTo')->willReturn($to);

		(new PointAwardTriggerHandler($service, $evaluator, $time, TransitionScope::resolver()))->handle($event);

		return $saved;
	}//end transition()
}//end class
