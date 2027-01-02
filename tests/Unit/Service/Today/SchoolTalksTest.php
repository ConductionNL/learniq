<?php

/**
 * Unit tests for SchoolTalks: the mentor talks over the school on a head's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\SchoolTalks;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
 */
class SchoolTalksTest extends TestCase {

	/**
	 * An IL10N that speaks Dutch.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				$text = str_replace(
					['%1$s and %2$s', 'On %s.', 'Choosing is possible until %s.'],
					['%1$s en %2$s', 'Op %s.', 'Kiezen kan tot en met %s.'],
					$text
				);
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%'.($index + 1).'$s', (string)$value, $text);
				}

				return str_replace('%s', (string)($parameters[0] ?? ''), $text);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count): string {
				$form = 'van %n gesprekken gepland';
				if ($count === 1) {
					$form = 'van %n gesprek gepland';
				}

				return str_replace('%n', (string)$count, $form);
			}
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		return $l10n;
	}//end l10n()

	/**
	 * A group with its cohort and pupils.
	 *
	 * @param string       $cohort Its cohort id.
	 * @param list<string> $pupils Its pupils.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(string $cohort, array $pupils): array {
		return ['cohort' => ['id' => $cohort, 'learnerIds' => $pupils]];
	}//end group()

	/**
	 * A slot.
	 *
	 * @param string      $round  Its round.
	 * @param string      $starts Its start.
	 * @param string      $state  Its lifecycle.
	 * @param string|null $pupil  Who chose it.
	 *
	 * @return array<string, mixed>
	 */
	private static function slot(string $round, string $starts, string $state, ?string $pupil=null): array {
		return ['conferenceRoundId' => $round, 'startsAt' => $starts, 'lifecycle' => $state, 'learnerId' => $pupil];
	}//end slot()

	/**
	 * Now: Monday 5 October 2026, 08:00 in Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05T08:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end now()

	/**
	 * The rounds: one open for booking until Friday 9 October for H4 and H5, a draft one for V4.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rounds(): array {
		return [
			['id' => 'r1', 'cohortIds' => ['h4', 'h5'], 'lifecycle' => 'booking-open', 'bookingClosesAt' => '2026-10-09T23:59:00+02:00'],
			['id' => 'r2', 'cohortIds' => ['v4'], 'lifecycle' => 'draft', 'bookingClosesAt' => '2026-10-09T23:59:00+02:00'],
		];
	}//end rounds()

	/**
	 * Counts the invited pupils with a chosen time, names the days and the deadline.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 * @spec openspec/specs/dashboard/spec.md#scenario-the-teamleider-sees-how-far-the-talks-are-planned
	 */
	public function testCountsTheInvitedPupilsWithATime(): void {
		$groups = [
			self::group(cohort: 'h4', pupils: ['a', 'b', 'c']),
			self::group(cohort: 'h5', pupils: ['d', 'e']),
			self::group(cohort: 'v4', pupils: ['f']),
		];
		$slots  = [
			self::slot(round: 'r1', starts: '2026-10-13T16:10:00+02:00', state: 'booked', pupil: 'a'),
			self::slot(round: 'r1', starts: '2026-10-13T16:30:00+02:00', state: 'confirmed', pupil: 'd'),
			self::slot(round: 'r1', starts: '2026-10-15T18:30:00+02:00', state: 'free'),
			// Declined: no time, and its day does not count.
			self::slot(round: 'r1', starts: '2026-10-16T18:30:00+02:00', state: 'declined', pupil: 'b'),
			// A draft round's pupil and a slot of the past do not count.
			self::slot(round: 'r2', starts: '2026-10-14T18:30:00+02:00', state: 'booked', pupil: 'f'),
			self::slot(round: 'r1', starts: '2026-10-01T18:30:00+02:00', state: 'booked', pupil: 'c'),
		];

		$card = (new SchoolTalks(l10n: $this->l10n()))->card(groups: $groups, rounds: self::rounds(), slots: $slots, now: self::now());

		self::assertSame(expected: 2, actual: $card['planned']);
		self::assertSame(expected: 5, actual: $card['total']);
		self::assertSame(expected: '13 en 15 oktober', actual: $card['days']);
		self::assertSame(expected: 'Op 13 en 15 oktober. Kiezen kan tot en met vrijdag 9 oktober.', actual: $card['closing']);
		self::assertSame(
			expected: [['id' => 'school-talks', 'count' => '2', 'line' => 'van 5 gesprekken gepland', 'planned' => 2, 'total' => 5]],
			actual: $card['rows']
		);
	}//end testCountsTheInvitedPupilsWithATime()

