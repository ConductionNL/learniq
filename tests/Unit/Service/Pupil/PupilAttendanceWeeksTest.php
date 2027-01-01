<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Service\Pupil\PupilAttendanceWeeks;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * A pupil's attendance this school year per week (board vaartveld/LqDetail "Aanwezigheid dit schooljaar").
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
 */
class PupilAttendanceWeeksTest extends TestCase {

	/**
	 * Words that fill their placeholders, in English, for a Dutch locale.
	 *
	 * @return IL10N
	 */
	private function words(): IL10N {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $other, int $count): string {
				$form = $other;
				if ($count === 1) {
					$form = $one;
				}

				return str_replace('%n', (string)$count, $form);
			}
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		return $l10n;
	}//end words()

	/**
	 * A register record.
	 *
	 * @param string      $status   The status.
	 * @param string      $markedAt When it was marked.
	 * @param string|null $reason   The reason, or null.
	 *
	 * @return array<string, mixed>
	 */
	private static function record(string $status, string $markedAt, ?string $reason=null): array {
		return ['learnerId' => 'vo-leerling-121', 'status' => $status, 'markedAt' => $markedAt, 'reason' => $reason];
	}//end record()

	/**
	 * The grid of a school year up to today, in the test words and the school's zone.
	 *
	 * @param string $firstDay The school year's first day.
	 * @param string $today    Today.
	 *
	 * @return PupilAttendanceWeeks
	 */
	private function grid(string $firstDay, string $today): PupilAttendanceWeeks {
		return new PupilAttendanceWeeks(l10n: $this->words(), zone: new DateTimeZone('Europe/Amsterdam'), firstDay: $firstDay, today: $today);
	}//end grid()

	/**
	 * The answer for Fenna, in week 41 of a school year that started on Monday 31 August.
	 *
	 * @return array<string, mixed>
	 */
	private function fenna(): array {
		return $this->grid(firstDay: '2026-08-31', today: '2026-10-05')->weeksOf(
			records: [
				self::record(status: 'late', markedAt: '2026-09-08T08:40:00+02:00', reason: 'Te laat in het eerste uur'),
				self::record(status: 'late', markedAt: '2026-10-05T08:35:00+02:00', reason: 'Te laat in het eerste uur'),
				self::record(status: 'absent-excused', markedAt: '2026-09-16T08:30:00+02:00', reason: 'Ziek gemeld door vader'),
				self::record(status: 'absent-excused', markedAt: '2026-09-16T10:30:00+02:00', reason: 'Ziek gemeld door vader'),
				self::record(status: 'present', markedAt: '2026-09-17T08:30:00+02:00'),
				self::record(status: 'late', markedAt: '2025-10-01T08:35:00+02:00', reason: 'Vorig schooljaar'),
				self::record(status: 'late', markedAt: '2026-10-07T08:35:00+02:00', reason: 'Morgen'),
			]
		);
	}//end fenna()

	/**
	 * A row per week from the first school week to this one, a column per weekday.
	 *
	 * @return void
	 * @spec   openspec/specs/pupil-dossier/spec.md#scenario-fennas-autumn
	 */
	public function testWeeksAndWeekdays(): void {
		$answer = $this->fenna();

		self::assertSame(expected: ['mon', 'tue', 'wed', 'thu', 'fri'], actual: array_column($answer['columns'], 'key'));
		self::assertSame(expected: ['ma', 'di', 'wo', 'do', 'vr'], actual: array_column($answer['columns'], 'label'));
		self::assertSame(
			expected: ['Week 36', 'Week 37', 'Week 38', 'Week 39', 'Week 40', 'Week 41'],
			actual: array_column($answer['rows'], 'label')
		);
	}//end testWeeksAndWeekdays()

	/**
	 * A marked day carries the mark, tone and label; today is outlined and the days to come are blank.
	 *
	 * @return void
	 */
	public function testMarkedDaysTodayAndDaysToCome(): void {
		$rows = $this->fenna()['rows'];

		self::assertSame(
			expected: ['state' => 'past', 'mark' => 'Mark: late', 'tone' => 'warning', 'label' => 'Late: Te laat in het eerste uur'],
			actual: $rows[1]['cells']['tue']
		);
		self::assertSame(
			expected: [
				'state' => 'past',
				'mark'  => 'Mark: absent with permission',
				'tone'  => 'info',
				'label' => 'Absent with permission: Ziek gemeld door vader',
			],
			actual: $rows[2]['cells']['wed']
		);
		self::assertSame(expected: ['state' => 'past'], actual: $rows[2]['cells']['thu']);
		self::assertSame(expected: 'today', actual: $rows[5]['cells']['mon']['state']);
		self::assertSame(expected: 'Mark: late', actual: $rows[5]['cells']['mon']['mark']);
		self::assertSame(expected: ['state' => 'future'], actual: $rows[5]['cells']['wed']);
	}//end testMarkedDaysTodayAndDaysToCome()

	/**
	 * The legend counts days absent and times late this school year, and says she was never absent without permission.
	 *
	 * @return void
	 */
	public function testLegendAndNote(): void {
		$answer = $this->fenna();

		self::assertSame(
			expected: [
				['mark' => 'Mark: absent with permission', 'tone' => 'info', 'text' => '1 day absent with permission: Ziek gemeld door vader'],
				['mark' => 'Mark: late', 'tone' => 'warning', 'text' => 'Late 2 times: Te laat in het eerste uur'],
			],
			actual: $answer['legend']
		);
		self::assertSame(expected: 'No hours absent without permission', actual: $answer['note']);
	}//end testLegendAndNote()

	/**
	 * Absence without permission outranks a late mark the same day, and drops the note.
	 *
	 * @return void
	 */
	public function testUnexcusedOutranksLate(): void {
		$answer = $this->grid(firstDay: '2026-08-31', today: '2026-09-02')->weeksOf(
			records: [
				self::record(status: 'late', markedAt: '2026-09-01T08:35:00+02:00'),
				self::record(status: 'absent-unexcused', markedAt: '2026-09-01T11:00:00+02:00'),
			]
		);

		self::assertSame(expected: 'error', actual: $answer['rows'][0]['cells']['tue']['tone']);
		self::assertSame(expected: 'Absent without permission', actual: $answer['rows'][0]['cells']['tue']['label']);
		self::assertSame(expected: '', actual: $answer['note']);
		self::assertSame(expected: '1 day absent without permission', actual: $answer['legend'][0]['text']);
	}//end testUnexcusedOutranksLate()

	/**
	 * At most the latest weeks show, and a day before the school year is blank.
	 *
	 * @return void
	 */
	public function testAtMostTheLatestWeeks(): void {
		$answer = $this->grid(firstDay: '2026-08-19', today: '2027-03-03')->weeksOf(records: []);
		self::assertCount(expectedCount: PupilAttendanceWeeks::MAX_WEEKS, haystack: $answer['rows']);
		self::assertSame(expected: 'Week 9', actual: end($answer['rows'])['label']);

		$first = $this->grid(firstDay: '2026-08-19', today: '2026-08-20')->weeksOf(records: []);
		self::assertSame(expected: ['state' => 'future'], actual: $first['rows'][0]['cells']['tue']);
		self::assertSame(expected: ['state' => 'past'], actual: $first['rows'][0]['cells']['wed']);
		self::assertSame(expected: [], actual: $first['legend']);
	}//end testAtMostTheLatestWeeks()

	/**
	 * A school year that starts after today, or a day that is not Y-m-d, gives an empty grid.
	 *
	 * @return void
	 */
	public function testNoGridForAYearNotYetStartedOrAMalformedDay(): void {
		$empty   = ['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''];
		$records = [self::record(status: 'late', markedAt: '2026-09-08T08:40:00+02:00')];

		self::assertSame(expected: $empty, actual: $this->grid(firstDay: '2026-10-06', today: '2026-10-05')->weeksOf(records: $records));
		self::assertSame(expected: $empty, actual: $this->grid(firstDay: '31-08-2026', today: '2026-10-05')->weeksOf(records: $records));
		self::assertSame(expected: $empty, actual: $this->grid(firstDay: '2026-08-31', today: '')->weeksOf(records: $records));
		self::assertNotSame(expected: $empty, actual: $this->grid(firstDay: '2026-10-05', today: '2026-10-05')->weeksOf(records: $records));
	}//end testNoGridForAYearNotYetStartedOrAMalformedDay()
}//end class
