<?php

/**
 * Tests for TrainerStepTaskSync: which writes move a workplace trainer's
 * portal tasks (site-workplace-trainer-portal-design T5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Bpv\TrainerStepTasks;
use OCA\Learniq\Listener\TrainerStepTaskSync;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(TrainerStepTaskSync::class)]
final class TrainerStepTaskSyncTest extends TestCase {

	/**
	 * The syncs asked for, as [method, argument, former trainer].
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $calls = [];

	/**
	 * The listener over a recording step sync.
	 *
	 * @param bool $throws Whether the sync throws.
	 *
	 * @return TrainerStepTaskSync
	 */
	private function listener(bool $throws = false): TrainerStepTaskSync {
		$this->calls = [];
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolver::class);
		$resolver->method('guardSchemaSlug')->willReturnCallback(static fn (?object $entity): string => (string)$entity?->getSchema());
		$resolver->method('eventRegister')->willReturnCallback(static fn (ObjectTransitionedEvent $event): string => $event->getRegister());
		$resolver->method('eventSchema')->willReturnCallback(static fn (ObjectTransitionedEvent $event): string => $event->getSchema());

		$steps = $this->createMock(originalClassName: TrainerStepTasks::class);
		$record = function (string $method) use ($throws): \Closure {
			return function (string $id, string $former = '') use ($method, $throws): void {
				if ($throws === true) {
					throw new RuntimeException('store gone');
				}

				$this->calls[] = [$method, $id, $former];
			};
		};
		$steps->method('syncPlacement')->willReturnCallback($record('placement'));
		$steps->method('syncAgreement')->willReturnCallback($record('agreement'));
		$steps->method('syncTrainer')->willReturnCallback($record('trainer'));

		return new TrainerStepTaskSync(schemaResolver: $resolver, steps: $steps, logger: new NullLogger());
	}//end listener()

	/**
	 * A placement written with another trainer names the former one.
	 *
	 * @return void
	 */
	public function testAPlacementSyncsItselfAndNamesTheFormerTrainer(): void {
		$listener = $this->listener();
		$before = OrEntityFactory::make(['practicalTrainerId' => 'karin'], 'bpv-placement', 'learniq', 'p1');
		$after = OrEntityFactory::make(['practicalTrainerId' => 'joost'], 'bpv-placement', 'learniq', 'p1');

		$listener->handle(new ObjectUpdatedEvent($after, $before));
		$listener->handle(new ObjectCreatedEvent($after));

		self::assertSame(expected: [['placement', 'p1', 'karin'], ['placement', 'p1', '']], actual: $this->calls);
	}//end testAPlacementSyncsItselfAndNamesTheFormerTrainer()

	/**
	 * An assessment, an agreement, a signature and a transition each reach
	 * their placement's sync.
	 *
	 * @return void
	 */
	public function testWritesAboutAPlacementReachItsSync(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => 'p1'], 'werkproces-assessment', 'learniq', 'a1')));
		$listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => 'p1'], 'praktijkovereenkomst', 'learniq', 'k1')));
		$listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['subjectId' => 'k1'], 'pok-signature', 'learniq', 's1')));
		$listener->handle(new ObjectTransitionedEvent(
			object: OrEntityFactory::make(['bpvPlacementId' => 'p1'], 'werkproces-assessment', 'learniq', 'a1'),
			move: new TransitionMove(action: 'submit', from: 'draft', to: 'submitted'),
			scope: new RegisterSchemaRef(register: 'learniq', schema: 'werkproces-assessment')
		));
		$listener->handle(new ObjectTransitionedEvent(
			object: OrEntityFactory::make([], 'bpv-placement', 'elsewhere', 'p9'),
			move: new TransitionMove(action: 'activate', from: 'confirmed', to: 'active'),
			scope: new RegisterSchemaRef(register: 'elsewhere', schema: 'bpv-placement')
		));

		self::assertSame(
			expected: [['placement', 'p1', ''], ['agreement', 'k1', ''], ['agreement', 'k1', ''], ['placement', 'p1', '']],
			actual: $this->calls
		);
	}//end testWritesAboutAPlacementReachItsSync()

	/**
	 * A trainer is synced only when her portal account was just remembered.
	 *
	 * @return void
	 */
	public function testATrainerIsSyncedWhenHerAccountIsRemembered(): void {
		$listener = $this->listener();
		$without = OrEntityFactory::make(['givenName' => 'Karin'], 'praktijkopleider', 'learniq', 'karin');
		$with = OrEntityFactory::make(['givenName' => 'Karin', 'portalSubjectRef' => 'subject-karin'], 'praktijkopleider', 'learniq', 'karin');

		$listener->handle(new ObjectUpdatedEvent($with, $without));
		$listener->handle(new ObjectUpdatedEvent($with, $with));
		$listener->handle(new ObjectUpdatedEvent($without, $without));

		self::assertSame(expected: [['trainer', 'karin', '']], actual: $this->calls);
	}//end testATrainerIsSyncedWhenHerAccountIsRemembered()

	/**
	 * Other schemas and other events are left alone, and a failing sync never
	 * breaks the write.
	 *
	 * @return void
	 */
	public function testOtherWritesAndFailuresAreQuiet(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => 'p1'], 'bpv-visit', 'learniq', 'v1')));
		$listener->handle(new Event());
		self::assertSame(expected: [], actual: $this->calls);

		$failing = $this->listener(throws: true);
		$failing->handle(new ObjectCreatedEvent(OrEntityFactory::make([], 'bpv-placement', 'learniq', 'p1')));
		self::assertSame(expected: [], actual: $this->calls);
	}//end testOtherWritesAndFailuresAreQuiet()
}//end class