	/**
	 * Days in two months each carry their month; no deadline once everybody chose or booking closed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 */
	public function testDaysOverTwoMonthsAndNoDeadlineWhenAllChose(): void {
		$groups = [self::group(cohort: 'h4', pupils: ['a'])];
		$rounds = [['id' => 'r1', 'cohortIds' => ['h4'], 'lifecycle' => 'booking-open', 'bookingClosesAt' => '2026-10-09T23:59:00+02:00']];
		$slots  = [
			self::slot(round: 'r1', starts: '2026-10-29T16:10:00+01:00', state: 'booked', pupil: 'a'),
			self::slot(round: 'r1', starts: '2026-11-02T16:10:00+01:00', state: 'free'),
			self::slot(round: 'r1', starts: '2026-11-03T16:10:00+01:00', state: 'free'),
		];

		$card = (new SchoolTalks(l10n: $this->l10n()))->card(groups: $groups, rounds: $rounds, slots: $slots, now: self::now());

		self::assertSame(expected: '29 oktober, 2 november en 3 november', actual: $card['days']);
		self::assertSame(expected: 'Op 29 oktober, 2 november en 3 november.', actual: $card['closing']);
		self::assertSame(expected: '1', actual: $card['rows'][0]['count']);
	}//end testDaysOverTwoMonthsAndNoDeadlineWhenAllChose()

	/**
	 * A slot without a start or with an unreadable start has no day; without
	 * any day only the deadline is named. One day stands alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 */
	public function testSlotsWithoutAReadableStartAndASingleDay(): void {
		$groups = [self::group(cohort: 'h4', pupils: ['a', 'b'])];
		$rounds = [['id' => 'r1', 'cohortIds' => ['h4'], 'lifecycle' => 'booking-open', 'bookingClosesAt' => '2026-10-09T23:59:00+02:00']];
		$talks  = new SchoolTalks(l10n: $this->l10n());

		$card = $talks->card(
			groups: $groups,
			rounds: $rounds,
			slots: [self::slot(round: 'r1', starts: ' ', state: 'booked', pupil: 'a'), self::slot(round: 'r1', starts: 'not a moment', state: 'booked', pupil: 'b')],
			now: self::now()
		);
		self::assertSame(expected: '', actual: $card['days']);
		self::assertSame(expected: 0, actual: $card['planned']);
		self::assertSame(expected: 'Kiezen kan tot en met vrijdag 9 oktober.', actual: $card['closing']);

		$card = $talks->card(
			groups: $groups,
			rounds: $rounds,
			slots: [self::slot(round: 'r1', starts: '2026-10-13T16:10:00+02:00', state: 'booked', pupil: 'a')],
			now: self::now()
		);
		self::assertSame(expected: '13 oktober', actual: $card['days']);
	}//end testSlotsWithoutAReadableStartAndASingleDay()

	/**
	 * Without a current round for any of the groups there is no row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 */
	public function testNoCurrentRoundGivesNoRow(): void {
		$groups = [self::group(cohort: 'v4', pupils: ['f'])];

		$card = (new SchoolTalks(l10n: $this->l10n()))->card(groups: $groups, rounds: self::rounds(), slots: [], now: self::now());

		self::assertSame(expected: [], actual: $card['rows']);
		self::assertSame(expected: 0, actual: $card['total']);
		self::assertSame(expected: '', actual: $card['closing']);
	}//end testNoCurrentRoundGivesNoRow()
}//end class
