<?php

/**
 * Learniq PupilSignals unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Pupil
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
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilList;
use OCA\Learniq\Service\Pupil\PupilSignals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the care and attendance signals of a pupil row on the list.
 */
#[CoversClass(PupilSignals::class)]
class PupilSignalsTest extends TestCase {

	/**
	 * The class under test.
	 *
	 * @var PupilSignals
	 */
	private PupilSignals $signals;

	/**
	 * Set up the class under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->signals = new PupilSignals();
	}//end setUp()

	/**
	 * The care column: a running plan wins, then a request with the care
	 * coordinator, then any other open request, else nothing.
	 *
	 * @param list<array<string, mixed>> $plans    The learning plans.
	 * @param list<array<string, mixed>> $requests The support requests.
	 * @param string                     $expected The expected care value.
	 *
	 * @return void
	 */
	#[DataProvider('careProvider')]
	public function testCare(array $plans, array $requests, string $expected): void {
		$this->assertSame($expected, $this->signals->care($plans, $requests));
	}//end testCare()

	/**
	 * Plans and requests with the care they show.
	 *
	 * @return array<string, array{list<array<string, mixed>>, list<array<string, mixed>>, string}>
	 */
	public static function careProvider(): array {
		$submitted = ['lifecycle' => 'submitted'];
		$routed    = ['lifecycle' => 'routed-to-swv'];

		return [
			'nothing at all'                          => [[], [], ''],
			'an active plan'                          => [[['lifecycle' => 'active']], [], PupilList::CARE_PLAN],
			'a plan under evaluation'                 => [[['lifecycle' => 'under-evaluation']], [], PupilList::CARE_PLAN],
			'a running plan beats an open request'    => [[['lifecycle' => 'closed'], ['lifecycle' => 'active']], [$submitted], PupilList::CARE_PLAN],
			'a closed plan is no plan'                => [[['lifecycle' => 'closed'], ['lifecycle' => 'draft']], [], ''],
			'a plan without a lifecycle is no plan'   => [[['title' => 'x']], [], ''],
			'a submitted request is with the IB'      => [[], [$submitted], PupilList::CARE_WITH_COORDINATOR],
			'with the IB wins over a routed request'  => [[], [$routed, $submitted], PupilList::CARE_WITH_COORDINATOR],
			'a routed request is a support request'   => [[], [$routed], PupilList::CARE_SUPPORT_REQUEST],
			'in deliberation is a support request'    => [[], [['lifecycle' => 'in-deliberation']], PupilList::CARE_SUPPORT_REQUEST],
			'a closed request shows nothing'          => [[], [['lifecycle' => 'closed'], ['lifecycle' => 'rejected']], ''],
		];
	}//end careProvider()

	/**
	 * The attendance signal: an open flag wins, then a nearing threshold, else nothing.
	 *
	 * @param list<array<string, mixed>> $flags    The attendance flags.
	 * @param array<string, mixed>|null  $summary  The attendance summary.
	 * @param string                     $expected The expected signal.
	 *
	 * @return void
	 */
	#[DataProvider('attendanceProvider')]
	public function testAttendanceSignal(array $flags, ?array $summary, string $expected): void {
		$this->assertSame($expected, $this->signals->attendanceSignal($flags, $summary));
	}//end testAttendanceSignal()

	/**
	 * Flags and summaries with the signal they show.
	 *
	 * @return array<string, array{list<array<string, mixed>>, array<string, mixed>|null, string}>
	 */
	public static function attendanceProvider(): array {
		$nearing = ['thresholdNearing' => true];

		return [
			'nothing at all'                     => [[], null, ''],
			'an open flag'                       => [[['lifecycle' => 'open']], null, PupilList::SIGNAL_ATTENDANCE_FLAG],
			'a flag in handling'                 => [[['lifecycle' => 'in-handling']], null, PupilList::SIGNAL_ATTENDANCE_FLAG],
			'an open flag beats the threshold'   => [[['lifecycle' => 'closed'], ['lifecycle' => 'open']], $nearing, PupilList::SIGNAL_ATTENDANCE_FLAG],
			'a closed flag, threshold nearing'   => [[['lifecycle' => 'closed']], $nearing, PupilList::SIGNAL_NEARING_THRESHOLD],
			'threshold not nearing'              => [[], ['thresholdNearing' => false], ''],
			'a truthy but non-true threshold'    => [[], ['thresholdNearing' => 1], ''],
		];
	}//end attendanceProvider()

	/**
	 * Without an attendance signal, three or more insufficient grades give the grade signal.
	 *
	 * @return void
	 */
	public function testOrGradeSignalAddsTheGradeSignalFromThreeInsufficient(): void {
		$this->assertSame('', $this->signals->orGradeSignal('', 0));
		$this->assertSame('', $this->signals->orGradeSignal('', 2));
		$this->assertSame(PupilList::SIGNAL_INSUFFICIENT_GRADES, $this->signals->orGradeSignal('', 3));
		$this->assertSame(PupilList::SIGNAL_INSUFFICIENT_GRADES, $this->signals->orGradeSignal('', 7));
	}//end testOrGradeSignalAddsTheGradeSignalFromThreeInsufficient()

	/**
	 * An attendance signal stays as it is, however many grades are insufficient.
	 *
	 * @return void
	 */
	public function testOrGradeSignalKeepsAnAttendanceSignal(): void {
		$this->assertSame(PupilList::SIGNAL_ATTENDANCE_FLAG, $this->signals->orGradeSignal(PupilList::SIGNAL_ATTENDANCE_FLAG, 5));
		$this->assertSame(PupilList::SIGNAL_NEARING_THRESHOLD, $this->signals->orGradeSignal(PupilList::SIGNAL_NEARING_THRESHOLD, 0));
	}//end testOrGradeSignalKeepsAnAttendanceSignal()
}//end class
