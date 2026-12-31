<?php

/**
 * HourPlanActivitiesQueryListener unit tests: answering another app's query for a year's hour-plan activities.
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

use OCA\Learniq\Event\HourPlanActivitiesQueryEvent;
use OCA\Learniq\Kernel\Contracts\HourPlanActivityServiceInterface;
use OCA\Learniq\Listener\HourPlanActivitiesQueryListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A valid school year gets its activities, a malformed one gets an error, a handled query is left alone.
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-learniq-lists-the-teaching-activities-a-school-year-needs
 */
#[CoversClass(HourPlanActivitiesQueryListener::class)]
#[UsesClass(HourPlanActivitiesQueryEvent::class)]
class HourPlanActivitiesQueryListenerTest extends TestCase {

	private HourPlanActivityServiceInterface&MockObject $activities;

	private HourPlanActivitiesQueryListener $listener;

	protected function setUp(): void {
		$this->activities = $this->createMock(HourPlanActivityServiceInterface::class);
		$this->listener   = new HourPlanActivitiesQueryListener($this->activities);
	}//end setUp()

	public function testValidYearIsAnsweredWithItsActivities(): void {
		$this->activities->method('intakeYearOf')->with('2026-2027', 1)->willReturn('2026');
		$this->activities->expects($this->once())->method('forYear')->with('2026-2027')->willReturn([['id' => 'a1']]);
		$event = new HourPlanActivitiesQueryEvent('portaliq', '2026-2027');

		$this->listener->handle($event);

		$this->assertSame([['id' => 'a1']], $event->getResult());
		$this->assertNull($event->getError());
	}//end testValidYearIsAnsweredWithItsActivities()

	public function testMalformedYearIsAnsweredWithAnErrorAndReadsNothing(): void {
		$this->activities->method('intakeYearOf')->willReturn(null);
		$this->activities->expects($this->never())->method('forYear');
		$event = new HourPlanActivitiesQueryEvent('portaliq', 'next year');

		$this->listener->handle($event);

		$this->assertNull($event->getResult());
		$this->assertSame('The school year must read like 2026-2027.', $event->getError());
	}//end testMalformedYearIsAnsweredWithAnErrorAndReadsNothing()

	public function testAlreadyHandledQueryAndOtherEventsAreLeftAlone(): void {
		$this->activities->expects($this->never())->method('intakeYearOf');
		$this->activities->expects($this->never())->method('forYear');
		$handled = new HourPlanActivitiesQueryEvent('portaliq', '2026-2027');
		$handled->setResult([['id' => 'first']]);

		$this->listener->handle($handled);
		$this->listener->handle(new Event());

		$this->assertSame([['id' => 'first']], $handled->getResult());
	}//end testAlreadyHandledQueryAndOtherEventsAreLeftAlone()
}//end class
