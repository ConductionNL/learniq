<?php

/**
 * Learniq ConferenceSlotPattern unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceSlotPattern;
use PHPUnit\Framework\TestCase;

/**
 * The length of a conference slot and the pause after it.
 */
final class ConferenceSlotPatternTest extends TestCase {

	/**
	 * The slot length and the buffer are kept apart, each as given.
	 *
	 * @return void
	 */
	public function testTheSlotLengthAndTheBufferAreKeptApart(): void {
		$pattern = new ConferenceSlotPattern(durationMinutes: 10, bufferMinutes: 5);

		self::assertSame(expected: 10, actual: $pattern->durationMinutes);
		self::assertSame(expected: 5, actual: $pattern->bufferMinutes);
	}//end testTheSlotLengthAndTheBufferAreKeptApart()

	/**
	 * Slots may follow each other without a pause.
	 *
	 * @return void
	 */
	public function testABufferOfZeroIsAllowed(): void {
		self::assertSame(expected: 0, actual: (new ConferenceSlotPattern(durationMinutes: 15, bufferMinutes: 0))->bufferMinutes);
	}//end testABufferOfZeroIsAllowed()
}//end class
