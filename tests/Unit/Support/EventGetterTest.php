<?php

/**
 * EventGetterTest
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Support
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
 * @spec exclude Test of an event helper, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\EventGetter;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reads a value from an event by the name of its getter, and gives null for a getter the event does not have.
 */
#[CoversClass(EventGetter::class)]
final class EventGetterTest extends TestCase {

	/**
	 * An event with a getter gives that getter's value, whatever its type.
	 *
	 * @return void
	 */
	public function testAnExistingGetterGivesItsValue(): void {
		$event = new class () extends Event {
			/**
			 * The object the event is about.
			 *
			 * @return array<string,string>
			 */
			public function getObject(): array {
				return ['id' => 'o-1'];
			}//end getObject()
		};

		self::assertSame(expected: ['id' => 'o-1'], actual: (new EventGetter())->value(event: $event, getter: 'getObject'));
	}//end testAnExistingGetterGivesItsValue()

	/**
	 * A getter the event does not have gives null, and nothing is thrown.
	 *
	 * @return void
	 */
	public function testAMissingGetterGivesNull(): void {
		self::assertNull(actual: (new EventGetter())->value(event: new Event(), getter: 'getObject'));
	}//end testAMissingGetterGivesNull()

	/**
	 * A getter that returns null gives null, the same as a missing one.
	 *
	 * @return void
	 */
	public function testAGetterThatReturnsNullGivesNull(): void {
		$event = new class () extends Event {
			/**
			 * Nothing.
			 *
			 * @return null
			 */
			public function getNothing(): mixed {
				return null;
			}//end getNothing()
		};

		self::assertNull(actual: (new EventGetter())->value(event: $event, getter: 'getNothing'));
	}//end testAGetterThatReturnsNullGivesNull()
}//end class
