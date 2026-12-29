<?php

/**
 * LessonHours: the lesson-hour range of a request, the hour of a session within its day, and range coverage.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\LessonHours;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LessonHours::class)]
final class LessonHoursTest extends TestCase {

	private LessonHours $hours;

	protected function setUp(): void {
		$this->hours = new LessonHours();
	}//end setUp()

	public function testARequestWithNoHoursHasNoRange(): void {
		$this->assertNull($this->hours->rangeOf(request: []));
		$this->assertNull($this->hours->rangeOf(request: ['fromLessonHour' => 'x', 'toLessonHour' => 0]));
	}//end testARequestWithNoHoursHasNoRange()

	public function testAMissingEndOpensTheRangeToTheFirstOrLastHour(): void {
		$this->assertSame([3, 12], $this->hours->rangeOf(request: ['fromLessonHour' => 3]));
		$this->assertSame([1, 5], $this->hours->rangeOf(request: ['toLessonHour' => '5']));
	}//end testAMissingEndOpensTheRangeToTheFirstOrLastHour()

	public function testHoursOutsideOneToTwelveAreIgnored(): void {
		$this->assertNull($this->hours->rangeOf(request: ['fromLessonHour' => 13]));
		$this->assertSame([2, 12], $this->hours->rangeOf(request: ['fromLessonHour' => 2, 'toLessonHour' => 99]));
		$this->assertNull($this->hours->rangeOf(request: ['fromLessonHour' => '-1']));
	}//end testHoursOutsideOneToTwelveAreIgnored()

	public function testCoverageIsInclusiveAndAnUnknownHourIsNotCovered(): void {
		$this->assertTrue($this->hours->covers(hour: 2, range: [2, 4]));
		$this->assertTrue($this->hours->covers(hour: 4, range: [2, 4]));
		$this->assertFalse($this->hours->covers(hour: 5, range: [2, 4]));
		$this->assertFalse($this->hours->covers(hour: null, range: [1, 12]));
	}//end testCoverageIsInclusiveAndAnUnknownHourIsNotCovered()

	public function testASessionIsNumberedByStartWithinItsOwnDay(): void {
		$sessions = [
			['id' => 'c', 'startsAt' => '2026-09-01T11:00:00+00:00'],
			['id' => 'a', 'startsAt' => '2026-09-01T08:30:00+00:00'],
			['uuid' => 'b', 'startsAt' => '2026-09-01T09:30:00+00:00'],
			['id' => 'other', 'startsAt' => '2026-09-02T08:00:00+00:00'],
			'not-a-session',
		];

		$this->assertSame(1, $this->hours->hourOf(sessionId: 'a', sessions: $sessions));
		$this->assertSame(2, $this->hours->hourOf(sessionId: 'b', sessions: $sessions));
		$this->assertSame(3, $this->hours->hourOf(sessionId: 'c', sessions: $sessions));
		$this->assertSame(1, $this->hours->hourOf(sessionId: 'other', sessions: $sessions));
	}//end testASessionIsNumberedByStartWithinItsOwnDay()

	public function testASessionWithoutAUsableStartHasNoHour(): void {
		$sessions = [
			['id' => 'a', 'startsAt' => 'tomorrow'],
			['id' => 'b'],
		];

		$this->assertNull($this->hours->hourOf(sessionId: 'a', sessions: $sessions));
		$this->assertNull($this->hours->hourOf(sessionId: 'b', sessions: $sessions));
		$this->assertNull($this->hours->hourOf(sessionId: 'missing', sessions: $sessions));
	}//end testASessionWithoutAUsableStartHasNoHour()
}//end class
