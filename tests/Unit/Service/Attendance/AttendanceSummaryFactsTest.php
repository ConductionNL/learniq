<?php

/**
 * AttendanceSummaryFacts unit tests: the values an attendance summary row carries.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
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

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\AttendanceSummaryFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Mentor, teachers, text and moments of a summary row.
 *
 * @spec openspec/specs/attendance/spec.md
 */
#[CoversClass(AttendanceSummaryFacts::class)]
class AttendanceSummaryFactsTest extends TestCase {

	/**
	 * A mentor read now wins; a failed lookup keeps the stored one; a new row gets nobody.
	 *
	 * @return void
	 */
	public function testRowMentor(): void {
		$facts = new AttendanceSummaryFacts();

		self::assertSame('anna', $facts->rowMentor(mentor: 'anna', row: ['mentorId' => 'bram']));
		self::assertNull($facts->rowMentor(mentor: null, row: ['mentorId' => 'bram']));
		self::assertSame('bram', $facts->rowMentor(mentor: false, row: ['mentorId' => 'bram']));
		self::assertNull($facts->rowMentor(mentor: false, row: null));
		self::assertNull($facts->rowMentor(mentor: false, row: ['mentorId' => '']));
	}//end testRowMentor()

	/**
	 * Stored teachers are the non-empty strings; a new row has none.
	 *
	 * @return void
	 */
	public function testStoredTeachers(): void {
		$facts = new AttendanceSummaryFacts();

		self::assertSame([], $facts->storedTeachers(row: null));
		self::assertSame([], $facts->storedTeachers(row: []));
		self::assertSame(['anna', 'bram'], $facts->storedTeachers(row: ['teacherIds' => ['anna', '', 7, null, 'bram']]));
	}//end testStoredTeachers()

	/**
	 * The first non-empty text of a field across rows, else null.
	 *
	 * @return void
	 */
	public function testFirstText(): void {
		$facts = new AttendanceSummaryFacts();
		$rows  = [['name' => ''], ['name' => 3], ['other' => 'x'], ['name' => 'Klas 2B'], ['name' => 'later']];

		self::assertSame('Klas 2B', $facts->firstText(rows: $rows, field: 'name'));
		self::assertNull($facts->firstText(rows: $rows, field: 'missing'));
		self::assertNull($facts->firstText(rows: [], field: 'name'));
	}//end testFirstText()

	/**
	 * Text is a non-empty string, anything else is null.
	 *
	 * @return void
	 */
	public function testText(): void {
		$facts = new AttendanceSummaryFacts();

		self::assertSame('a', $facts->text(value: 'a'));
		self::assertNull($facts->text(value: ''));
		self::assertNull($facts->text(value: null));
		self::assertNull($facts->text(value: 12));
	}//end testText()

	/**
	 * A day is read in the server's time zone; a moment is UTC ATOM.
	 *
	 * @return void
	 */
	public function testDayAndMoment(): void {
		$facts = new AttendanceSummaryFacts();
		$zone  = date_default_timezone_get();
		date_default_timezone_set('Europe/Amsterdam');
		try {
			// 2026-03-01T23:30:00Z is already 2 March in Amsterdam.
			self::assertSame('2026-03-02', $facts->day(timestamp: 1772407800));
			self::assertSame('2026-03-01T23:30:00+00:00', $facts->moment(timestamp: 1772407800));
		} finally {
			date_default_timezone_set($zone);
		}
	}//end testDayAndMoment()
}//end class
