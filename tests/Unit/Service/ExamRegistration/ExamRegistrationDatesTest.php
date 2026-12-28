<?php

/**
 * Tests for ExamRegistrationDates.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\ExamRegistration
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
 * @spec openspec/specs/certification/spec.md#scenario-youssefs-birth-date
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\ExamRegistration;

use OCA\Learniq\Service\ExamRegistration\ExamRegistrationDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The days and moments of an exam registration list, in Dutch words.
 */
#[CoversClass(\OCA\Learniq\Service\ExamRegistration\ExamRegistrationDates::class)]
class ExamRegistrationDatesTest extends TestCase {

	/**
	 * The dates under test.
	 *
	 * @var ExamRegistrationDates
	 */
	private ExamRegistrationDates $dates;

	/**
	 * Fresh dates.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dates = new ExamRegistrationDates();
	}//end setUp()

	/**
	 * Told today reads the part of the day, in Amsterdam time.
	 *
	 * @return void
	 */
	public function testNoticeOfTodayNamesThePartOfTheDay(): void {
		$now = '2026-10-08T20:00:00+02:00';
		self::assertSame(
			expected: 'De werkgever kreeg vanochtend bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-08T11:59:00+02:00', now: $now)
		);
		self::assertSame(
			expected: 'De werkgever kreeg vanmiddag bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-08T12:00:00+02:00', now: $now)
		);
		self::assertSame(
			expected: 'De werkgever kreeg vanmiddag bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-08T17:59:00+02:00', now: $now)
		);
		self::assertSame(
			expected: 'De werkgever kreeg vanavond bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-08T18:00:00+02:00', now: $now)
		);
		// 08:30 UTC is 10:30 in Amsterdam.
		self::assertSame(
			expected: 'De werkgever kreeg vanochtend bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-08T08:30:00Z', now: $now)
		);
	}//end testNoticeOfTodayNamesThePartOfTheDay()

	/**
	 * Told yesterday reads gisteren; earlier reads the date.
	 *
	 * @return void
	 */
	public function testNoticeOfAnEarlierDay(): void {
		$now = '2026-10-08T09:00:00+02:00';
		self::assertSame(
			expected: 'De werkgever kreeg gisteren bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-07T23:00:00+02:00', now: $now)
		);
		self::assertSame(
			expected: 'De werkgever kreeg op 6 oktober bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-10-06T10:00:00+02:00', now: $now)
		);
		self::assertSame(
			expected: 'De werkgever kreeg op 1 januari bericht.',
			actual: $this->dates->notice(notifiedAt: '2026-01-01', now: $now)
		);
	}//end testNoticeOfAnEarlierDay()

	/**
	 * Not told, blank, or an unreadable moment gives no notice.
	 *
	 * @return void
	 */
	public function testNoNoticeWithoutTwoReadableMoments(): void {
		self::assertNull(actual: $this->dates->notice(notifiedAt: null, now: '2026-10-08T09:00:00+02:00'));
		self::assertNull(actual: $this->dates->notice(notifiedAt: '  ', now: '2026-10-08T09:00:00+02:00'));
		self::assertNull(actual: $this->dates->notice(notifiedAt: 'not a date', now: '2026-10-08T09:00:00+02:00'));
		self::assertNull(actual: $this->dates->notice(notifiedAt: '2026-10-08T09:00:00+02:00', now: 'garbage'));
	}//end testNoNoticeWithoutTwoReadableMoments()

	/**
	 * The closing sentence names the exam's weekday and the closing weekday and time.
	 *
	 * @return void
	 */
	public function testClosingSentenceNamesTheDaysAndTheTime(): void {
		self::assertSame(
			expected: 'De aanmelding voor het examen van donderdag sluit woensdag om 12.00 uur.',
			actual: $this->dates->closingSentence(examDate: '2026-10-08', closesAt: '2026-10-07T12:00:00+02:00')
		);
		self::assertSame(
			expected: 'De aanmelding voor het examen van maandag sluit zondag om 09.30 uur.',
			actual: $this->dates->closingSentence(examDate: '2026-10-12', closesAt: '2026-10-11T07:30:00Z')
		);
	}//end testClosingSentenceNamesTheDaysAndTheTime()

	/**
	 * Without an exam date the exam is unnamed; without a closing moment there is no sentence.
	 *
	 * @return void
	 */
	public function testClosingSentenceWithoutTheDates(): void {
		self::assertSame(
			expected: 'De aanmelding voor het examen sluit vrijdag om 17.00 uur.',
			actual: $this->dates->closingSentence(examDate: null, closesAt: '2026-10-09T17:00:00+02:00')
		);
		self::assertNull(actual: $this->dates->closingSentence(examDate: '2026-10-08', closesAt: null));
		self::assertNull(actual: $this->dates->closingSentence(examDate: '2026-10-08', closesAt: ''));
	}//end testClosingSentenceWithoutTheDates()

	/**
	 * The list is due from its closing moment on, and never without one.
	 *
	 * @return void
	 */
	public function testIsDueFromTheClosingMoment(): void {
		$closes = '2026-10-07T12:00:00+02:00';
		self::assertFalse(condition: $this->dates->isDue(closesAt: $closes, now: '2026-10-07T11:59:59+02:00'));
		self::assertTrue(condition: $this->dates->isDue(closesAt: $closes, now: '2026-10-07T12:00:00+02:00'));
		self::assertTrue(condition: $this->dates->isDue(closesAt: $closes, now: '2026-10-08T08:00:00+02:00'));
		self::assertFalse(condition: $this->dates->isDue(closesAt: null, now: '2026-10-08T08:00:00+02:00'));
		self::assertFalse(condition: $this->dates->isDue(closesAt: $closes, now: 'garbage'));
	}//end testIsDueFromTheClosingMoment()
}//end class
