<?php

/**
 * Unit tests for the ListenerClock trait: the moment comes from the injected time factory.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude shared listener helper: it adds no behaviour of its own
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTimeImmutable;
use OCA\Learniq\Listener\ListenerClock;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The listener clock reads the factory, never the wall clock.
 */
class ListenerClockTest extends TestCase {

	/**
	 * The moment equals the factory's timestamp, so a test can fix it.
	 *
	 * @return void
	 */
	public function testClockNowReadsTheFactory(): void {
		$factory = $this->createMock(ITimeFactory::class);
		$factory->method('getTime')->willReturn(1_700_000_000);

		$host = new class ($factory) {
			use ListenerClock;

			public function __construct(private ITimeFactory $timeFactory) {
			}

			public function now(): DateTimeImmutable {
				return $this->clockNow();
			}
		};

		$this->assertSame(1_700_000_000, $host->now()->getTimestamp());
	}
}//end class
