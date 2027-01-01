<?php

/**
 * BpvPlacementPhaseStamp unit tests: the phase a placement is stamped with, and a coordinator's move.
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

use DateTimeImmutable;
use OCA\Learniq\Bpv\PlacementPhase;
use OCA\Learniq\Bpv\PlacementVisits;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\BpvPlacementPhaseStamp;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A placement's phase follows its facts; a move holds only while those facts stay as they were.
 *
 * @spec openspec/specs/bpv/spec.md#requirement-a-placement-has-a-phase-that-follows-its-facts-and-says-when-it-is-late
 */
#[CoversClass(BpvPlacementPhaseStamp::class)]
#[UsesClass(PlacementPhase::class)]
class BpvPlacementPhaseStampTest extends TestCase {

	private ListenerSchemaResolverInterface&MockObject $schemas;

	private BpvPlacementPhaseStamp $stamp;

	protected function setUp(): void {
		$this->schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$time          = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-06-15 10:00:00'))->getTimestamp());
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('coordinator');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$visits      = (new \ReflectionClass(PlacementVisits::class))->newInstanceWithoutConstructor();
		$this->stamp = new BpvPlacementPhaseStamp($this->schemas, $visits, $time, $session);
	}//end setUp()

	public function testPlacementWithoutACompanyIsSearching(): void {
		$stamp = $this->stamp->stamp(['lifecycle' => 'active', 'periodFrom' => '2026-09-01'], [], []);

		$this->assertSame('searching', $stamp['phase']);
		$this->assertSame('2026-09-01', $stamp['phaseDueAt']);
		$this->assertNull($stamp['phaseOverride']);
		$this->assertSame([], $stamp['phaseMoves']);
	}//end testPlacementWithoutACompanyIsSearching()

	public function testActivePlacementWithACompanyIsRunning(): void {
		$stamp = $this->stamp->stamp(['trainingCompanyName' => 'Acme', 'lifecycle' => 'active', 'periodTo' => '2026-12-01'], [], []);

		$this->assertSame('running', $stamp['phase']);
	}//end testActivePlacementWithACompanyIsRunning()

	public function testANewMoveIsStampedWithTheServersWhoAndWhenAndHoldsForTheFacts(): void {
		$placement = ['trainingCompanyName' => 'Acme', 'lifecycle' => 'active', 'periodTo' => '2026-12-01'];
		$placement['phaseOverride'] = ['phase' => 'assessment', 'movedBy' => 'someone else', 'movedAt' => 'then'];

		$stamp = $this->stamp->stamp($placement, [], ['phaseOverride' => $placement['phaseOverride']]);

		$this->assertSame('assessment', $stamp['phase']);
		$this->assertSame('coordinator', $stamp['phaseOverride']['movedBy']);
		$this->assertNotSame('then', $stamp['phaseOverride']['movedAt']);
		$this->assertNotEmpty($stamp['phaseOverride']['factsKey']);
		$this->assertCount(1, $stamp['phaseMoves']);
		$this->assertSame('running', $stamp['phaseMoves'][0]['from']);
		$this->assertArrayNotHasKey('factsKey', $stamp['phaseMoves'][0]);
	}//end testANewMoveIsStampedWithTheServersWhoAndWhenAndHoldsForTheFacts()

	public function testAMoveLapsesWhenTheFactsChange(): void {
		$placement                  = ['trainingCompanyName' => 'Acme', 'lifecycle' => 'active', 'periodTo' => '2026-12-01'];
		$placement['phaseOverride'] = ['phase' => 'assessment', 'factsKey' => 'facts-of-an-earlier-day'];

		$stamp = $this->stamp->stamp($placement, [], []);

		$this->assertSame('running', $stamp['phase'], 'the derived phase wins again');
		$this->assertNull($stamp['phaseOverride']);
	}//end testAMoveLapsesWhenTheFactsChange()

	public function testAnUnknownPhaseInAMoveIsIgnored(): void {
		$placement = ['trainingCompanyName' => 'Acme', 'lifecycle' => 'active', 'phaseOverride' => ['phase' => 'sailing']];

		$stamp = $this->stamp->stamp($placement, [], ['phaseOverride' => $placement['phaseOverride']]);

		$this->assertSame('running', $stamp['phase']);
		$this->assertSame([], $stamp['phaseMoves']);
	}//end testAnUnknownPhaseInAMoveIsIgnored()

	public function testOtherEventsAndOtherSchemasAreIgnored(): void {
		$this->schemas->method('guardSchemaSlug')->willReturn('lesson');

		$this->stamp->handle(new Event());
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['x' => 1], 'lesson'));
		$this->stamp->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testOtherEventsAndOtherSchemasAreIgnored()
}//end class
