<?php

/**
 * Whether an event is one Learniq schema's move into one lifecycle state.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Support;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\Support\ObjectTransition;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ObjectTransition::matches().
 */
#[CoversClass(ObjectTransition::class)]
class ObjectTransitionTest extends TestCase {

	/**
	 * A resolver that answers the given register and schema slugs.
	 *
	 * @param string $register The register slug it answers.
	 * @param string $schema   The schema slug it answers.
	 *
	 * @return ListenerSchemaResolverInterface
	 */
	private function resolver(string $register, string $schema): ListenerSchemaResolverInterface {
		$schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->method('eventRegister')->willReturn($register);
		$schemas->method('eventSchema')->willReturn($schema);
		return $schemas;
	}//end resolver()

	/**
	 * A transition event into the given state.
	 *
	 * @param string $to The state the object moves into.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function event(string $to): ObjectTransitionedEvent {
		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getTo')->willReturn($to);
		return $event;
	}//end event()

	/**
	 * The learniq register, the schema and the state all match.
	 *
	 * @return void
	 */
	public function testTheSameSchemaIntoTheSameStateMatches(): void {
		$transition = new ObjectTransition(schema: 'portfolio', to: 'graded');

		$this->assertTrue($transition->matches(event: $this->event('graded'), schemas: $this->resolver('learniq', 'portfolio')));
	}//end testTheSameSchemaIntoTheSameStateMatches()

	/**
	 * Each part that differs makes it no match.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function mismatches(): array {
		return [
			'another register' => ['openregister', 'portfolio', 'graded'],
			'another schema'   => ['learniq', 'werkproces-assessment', 'graded'],
			'another state'    => ['learniq', 'portfolio', 'submitted'],
		];
	}//end mismatches()

	/**
	 * Another register, schema or state is no match.
	 *
	 * @param string $register The event's register slug.
	 * @param string $schema   The event's schema slug.
	 * @param string $to       The event's target state.
	 *
	 * @return void
	 */
	#[DataProvider('mismatches')]
	public function testADifferentPartIsNoMatch(string $register, string $schema, string $to): void {
		$transition = new ObjectTransition(schema: 'portfolio', to: 'graded');

		$this->assertFalse($transition->matches(event: $this->event($to), schemas: $this->resolver($register, $schema)));
	}//end testADifferentPartIsNoMatch()

	/**
	 * An event that is not a transition is no match, and the resolver is not asked.
	 *
	 * @return void
	 */
	public function testAnotherEventIsNoMatch(): void {
		$schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->expects($this->never())->method('eventRegister');

		$transition = new ObjectTransition(schema: 'portfolio', to: 'graded');

		$this->assertFalse($transition->matches(event: new Event(), schemas: $schemas));
	}//end testAnotherEventIsNoMatch()
}//end class
