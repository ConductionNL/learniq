<?php

/**
 * Tests for ConflictFinding: the conflict the detector hands on unchanged.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling;

use OCA\Learniq\Timetabling\ConflictFinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConflictFinding.
 */
#[CoversClass(\OCA\Learniq\Timetabling\ConflictFinding::class)]
class ConflictFindingTest extends TestCase {

	/**
	 * The sessions, kind and shared identity come back as given.
	 *
	 * @return void
	 */
	public function testKeepsSessionsKindAndScope(): void {
		$finding = new ConflictFinding(sessionIds: ['s-1', 's-2'], kind: 'room', scopeRef: 'room-7');

		$this->assertSame(['s-1', 's-2'], $finding->sessionIds);
		$this->assertSame('room', $finding->kind);
		$this->assertSame('room-7', $finding->scopeRef);
	}//end testKeepsSessionsKindAndScope()

	/**
	 * A conflict without a shared identity keeps a null scope, not an empty string.
	 *
	 * @return void
	 */
	public function testScopeMayBeNull(): void {
		$finding = new ConflictFinding(sessionIds: ['s-1'], kind: 'capacity', scopeRef: null);

		$this->assertNull($finding->scopeRef);
		$this->assertSame('capacity', $finding->kind);
	}//end testScopeMayBeNull()

	/**
	 * The finding is read-only: a detector cannot change a conflict it has reported.
	 *
	 * @return void
	 */
	public function testFindingIsReadonly(): void {
		$finding = new ConflictFinding(sessionIds: ['s-1'], kind: 'room', scopeRef: 'r');

		$this->expectException(\Error::class);
		// @phpstan-ignore-next-line assigning a readonly property is the point of this test.
		$finding->kind = 'teacher';
	}//end testFindingIsReadonly()
}//end class
