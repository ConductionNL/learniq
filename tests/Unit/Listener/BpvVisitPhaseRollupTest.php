<?php

/**
 * BpvVisitPhaseRollup unit tests: saving a visit re-saves its placement so the phase follows.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\BpvVisitPhaseRollup;
use OCA\Learniq\Support\SerialisedRow;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A visit save re-saves its placement without the stamped phase fields; nothing else does.
 *
 * @spec openspec/specs/bpv/spec.md#requirement-a-placement-has-a-phase-that-follows-its-facts-and-says-when-it-is-late
 */
#[CoversClass(BpvVisitPhaseRollup::class)]
#[UsesClass(SerialisedRow::class)]
class BpvVisitPhaseRollupTest extends TestCase {

	private ListenerSchemaResolverInterface&MockObject $schemas;

	private ObjectService&MockObject $objects;

	private LoggerInterface&MockObject $logger;

	private BpvVisitPhaseRollup $listener;

	protected function setUp(): void {
		$this->schemas  = $this->createMock(ListenerSchemaResolverInterface::class);
		$this->objects  = $this->createMock(ObjectService::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->listener = new BpvVisitPhaseRollup($this->schemas, $this->objects, $this->logger);
	}//end setUp()

	public function testUpdatedVisitResavesItsPlacementWithoutTheStampedFields(): void {
		$this->schemas->method('guardSchemaSlug')->willReturn('bpv-visit');
		$this->objects->expects($this->once())->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->assertSame(['p-1'], $config['ids']);
				$this->assertSame('bpv-placement', $config['filters']['schema']);
				return [OrEntityFactory::make(['company' => 'Acme', 'phase' => 'running', 'phaseDueAt' => '2026-01-01', 'lateLabel' => 'late'], 'bpv-placement', 'learniq', 'p-1')];
			}
		);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) {
				$this->assertSame('Acme', $object['company']);
				foreach (['phase', 'phaseDueAt', 'lateLabel', '@self', 'id'] as $stamped) {
					$this->assertArrayNotHasKey($stamped, $object);
				}
				$this->assertSame('p-1', $options->uuid);
				$this->assertSame('bpv-placement', $options->target->schema);
				return OrEntityFactory::make($object, 'bpv-placement');
			}
		);
		$visit = OrEntityFactory::make(['bpvPlacementId' => ' p-1 '], 'bpv-visit', 'learniq', 'v-1');

		$this->listener->handle(new ObjectUpdatedEvent($visit, $visit));
	}//end testUpdatedVisitResavesItsPlacementWithoutTheStampedFields()

	public function testCreatedVisitResavesItsPlacementToo(): void {
		$this->schemas->method('guardSchemaSlug')->willReturn('bpv-visit');
		$this->objects->expects($this->once())->method('findAll')->willReturn([]);
		$this->objects->expects($this->never())->method('saveObject');

		$this->listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => 'p-1'], 'bpv-visit')));
	}//end testCreatedVisitResavesItsPlacementToo()

	public function testOtherSchemasBlankPlacementsAndOtherEventsAreIgnored(): void {
		$this->objects->expects($this->never())->method('findAll');
		$this->schemas->method('guardSchemaSlug')->willReturnOnConsecutiveCalls('bpv-placement', 'bpv-visit');

		$this->listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => 'p-1'], 'bpv-placement')));
		$this->listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => '  '], 'bpv-visit')));
		$this->listener->handle(new Event());
	}//end testOtherSchemasBlankPlacementsAndOtherEventsAreIgnored()

	public function testFailureIsLoggedAndNeverBreaksTheVisitSave(): void {
		$this->schemas->method('guardSchemaSlug')->willReturn('bpv-visit');
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->anything(), ['id' => 'p-1', 'msg' => 'db down']);

		$this->listener->handle(new ObjectCreatedEvent(OrEntityFactory::make(['bpvPlacementId' => 'p-1'], 'bpv-visit')));
	}//end testFailureIsLoggedAndNeverBreaksTheVisitSave()
}//end class
