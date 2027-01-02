<?php

/**
 * Learniq GradebookEntryBody tests
 *
 * Pins the reading of a typed mark and the GradeEntry body it becomes.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\GradebookEntryBody;
use PHPUnit\Framework\TestCase;

/**
 * The GradeEntry body of a typed gradebook cell.
 */
class GradebookEntryBodyTest extends TestCase {

	/**
	 * A mark is read with a decimal comma; empty and non-numeric input is no mark.
	 *
	 * @return void
	 */
	public function testAMarkIsReadWithACommaAndBadInputIsNull(): void {
		$body = new GradebookEntryBody();

		self::assertSame(7.5, $body->parseMark(raw: ' 7,5 '));
		self::assertSame(6.0, $body->parseMark(raw: 6));
		self::assertNull($body->parseMark(raw: ''));
		self::assertNull($body->parseMark(raw: 'ten'));
		self::assertNull($body->parseMark(raw: ['7']));
	}//end testAMarkIsReadWithACommaAndBadInputIsNull()

	/**
	 * A component is found by its id only.
	 *
	 * @return void
	 */
	public function testAComponentIsFoundByItsId(): void {
		$plan = ['components' => [['componentId' => 'c1', 'label' => 'Exam'], 'junk', ['componentId' => 'c2']]];

		self::assertSame('Exam', (new GradebookEntryBody())->component(plan: $plan, componentId: 'c1')['label']);
		self::assertNull((new GradebookEntryBody())->component(plan: $plan, componentId: 'c9'));
		self::assertNull((new GradebookEntryBody())->component(plan: [], componentId: 'c1'));
	}//end testAComponentIsFoundByItsId()

	/**
	 * The body names learner, plan, component and cohort, and the component's scale wins over the plan's.
	 *
	 * @return void
	 */
	public function testTheBodyTargetsTheCellAndPrefersTheComponentScale(): void {
		$plan = ['id' => 'p1', 'gradeScaleId' => 'plan-scale', 'tenant_id' => 't1'];
		$entry = new GradebookEntryBody();

		$body = $entry->build(plan: $plan, component: ['componentId' => 'c1', 'gradeScaleId' => 'own-scale', 'weight' => 2, 'period' => 'P1'], cohortId: 'co1', learnerId: 'anna', value: 7.5, grader: 'teacher', gradedAt: '2027-01-02T10:00:00+00:00');
		self::assertSame(
			['learnerId' => 'anna', 'curriculumPlanId' => 'p1', 'componentId' => 'c1', 'cohortId' => 'co1', 'gradeScaleId' => 'own-scale', 'sourceKind' => 'manual', 'value' => 7.5, 'weight' => 2, 'period' => 'P1', 'grader' => 'teacher', 'gradedAt' => '2027-01-02T10:00:00+00:00', 'tenant_id' => 't1'],
			$body
		);

		$fallback = $entry->build(plan: $plan, component: ['componentId' => 'c2'], cohortId: 'co1', learnerId: 'anna', value: 5.0, grader: 'teacher', gradedAt: 'x');
		self::assertSame('plan-scale', $fallback['gradeScaleId']);
		self::assertNull($fallback['weight']);
	}//end testTheBodyTargetsTheCellAndPrefersTheComponentScale()
	/**
	 * A cell is valid only for a learner of the cohort, a component of the plan and a number.
	 *
	 * @return void
	 */
	public function testACellNeedsALearnerOfTheCohortAComponentAndANumber(): void {
		$plan = ['components' => [['componentId' => 'c1']]];
		$cohort = ['learnerIds' => ['anna']];
		$entry = new GradebookEntryBody();

		self::assertSame(['component' => ['componentId' => 'c1'], 'mark' => 7.0], $entry->cell(plan: $plan, cohort: $cohort, learnerId: 'anna', componentId: 'c1', raw: '7'));
		self::assertNull($entry->cell(plan: $plan, cohort: $cohort, learnerId: 'bob', componentId: 'c1', raw: '7'));
		self::assertNull($entry->cell(plan: $plan, cohort: $cohort, learnerId: 'anna', componentId: 'c2', raw: '7'));
		self::assertNull($entry->cell(plan: $plan, cohort: $cohort, learnerId: 'anna', componentId: 'c1', raw: 'x'));
	}//end testACellNeedsALearnerOfTheCohortAComponentAndANumber()

}//end class
