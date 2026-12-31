<?php

/**
 * HourPlanActivitiesQueryEventTest
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Event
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
 * @spec exclude Test of an event contract, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Event;

use OCA\Learniq\Event\HourPlanActivitiesQueryEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The event asks an app for the activities of an academic year and is answered with a result or an error, never both.
 */
#[CoversClass(HourPlanActivitiesQueryEvent::class)]
final class HourPlanActivitiesQueryEventTest extends TestCase {

	/**
	 * A fresh event carries the question and is not handled.
	 *
	 * @return void
	 */
	public function testAFreshEventCarriesTheQuestionAndIsNotHandled(): void {
		$event = new HourPlanActivitiesQueryEvent(sourceApp: 'timetable', academicYear: '2026-2027');

		self::assertSame(expected: 'timetable', actual: $event->getSourceApp());
		self::assertSame(expected: '2026-2027', actual: $event->getAcademicYear());
		self::assertNull(actual: $event->getResult());
		self::assertNull(actual: $event->getError());
		self::assertFalse(condition: $event->isHandled());
	}//end testAFreshEventCarriesTheQuestionAndIsNotHandled()

	/**
	 * A result handles the event, and an empty result still counts as an answer.
	 *
	 * @return void
	 */
	public function testAResultHandlesTheEventEvenWhenEmpty(): void {
		$event = new HourPlanActivitiesQueryEvent(sourceApp: 'timetable', academicYear: '2026-2027');
		$event->setResult(result: []);

		self::assertSame(expected: [], actual: $event->getResult());
		self::assertTrue(condition: $event->isHandled());
	}//end testAResultHandlesTheEventEvenWhenEmpty()

	/**
	 * An error handles the event and has no result.
	 *
	 * @return void
	 */
	public function testAnErrorHandlesTheEventWithoutAResult(): void {
		$event = new HourPlanActivitiesQueryEvent(sourceApp: 'timetable', academicYear: '2026-2027');
		$event->setError(error: 'The timetable is not available.');

		self::assertSame(expected: 'The timetable is not available.', actual: $event->getError());
		self::assertNull(actual: $event->getResult());
		self::assertTrue(condition: $event->isHandled());
	}//end testAnErrorHandlesTheEventWithoutAResult()

	/**
	 * The last answer wins: a result clears an earlier error, and an error clears an earlier result.
	 *
	 * @return void
	 */
	public function testTheLastAnswerWins(): void {
		$event = new HourPlanActivitiesQueryEvent(sourceApp: 'timetable', academicYear: '2026-2027');
		$event->setError(error: 'Too early.');
		$event->setResult(result: [['id' => 'a-1']]);

		self::assertSame(expected: [['id' => 'a-1']], actual: $event->getResult());
		self::assertNull(actual: $event->getError());

		$event->setError(error: 'Gone again.');

		self::assertNull(actual: $event->getResult());
		self::assertSame(expected: 'Gone again.', actual: $event->getError());
	}//end testTheLastAnswerWins()
}//end class
