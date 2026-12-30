<?php

/**
 * Tests for SessionPair: the two sessions of one overlap, as given.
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

use OCA\Learniq\Timetabling\SessionPair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SessionPair.
 */
#[CoversClass(\OCA\Learniq\Timetabling\SessionPair::class)]
class SessionPairTest extends TestCase {

	/**
	 * Both sessions come back in the order they were given.
	 *
	 * @return void
	 */
	public function testKeepsBothSessionsInOrder(): void {
		$a = ['id' => 's-1', 'startsAt' => '2026-01-05T09:00:00+01:00'];
		$b = ['id' => 's-2', 'startsAt' => '2026-01-05T09:30:00+01:00'];

		$pair = new SessionPair(sessionA: $a, sessionB: $b);

		$this->assertSame($a, $pair->sessionA);
		$this->assertSame($b, $pair->sessionB);
	}//end testKeepsBothSessionsInOrder()

	/**
	 * The pair is read-only.
	 *
	 * @return void
	 */
	public function testPairIsReadonly(): void {
		$pair = new SessionPair(sessionA: ['id' => 's-1'], sessionB: ['id' => 's-2']);

		$this->expectException(\Error::class);
		// @phpstan-ignore-next-line assigning a readonly property is the point of this test.
		$pair->sessionA = ['id' => 's-3'];
	}//end testPairIsReadonly()
}//end class
