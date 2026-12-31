<?php

/**
 * Learniq HourWeekTotalRollup unit tests.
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
 * @spec openspec/specs/bpv/spec.md#requirement-the-hours-bar-shows-approved-waiting-and-returned-hours
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\HourWeekTotalRollup;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for the hours bar sums and the day dates HourWeekTotalRollup keeps on a placement.
 */
class HourWeekTotalRollupTest extends TestCase {

	/**
	 * Build the listener over a findAll() that answers the given weeks.
	 *
	 * @param array<int, mixed> $weeks What the weeks read answers.
	 *
	 * @return HourWeekTotalRollup
	 */
	private function makeListener(array $weeks): HourWeekTotalRollup {
		$objectService = $this->createStub(ObjectService::class);
		$objectService->method('findAll')->willReturn($weeks);

		return new HourWeekTotalRollup(
			$this->createStub(ListenerSchemaResolverInterface::class),
			$objectService,
			new NullLogger()
		);
	}//end makeListener()

	/**
	 * Approved hours add up over every week, waiting only while submitted, returned only when rejected.
	 *
	 * @return void
	 */
	public function testSumsSplitApprovedWaitingAndReturned(): void {
		$listener = $this->makeListener(
			[
				['lifecycle' => 'approved', 'hoursSubmitted' => 8, 'hoursApproved' => 8],
				['lifecycle' => 'submitted', 'hoursSubmitted' => 6.5, 'hoursApproved' => null],
				['lifecycle' => 'rejected', 'hoursSubmitted' => 10, 'hoursApproved' => 4],
				['lifecycle' => 'corrected', 'hoursSubmitted' => 9, 'hoursApproved' => 7.5],
			]
		);

		$this->assertSame(
			['hoursApprovedTotal' => 19.5, 'hoursWaitingTotal' => 6.5, 'hoursReturnedTotal' => 6.0],
			$listener->sumsFor('placement-1')
		);
	}//end testSumsSplitApprovedWaitingAndReturned()

	/**
	 * A placement without weeks has zero hours in every part.
	 *
	 * @return void
	 */
	public function testNoWeeksSumToZero(): void {
		$this->assertSame(
			['hoursApprovedTotal' => 0.0, 'hoursWaitingTotal' => 0.0, 'hoursReturnedTotal' => 0.0],
			$this->makeListener([])->sumsFor('placement-1')
		);
	}//end testNoWeeksSumToZero()

	/**
	 * A non-numeric hours field counts as zero and a returned week never goes negative.
	 *
	 * @return void
	 */
	public function testNonNumericHoursCountZeroAndReturnedNeverNegative(): void {
		$listener = $this->makeListener(
			[
				['lifecycle' => 'rejected', 'hoursSubmitted' => 'n/a', 'hoursApproved' => 5],
				['lifecycle' => 'submitted', 'hoursSubmitted' => 'x'],
			]
		);

		$this->assertSame(
			['hoursApprovedTotal' => 5.0, 'hoursWaitingTotal' => 0.0, 'hoursReturnedTotal' => 0.0],
			$listener->sumsFor('placement-1')
		);
	}//end testNonNumericHoursCountZeroAndReturnedNeverNegative()

	/**
	 * Entities are read through their serialised row.
	 *
	 * @return void
	 */
	public function testEntityRowsAreSerialised(): void {
		$entity = new class () {

			/**
			 * The serialised week.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['lifecycle' => 'approved', 'hoursSubmitted' => 4, 'hoursApproved' => 4];
			}
		};

		$this->assertSame(
			['hoursApprovedTotal' => 4.0, 'hoursWaitingTotal' => 0.0, 'hoursReturnedTotal' => 0.0],
			$this->makeListener([$entity])->sumsFor('placement-1')
		);
	}//end testEntityRowsAreSerialised()

	/**
	 * Day dates are unique, valid and sorted; malformed days are left out.
	 *
	 * @return void
	 */
	public function testDayDatesAreUniqueValidAndSorted(): void {
		$rows = [
			['days' => [['date' => '2026-03-05'], ['date' => '2026-03-02'], 'junk', ['date' => '05-03-2026']]],
			['days' => [['date' => '2026-03-02'], ['date' => null]]],
			['hoursApproved' => 1],
		];

		$this->assertSame(['2026-03-02', '2026-03-05'], HourWeekTotalRollup::dayDatesOf($rows));
		$this->assertSame([], HourWeekTotalRollup::dayDatesOf([]));
	}//end testDayDatesAreUniqueValidAndSorted()

	/**
	 * An event that is not a write of a week never reads or writes anything.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');
		$objectService->expects($this->never())->method('saveObject');

		$listener = new HourWeekTotalRollup(
			$this->createStub(ListenerSchemaResolverInterface::class),
			$objectService,
			new NullLogger()
		);
		$listener->handle(new Event());
	}//end testOtherEventsAreIgnored()
}//end class
