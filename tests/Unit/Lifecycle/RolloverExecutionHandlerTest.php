<?php

/**
 * Learniq RolloverExecutionHandler unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Exception\RolloverInterruptedException;
use OCA\Learniq\Lifecycle\RolloverExecutionHandler;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Service\RolloverExecutionService;
use OCA\Learniq\Service\RolloverService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * What a failed rollover run writes onto its plan.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\RolloverExecutionHandler::class)]
#[UsesClass(\OCA\Learniq\Exception\RolloverInterruptedException::class)]
class RolloverExecutionHandlerTest extends TestCase {

	/**
	 * Run the handler for a plan reaching `executing` whose execution throws, and return the saved plans.
	 *
	 * @param Throwable|null      $failure  What execute() throws, or null when it succeeds.
	 * @param array<string, mixed> $progress What a successful execute() returns.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function savedPlansWhenExecutionThrows(?Throwable $failure, array $progress = []): array {
		$saved   = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$saved[] = $object;
				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$rollover = $this->createMock(RolloverService::class);
		$rollover->method('previewMatchesMappings')->willReturn(true);
		$execution = $this->createMock(RolloverExecutionService::class);
		if ($failure !== null) {
			$execution->method('execute')->willThrowException($failure);
		} else {
			$execution->method('execute')->willReturn($progress);
		}
		$schemas = $this->createMock(ListenerSchemaResolver::class);
		$schemas->method('eventRegister')->willReturn('learniq');
		$schemas->method('eventSchema')->willReturn('rollover-plan');

		$plan  = ['id' => 'plan-1', 'lifecycle' => 'executing', 'perMappingProgress' => ['c0' => 'done']];
		$event = new ObjectTransitionedEvent(object: OrEntityFactory::make($plan, 'rollover-plan'), move: new TransitionMove(action: 'execute', from: 'previewed', to: 'executing'), scope: new RegisterSchemaRef(register: 'learniq', schema: 'rollover-plan'), actor: new TransitionActor(userId: 'admin'));
		(new RolloverExecutionHandler($objects, $rollover, $execution, $this->createMock(LoggerInterface::class), $schemas))->handle($event);

		return $saved;
	}//end savedPlansWhenExecutionThrows()

	/**
	 * A run that stopped part-way fails the plan with the progress it had made.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-year-rollover/spec.md#scenario-resume-after-mid-run-failure
	 */
	public function testAnInterruptedRunRecordsItsProgressOnTheFailedPlan(): void {
		$saved = $this->savedPlansWhenExecutionThrows(
			new RolloverInterruptedException(progress: ['c0' => 'done', 'c1' => 'done'], cause: new RuntimeException('database gone'))
		);

		$this->assertCount(1, $saved);
		$this->assertSame('failed', $saved[0]['lifecycle']);
		$this->assertSame('database gone', $saved[0]['failureReason']);
		$this->assertSame(['c0' => 'done', 'c1' => 'done'], $saved[0]['perMappingProgress']);
	}//end testAnInterruptedRunRecordsItsProgressOnTheFailedPlan()

	/**
	 * Any other failure leaves the plan's progress as it was.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureKeepsThePlansProgress(): void {
		$saved = $this->savedPlansWhenExecutionThrows(new RuntimeException('boom'));

		$this->assertCount(1, $saved);
		$this->assertSame('failed', $saved[0]['lifecycle']);
		$this->assertSame('boom', $saved[0]['failureReason']);
		$this->assertSame(['c0' => 'done'], $saved[0]['perMappingProgress']);
	}//end testAnyOtherFailureKeepsThePlansProgress()

	/**
	 * A successful run completes the plan with the progress execute() returned.
	 *
	 * @return void
	 */
	public function testASuccessfulRunCompletesThePlan(): void {
		$saved = $this->savedPlansWhenExecutionThrows(null, ['c0' => 'done', 'c1' => 'done', 'c2' => 'done']);

		$this->assertCount(1, $saved);
		$this->assertSame('completed', $saved[0]['lifecycle']);
		$this->assertSame(['c0' => 'done', 'c1' => 'done', 'c2' => 'done'], $saved[0]['perMappingProgress']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $saved[0]['executedAt']);
		$this->assertArrayNotHasKey('failureReason', $saved[0]);
	}//end testASuccessfulRunCompletesThePlan()

	/**
	 * Any event other than a transition is ignored without touching the store or the schema resolver.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('saveObject');
		$schemas = $this->createMock(ListenerSchemaResolver::class);
		$schemas->expects($this->never())->method('eventRegister');

		(new RolloverExecutionHandler(
			$objects,
			$this->createMock(RolloverService::class),
			$this->createMock(RolloverExecutionService::class),
			$this->createMock(LoggerInterface::class),
			$schemas
		))->handle(new Event());
	}//end testOtherEventsAreIgnored()
}//end class
