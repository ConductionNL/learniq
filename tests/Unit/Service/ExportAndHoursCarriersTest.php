<?php

/**
 * CohortContactHours and LearningRecordWalk: the defaults and write rules callers rely on.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use Error;
use OCA\Learniq\Service\CohortContactHours;
use OCA\Learniq\Service\LearningRecordPeriod;
use OCA\Learniq\Service\LearningRecordWalk;
use PHPUnit\Framework\TestCase;

/**
 * The hours of one group and the state of one export walk.
 */
final class ExportAndHoursCarriersTest extends TestCase {

	/**
	 * A new walk holds its composition and period and starts with nothing reported.
	 *
	 * @return void
	 */
	public function testANewWalkStartsEmpty(): void {
		$period = new LearningRecordPeriod(from: '2026-01-01', to: null);
		$walk = new LearningRecordWalk(composition: ['courses' => [['id' => 'c1']]], period: $period);

		$this->assertSame($period, $walk->period);
		$this->assertSame(['courses' => [['id' => 'c1']]], $walk->composition);
		$this->assertSame([], $walk->coverageReport);
		$this->assertSame([], $walk->scholiqNative);
	}//end testANewWalkStartsEmpty()

	/**
	 * The composition of a walk cannot be swapped while it runs.
	 *
	 * @return void
	 */
	public function testTheCompositionIsReadOnly(): void {
		$walk = new LearningRecordWalk(composition: [], period: new LearningRecordPeriod(from: null, to: null));

		$this->expectException(Error::class);
		$walk->composition = ['x' => []];
	}//end testTheCompositionIsReadOnly()

	/**
	 * Two walks do not share what they collect.
	 *
	 * @return void
	 */
	public function testWalksDoNotShareWhatTheyCollect(): void {
		$period = new LearningRecordPeriod(from: null, to: null);
		$first = new LearningRecordWalk(composition: [], period: $period);
		$first->coverageReport[] = ['outcome' => 'included'];

		$second = new LearningRecordWalk(composition: [], period: $period);

		$this->assertCount(1, $first->coverageReport);
		$this->assertSame([], $second->coverageReport);
	}//end testWalksDoNotShareWhatTheyCollect()

	/**
	 * A group's hours are read back as filled in, and "no active plan" stays null.
	 *
	 * @return void
	 */
	public function testContactHoursKeepTheirFiguresAndANullOwedMeansNoPlan(): void {
		$hours = new CohortContactHours();
		$hours->cohortId = 'g1';
		$hours->margin = 10;
		$hours->owed = null;
		$hours->given = ['c1' => 12.5];
		$hours->attended = ['l1' => ['c1' => 10.0]];

		$this->assertSame('g1', $hours->cohortId);
		$this->assertSame(10, $hours->margin);
		$this->assertNull($hours->owed);
		$this->assertSame(12.5, $hours->given['c1']);
		$this->assertSame(10.0, $hours->attended['l1']['c1']);
	}//end testContactHoursKeepTheirFiguresAndANullOwedMeansNoPlan()

	/**
	 * Reading a figure before it is set is an error, so a half-built group cannot pass as zero.
	 *
	 * @return void
	 */
	public function testContactHoursNotYetFilledInCannotBeRead(): void {
		$hours = new CohortContactHours();

		$this->expectException(Error::class);
		$hours->given;
	}//end testContactHoursNotYetFilledInCannotBeRead()
}//end class
