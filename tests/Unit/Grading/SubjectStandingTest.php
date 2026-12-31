<?php

/**
 * Learniq SubjectStanding and NextMarkEffect unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Grading
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Grading;

use OCA\Learniq\Grading\NextMarkEffect;
use OCA\Learniq\Grading\SubjectStanding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Board vaartveld/Detail: Wiskunde A at 5,2, the next test counts 3 times.
 */
#[CoversClass(SubjectStanding::class)]
#[CoversClass(NextMarkEffect::class)]
class SubjectStandingTest extends TestCase {

	private const PLAN = [
		'formula' => 'weighted-average',
		'components' => [
			['componentId' => 'so-h1', 'label' => 'SO hoofdstuk 1', 'weight' => 1],
			['componentId' => 'toets-h12', 'label' => 'Toets hoofdstuk 1 en 2', 'weight' => 3],
			['componentId' => 'so-h3', 'label' => 'SO hoofdstuk 3', 'weight' => 1],
			['componentId' => 'toets-h34', 'label' => 'Toets hoofdstuk 3 en 4', 'weight' => 3],
		],
		'passRules' => [['componentId' => null, 'minValue' => 5.5]],
	];

	private const BREAKDOWN = [
		'components' => [
			'so-h1' => ['value' => 6.1, 'weight' => 1.0],
			'toets-h12' => ['value' => 4.7, 'weight' => 3.0],
			'so-h3' => ['value' => 5.8, 'weight' => 1.0],
		],
	];

	/**
	 * The board's numbers: 26,0 over 5, a 6,0 needed, 5,0/6,0/7,0 give 5,1/5,5/5,9.
	 *
	 * @return void
	 * @spec   openspec/specs/grading/spec.md#scenario-wiskunde-a-under-55
	 */
	public function testTheBoardsWiskundeA(): void {
		$standing = (new SubjectStanding())->fieldsOf(breakdown: self::BREAKDOWN, plan: self::PLAN, dueAt: '2026-11-10T08:30:00+01:00');

		$this->assertSame(26.0, $standing['weightedSum']);
		$this->assertSame(5.0, $standing['weightTotal']);
		$this->assertSame(5.5, $standing['passMark']);
		$this->assertSame('Toets hoofdstuk 3 en 4', $standing['nextTestName']);
		$this->assertSame(3.0, $standing['nextTestWeight']);
		$this->assertSame('2026-11-10T08:30:00+01:00', $standing['nextTestDueAt']);
		$this->assertSame(6.0, $standing['markNeeded']);
		$this->assertSame([5.0, 5.1, 6.0, 5.5, 7.0, 5.9], [
			$standing['ifLowerMark'], $standing['ifLowerAverage'],
			$standing['ifMark'], $standing['ifAverage'],
			$standing['ifHigherMark'], $standing['ifHigherAverage'],
		]);
	}//end testTheBoardsWiskundeA()

	/**
	 * A pupil above the pass mark needs nothing; the effects centre on her average.
	 *
	 * @return void
	 */
	public function testAPassingAverageNeedsNoMark(): void {
		$breakdown = ['components' => ['so-h1' => ['value' => 7.2, 'weight' => 1.0]]];
		$standing = (new SubjectStanding())->fieldsOf(breakdown: $breakdown, plan: self::PLAN);

		$this->assertNull($standing['markNeeded']);
		$this->assertSame('Toets hoofdstuk 1 en 2', $standing['nextTestName']);
		$this->assertSame([6.0, 7.0, 8.0], [$standing['ifLowerMark'], $standing['ifMark'], $standing['ifHigherMark']]);
		$this->assertSame(6.3, $standing['ifLowerAverage']);
	}//end testAPassingAverageNeedsNoMark()

	/**
	 * Every component marked: totals, no next test.
	 *
	 * @return void
	 */
	public function testNoNextTestWhenEveryComponentHasAMark(): void {
		$breakdown = self::BREAKDOWN;
		$breakdown['components']['toets-h34'] = ['value' => 6.0, 'weight' => 3.0];
		$standing = (new SubjectStanding())->fieldsOf(breakdown: $breakdown, plan: self::PLAN);

		$this->assertSame(44.0, $standing['weightedSum']);
		$this->assertNull($standing['nextTestName']);
		$this->assertNull($standing['markNeeded']);
		$this->assertNull((new SubjectStanding())->nextComponentId(breakdown: $breakdown, plan: self::PLAN));
	}//end testNoNextTestWhenEveryComponentHasAMark()

	/**
	 * Another formula, or no marks, explains nothing.
	 *
	 * @return void
	 */
	public function testOtherFormulasAndNoMarksGiveNothing(): void {
		$plan = self::PLAN;
		$plan['formula'] = 'best-of-n';
		$this->assertSame(SubjectStanding::EMPTY, (new SubjectStanding())->fieldsOf(breakdown: self::BREAKDOWN, plan: $plan));
		$this->assertSame(SubjectStanding::EMPTY, (new SubjectStanding())->fieldsOf(breakdown: [], plan: self::PLAN));
	}//end testOtherFormulasAndNoMarksGiveNothing()

	/**
	 * A mark above the scale cannot pass: no mark needed is given.
	 *
	 * @return void
	 */
	public function testNoMarkNeededWhenNoneOfTheScaleReachesThePass(): void {
		$effect = new NextMarkEffect(weightedSum: 10.0, weightTotal: 5.0);
		$this->assertNull($effect->markNeeded(passMark: 5.5, weight: 1.0));
		$this->assertSame(2.0, $effect->average());
	}//end testNoMarkNeededWhenNoneOfTheScaleReachesThePass()

	/**
	 * The next component id is the first plan component without a mark; none when all are marked.
	 *
	 * @return void
	 */
	public function testNextComponentId(): void {
		$standing = new SubjectStanding();

		$this->assertSame('toets-h34', $standing->nextComponentId(breakdown: self::BREAKDOWN, plan: self::PLAN));
		$this->assertNull(
			$standing->nextComponentId(
				breakdown: ['components' => ['so-h1' => ['value' => 6.0, 'weight' => 1.0]]],
				plan: ['components' => [['componentId' => 'so-h1']]]
			)
		);
	}//end testNextComponentId()

	/**
	 * Malformed components are skipped, a plan without a pass mark needs no
	 * mark, and an unnamed next test has no name.
	 *
	 * @return void
	 */
	public function testMalformedRowsAndNoPassMark(): void {
		$standing = (new SubjectStanding())->fieldsOf(
			breakdown: ['components' => ['so-h1' => ['value' => 6.0, 'weight' => 2.0], 'broken' => 'x', 'half' => ['value' => 9.0]]],
			plan: [
				'components' => ['not-a-component', ['weight' => 1], ['componentId' => 'so-h1'], ['componentId' => 'toets', 'label' => '  ', 'weight' => 2]],
				'passRules' => [['componentId' => 'so-h1', 'minValue' => 5.5], ['componentId' => null, 'minValue' => 'n.v.t.']],
			]
		);

		$this->assertSame(12.0, $standing['weightedSum']);
		$this->assertSame(2.0, $standing['weightTotal']);
		$this->assertNull($standing['passMark']);
		$this->assertNull($standing['markNeeded']);
		$this->assertNull($standing['nextTestName']);
		$this->assertSame(2.0, $standing['nextTestWeight']);
		$this->assertSame(6.0, $standing['ifAverage'], 'without a pass mark the effects centre on her average');
	}//end testMalformedRowsAndNoPassMark()
}
