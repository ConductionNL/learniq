<?php

/**
 * Tests for ConferenceSlotClaim: a slot that is gone cannot be claimed.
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
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceSlotClaim;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConferenceSlotClaim.
 */
#[CoversClass(\OCA\Learniq\Service\ConferenceSlotClaim::class)]
class ConferenceSlotClaimTest extends TestCase {

	/**
	 * A slot that is no longer there is refused as unknown, nothing is
	 * written, and both locks are released again.
	 *
	 * @return void
	 */
	public function testAGoneSlotIsUnknownAndTheLocksAreReleased(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(null);
		$objects->expects($this->never())->method('saveObject');
		$acquired = [];
		$released = [];
		$locks    = $this->createMock(ILockingProvider::class);
		$locks->method('acquireLock')->willReturnCallback(
			static function (string $path) use (&$acquired): void {
				$acquired[] = $path;
			}
		);
		$locks->method('releaseLock')->willReturnCallback(
			static function (string $path) use (&$released): void {
				$released[] = $path;
			}
		);

		$answer = (new ConferenceSlotClaim($objects, $locks))->claim(slotId: 'slot-gone', round: ['id' => 'round-1'], booking: ['learnerRef' => 'lp-1']);

		self::assertSame(['refuse' => 'slot-unknown'], $answer);
		self::assertSame([ConferenceSlotClaim::lockKey(name: 'slot/slot-gone'), ConferenceSlotClaim::lockKey(name: 'booking/round-1/lp-1')], $acquired);
		self::assertSame($acquired, $released);
	}//end testAGoneSlotIsUnknownAndTheLocksAreReleased()
}//end class
