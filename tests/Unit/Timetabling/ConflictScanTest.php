<?php

/**
 * Learniq ConflictScan unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling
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
 * @spec openspec/specs/timetabling/spec.md#requirement-conflict-detection-flags-double-bookings-and-capacity-overruns-without-resolving-them
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling;

use OCA\Learniq\Timetabling\ConflictScan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A scan starts empty, keeps its tenant and open conflicts, and holds its own caches.
 */
#[CoversClass(\OCA\Learniq\Timetabling\ConflictScan::class)]
class ConflictScanTest extends TestCase {

	/**
	 * A new scan carries its tenant and open conflict keys and has empty caches and queue.
	 *
	 * @return void
	 */
	public function testNewScanStartsEmptyWithItsTenantAndOpenConflicts(): void {
		$scan = new ConflictScan(tenantId: 'tenant-a', existingOpen: ['s1|s2|room' => true]);

		$this->assertSame(expected: 'tenant-a', actual: $scan->tenantId);
		$this->assertSame(expected: ['s1|s2|room' => true], actual: $scan->existingOpen);
		$this->assertSame(expected: [], actual: $scan->cohortCache);
		$this->assertSame(expected: [], actual: $scan->roomCache);
		$this->assertSame(expected: [], actual: $scan->assessmentCache);
		$this->assertSame(expected: [], actual: $scan->toCreate);
	}//end testNewScanStartsEmptyWithItsTenantAndOpenConflicts()

	/**
	 * A cached miss (null) is kept apart from an absent key, and queued rows keep their order.
	 *
	 * @return void
	 */
	public function testCachesKeepAMissAndTheQueueKeepsItsOrder(): void {
		$scan = new ConflictScan(tenantId: 't', existingOpen: []);

		$scan->roomCache['r1'] = null;
		$scan->cohortCache['c1'] = ['id' => 'c1'];
		$scan->assessmentCache['s1'] = null;
		$scan->toCreate[] = ['kind' => 'room'];
		$scan->toCreate[] = ['kind' => 'cohort'];

		$this->assertArrayHasKey(key: 'r1', array: $scan->roomCache);
		$this->assertNull(actual: $scan->roomCache['r1']);
		$this->assertArrayNotHasKey(key: 'r2', array: $scan->roomCache);
		$this->assertSame(expected: ['id' => 'c1'], actual: $scan->cohortCache['c1']);
		$this->assertArrayHasKey(key: 's1', array: $scan->assessmentCache);
		$this->assertSame(expected: 'cohort', actual: $scan->toCreate[1]['kind']);
	}//end testCachesKeepAMissAndTheQueueKeepsItsOrder()

	/**
	 * Two scans never share caches.
	 *
	 * @return void
	 */
	public function testScansDoNotShareState(): void {
		$first  = new ConflictScan(tenantId: 'a', existingOpen: []);
		$second = new ConflictScan(tenantId: 'b', existingOpen: []);

		$first->toCreate[] = ['kind' => 'room'];

		$this->assertSame(expected: [], actual: $second->toCreate);
	}//end testScansDoNotShareState()
}//end class
