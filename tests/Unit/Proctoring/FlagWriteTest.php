<?php

/**
 * FlagWrite: the state of one flags write under review.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Proctoring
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
 * @spec openspec/specs/assessment/spec.md#requirement-only-staff-decide-a-flag-and-the-server-records-who-did
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Proctoring;

use DateTimeImmutable;
use Error;
use OCA\Learniq\Proctoring\FlagWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A flags write keeps exactly what the review put on it, and nothing until then.
 */
#[CoversClass(\OCA\Learniq\Proctoring\FlagWrite::class)]
class FlagWriteTest extends TestCase {

	/**
	 * The writer's facts read back as they were set.
	 *
	 * @return void
	 */
	public function testItKeepsTheValuesTheReviewSetsOnIt(): void {
		$now   = new DateTimeImmutable('2026-10-01T09:00:00+00:00');
		$write = new FlagWrite();

		$write->storedById = ['flag-1' => ['reviewedBy' => 'teacher-0']];
		$write->uid        = 'teacher-1';
		$write->staff      = true;
		$write->now        = $now;

		$this->assertSame(expected: ['flag-1' => ['reviewedBy' => 'teacher-0']], actual: $write->storedById);
		$this->assertSame(expected: 'teacher-1', actual: $write->uid);
		$this->assertTrue(condition: $write->staff);
		$this->assertSame(expected: $now, actual: $write->now);
	}//end testItKeepsTheValuesTheReviewSetsOnIt()

	/**
	 * A write nobody has filled in refuses to be read, so a missing writer never passes as staff.
	 *
	 * @return void
	 */
	public function testAnUnfilledWriteRefusesToBeRead(): void {
		$write = new FlagWrite();

		$this->expectException(exception: Error::class);
		$this->assertFalse(condition: $write->staff);
	}//end testAnUnfilledWriteRefusesToBeRead()

	/**
	 * Two writes do not share their values.
	 *
	 * @return void
	 */
	public function testTwoWritesDoNotShareValues(): void {
		$first        = new FlagWrite();
		$first->uid   = 'teacher-1';
		$second       = new FlagWrite();
		$second->uid  = 'teacher-2';

		$this->assertSame(expected: 'teacher-1', actual: $first->uid);
		$this->assertSame(expected: 'teacher-2', actual: $second->uid);
	}//end testTwoWritesDoNotShareValues()
}//end class
