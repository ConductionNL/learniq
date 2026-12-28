<?php

/**
 * Tests for AssignmentGradePlan: an assignment's curriculum plan resolved
 * through its course.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mcp-tool-surface/spec.md#requirement-an-agent-grade-is-a-concept-a-teacher-publishes-req-009
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AssignmentGradePlan;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for AssignmentGradePlan.
 */
#[CoversClass(\OCA\Learniq\Service\AssignmentGradePlan::class)]
class AssignmentGradePlanTest extends TestCase {

	/**
	 * Build the resolver over in-memory rows, keyed "schema/id".
	 *
	 * @param array<string, array<string, mixed>|null> $rows  Rows; null makes find() return null.
	 * @param array<int, string>                       $calls Receives "schema/id" of every find().
	 *
	 * @return AssignmentGradePlan
	 */
	private function makePlan(array $rows, array &$calls = []): AssignmentGradePlan {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($rows, &$calls) {
				$key     = ($options?->schema ?? '').'/'.$id;
				$calls[] = $key.'@'.($options?->register ?? '');
				if (array_key_exists($key, $rows) === false) {
					throw new RuntimeException('not found');
				}

				if ($rows[$key] === null) {
					return null;
				}

				return OrEntityFactory::make($rows[$key], (string)$options?->schema);
			}
		);

		return new AssignmentGradePlan(objectService: $objects);
	}//end makePlan()

	/**
	 * The plan is the course's plan, carrying the plan's grade scale.
	 *
	 * @return void
	 */
	public function testPlanIsTheCoursePlanWithItsGradeScale(): void {
		$calls = [];
		$plan  = $this->makePlan(
			rows: [
				'course/c1'          => ['id' => 'c1', 'curriculumPlanId' => 'p1'],
				'curriculum-plan/p1' => ['id' => 'p1', 'gradeScaleId' => 'gs1'],
			],
			calls: $calls
		);

		self::assertSame(['id' => 'p1', 'gradeScaleId' => 'gs1'], $plan->planOf(['courseId' => 'c1']));
		self::assertSame(['course/c1@learniq', 'curriculum-plan/p1@learniq'], $calls);
	}//end testPlanIsTheCoursePlanWithItsGradeScale()

	/**
	 * A plan without a grade scale yields '' for the default scale.
	 *
	 * @return void
	 */
	public function testPlanWithoutGradeScaleYieldsEmptyScale(): void {
		$plan = $this->makePlan(
			rows: [
				'course/c1'          => ['id' => 'c1', 'curriculumPlanId' => 'p1'],
				'curriculum-plan/p1' => ['id' => 'p1'],
			]
		);

		self::assertSame(['id' => 'p1', 'gradeScaleId' => ''], $plan->planOf(['courseId' => 'c1']));
	}//end testPlanWithoutGradeScaleYieldsEmptyScale()

	/**
	 * An assignment without a course reads nothing and has no plan.
	 *
	 * @return void
	 */
	public function testNoCourseIdReadsNothing(): void {
		$calls = [];
		$plan  = $this->makePlan(rows: [], calls: $calls);

		self::assertNull($plan->planOf([]));
		self::assertSame([], $calls);
	}//end testNoCourseIdReadsNothing()

	/**
	 * A course the caller cannot read (find throws) has no plan.
	 *
	 * @return void
	 */
	public function testUnreadableCourseHasNoPlan(): void {
		$calls = [];
		$plan  = $this->makePlan(rows: [], calls: $calls);

		self::assertNull($plan->planOf(['courseId' => 'c9']));
		self::assertSame(['course/c9@learniq'], $calls);
	}//end testUnreadableCourseHasNoPlan()

	/**
	 * A plan that find() returns null for has no plan.
	 *
	 * @return void
	 */
	public function testNullPlanObjectHasNoPlan(): void {
		$plan = $this->makePlan(
			rows: [
				'course/c1'          => ['id' => 'c1', 'curriculumPlanId' => 'p1'],
				'curriculum-plan/p1' => null,
			]
		);

		self::assertNull($plan->planOf(['courseId' => 'c1']));
	}//end testNullPlanObjectHasNoPlan()

	/**
	 * A submission of an assignment linked to a plan component is graded for
	 * its first learner, under the plan, component, course and scale.
	 *
	 * @return void
	 */
	public function testTheTargetNamesLearnerPlanComponentCourseAndScale(): void {
		$plan = $this->makePlan(
			rows: [
				'course/c1'          => ['id' => 'c1', 'curriculumPlanId' => 'p1'],
				'curriculum-plan/p1' => ['id' => 'p1', 'gradeScaleId' => 's1'],
			]
		);

		self::assertSame(
			[
				'learnerId'        => 'learner-1',
				'curriculumPlanId' => 'p1',
				'componentId'      => 'comp-1',
				'courseId'         => 'c1',
				'gradeScaleId'     => 's1',
			],
			$plan->targetOf(
				submission: ['learnerIds' => ['learner-1', 'learner-2']],
				assignment: ['courseId' => 'c1', 'curriculumPlanComponentId' => 'comp-1']
			)
		);
	}//end testTheTargetNamesLearnerPlanComponentCourseAndScale()

	/**
	 * Without a learner, a component or a plan there is no target.
	 *
	 * @return void
	 */
	public function testNoLearnerComponentOrPlanMeansNoTarget(): void {
		$plan = $this->makePlan(
			rows: [
				'course/c1'          => ['id' => 'c1', 'curriculumPlanId' => 'p1'],
				'curriculum-plan/p1' => ['id' => 'p1', 'gradeScaleId' => 's1'],
			]
		);
		$assignment = ['courseId' => 'c1', 'curriculumPlanComponentId' => 'comp-1'];

		self::assertNull($plan->targetOf(submission: ['learnerIds' => []], assignment: $assignment));
		self::assertNull($plan->targetOf(submission: ['learnerIds' => ['learner-1']], assignment: ['courseId' => 'c1']));
		self::assertNull($plan->targetOf(submission: ['learnerIds' => ['learner-1']], assignment: ['courseId' => 'c9', 'curriculumPlanComponentId' => 'comp-1']));
	}//end testNoLearnerComponentOrPlanMeansNoTarget()
}//end class
