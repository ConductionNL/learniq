<?php

/**
 * Learniq regulation assignment handler tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\RegulationAssignmentServiceInterface;
use OCA\Learniq\Listener\RegulationAssignmentHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A regulation that reaches `published` in learniq is assigned; nothing else is.
 */
#[CoversClass(\OCA\Learniq\Listener\RegulationAssignmentHandler::class)]
class RegulationAssignmentHandlerTest extends TestCase {

	/**
	 * Run the handler on one transition and answer how often it assigned, and with what.
	 *
	 * @param string $register The register slug the resolver answers.
	 * @param string $schema   The schema slug the resolver answers.
	 * @param string $to       The state the object moved to.
	 *
	 * @return list<array<string, mixed>> The regulations it assigned.
	 */
	private function assigned(string $register, string $schema, string $to): array {
		$assigned   = [];
		$assignment = $this->createMock(RegulationAssignmentServiceInterface::class);
		$assignment->method('assign')->willReturnCallback(
			static function (array $regulation) use (&$assigned) {
				$assigned[] = $regulation;
				return [];
			}
		);
		$schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->method('eventRegister')->willReturn($register);
		$schemas->method('eventSchema')->willReturn($schema);

		$entity = OrEntityFactory::make(['id' => 'reg-1', 'title' => 'Fire safety'], 'regulation');
		$event  = new ObjectTransitionedEvent(
			object: $entity,
			move: new TransitionMove(action: 'publish', from: 'draft', to: $to),
			scope: new RegisterSchemaRef(register: '7', schema: '12'),
			actor: new TransitionActor(userId: 'alice')
		);

		(new RegulationAssignmentHandler(assignment: $assignment, schemas: $schemas))->handle($event);

		return $assigned;
	}//end assigned()

	/**
	 * A published learniq regulation is handed to the assignment service as its data.
	 *
	 * @return void
	 */
	public function testAPublishedRegulationIsAssigned(): void {
		$assigned = $this->assigned(register: 'learniq', schema: 'regulation', to: 'published');

		$this->assertCount(1, $assigned);
		$this->assertSame('reg-1', $assigned[0]['id'] ?? null);
		$this->assertSame('Fire safety', $assigned[0]['title'] ?? null);
	}//end testAPublishedRegulationIsAssigned()

	/**
	 * Transitions that must not assign.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function ignored(): array {
		return [
			'another state'    => ['learniq', 'regulation', 'archived'],
			'another schema'   => ['learniq', 'course', 'published'],
			'another register' => ['dossiq', 'regulation', 'published'],
		];
	}//end ignored()

	/**
	 * Another state, schema or register assigns nothing.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 * @param string $to       The state moved to.
	 *
	 * @return void
	 */
	#[DataProvider('ignored')]
	public function testOtherTransitionsAssignNothing(string $register, string $schema, string $to): void {
		$this->assertSame([], $this->assigned(register: $register, schema: $schema, to: $to));
	}//end testOtherTransitionsAssignNothing()

	/**
	 * Any other event is ignored without asking the resolver.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$assignment = $this->createMock(RegulationAssignmentServiceInterface::class);
		$assignment->expects($this->never())->method('assign');
		$schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->expects($this->never())->method('eventRegister');

		(new RegulationAssignmentHandler(assignment: $assignment, schemas: $schemas))->handle(new Event());
	}//end testAnotherEventIsIgnored()
}//end class
