<?php

/**
 * Unit tests for LessonRowFields.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\LessonRowFields;
use PHPUnit\Framework\TestCase;

/**
 * The state, date and roll-call link of a lesson row.
 */
class LessonRowFieldsTest extends TestCase {

	/**
	 * Only a lesson still to come that holds a test shows as a test.
	 *
	 * @return void
	 */
	public function testOnlyALaterLessonWithATestShowsAsATest(): void {
		$fields = new LessonRowFields();

		self::assertSame('test', $fields->withTest(state: 'later', test: 'SO spelling'));
		self::assertSame('later', $fields->withTest(state: 'later', test: ''));
		self::assertSame('open', $fields->withTest(state: 'open', test: 'SO spelling'));
		self::assertSame('cancelled', $fields->withTest(state: 'cancelled', test: 'SO spelling'));
	}//end testOnlyALaterLessonWithATestShowsAsATest()

	/**
	 * The date is read in her time zone, and is empty without a start.
	 *
	 * @return void
	 */
	public function testTheDateIsReadInHerTimeZone(): void {
		$fields = new LessonRowFields();
		$now    = new DateTimeImmutable('2026-12-28 08:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertSame('2026-12-28', $fields->dateOf(starts: new DateTimeImmutable('2026-12-27T23:30:00+00:00'), now: $now));
		self::assertSame('', $fields->dateOf(starts: null, now: $now));
	}//end testTheDateIsReadInHerTimeZone()

	/**
	 * Only an open lesson links to its roll call.
	 *
	 * @return void
	 */
	public function testOnlyAnOpenLessonLinksToItsRollCall(): void {
		$fields = new LessonRowFields();
		$query  = ['cohortId' => 'c-1', 'date' => '2026-12-28', 'sessionId' => 's-1'];

		self::assertSame('/attendance/roll-call?cohortId=c-1&date=2026-12-28&sessionId=s-1', $fields->fillPathOf(state: 'open', query: $query));
		self::assertSame('', $fields->fillPathOf(state: 'done', query: $query));
	}//end testOnlyAnOpenLessonLinksToItsRollCall()
}//end class
