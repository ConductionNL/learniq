<?php

/**
 * Unit tests for MentorTalks: Mentor talks next week on a mentor's Today (board vaartveld/LqRoleB).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\MentorTalks;
use OCA\Learniq\Service\Today\MentorTalkReminders;
use OCA\Learniq\Service\Today\MentorTalkPeople;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MentorTalks.
 */
class MentorTalksTest extends TestCase {

	/**
	 * An IL10N in Dutch that fills placeholders and %n.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$fill = static function (string $text, array $parameters): string {
			foreach (array_values($parameters) as $index => $value) {
				$text = str_replace('%' . ($index + 1) . '$s', (string)$value, $text);
			}

			return $text;
		};
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('nl');
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => $fill($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count, array $parameters=[]) use ($fill): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return $fill(str_replace('%n', (string)$count, $text), $parameters);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * Monday 5 October 2026, 08:00 in Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05T08:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end now()

	/**
	 * 3HV-B with ten pupils, mentored by pieter.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mentorGroups(): array {
		$pupils = [];
		for ($index = 1; $index <= 10; $index++) {
			$pupils[] = 'p' . $index;
		}

		return [['cohort' => ['id' => 'h4b', 'name' => '3HV-B', 'mentorId' => 'pieter', 'learnerIds' => $pupils]]];
	}//end mentorGroups()

	/**
	 * The round of mentor talks, open until Monday 12 October.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(): array {
		return [
			'id' => 'r1', 'cohortIds' => ['h4b'], 'teacherIds' => ['pieter'], 'lifecycle' => 'booking-open',
			'bookingClosesAt' => '2026-10-12T23:59:00+02:00',
		];
	}//end round()

	/**
	 * A slot of the round.
	 *
	 * @param string      $id     Its id.
	 * @param string      $start  Its start.
	 * @param string|null $pupil  Who booked it, or null for a free one.
	 * @param string|null $parent The guardian reference that booked it.
	 *
	 * @return array<string, mixed>
	 */
	private static function slot(string $id, string $start, ?string $pupil=null, ?string $parent=null): array {
		$slot = [
			'id' => $id, 'conferenceRoundId' => 'r1', 'teacherId' => 'pieter', 'startsAt' => $start,
			'location' => 'Lokaal 1.12', 'lifecycle' => 'free',
		];
		if ($pupil !== null) {
			$slot = array_merge($slot, ['learnerId' => $pupil, 'lifecycle' => 'booked', 'guardianRef' => $parent]);
		}

		return $slot;
	}//end slot()

	/**
	 * Tuesday 16.10-18.10 (seven times, five booked) and Thursday 18.30 (booked by the pupil).
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function slots(): array {
		return [
			self::slot(id: 't1', start: '2026-10-13T16:10:00+02:00', pupil: 'p1'),
			self::slot(id: 't2', start: '2026-10-13T16:30:00+02:00', pupil: 'p2', parent: 'g2'),
			self::slot(id: 't3', start: '2026-10-13T16:50:00+02:00'),
			self::slot(id: 't4', start: '2026-10-13T17:10:00+02:00', pupil: 'p3'),
			self::slot(id: 't5', start: '2026-10-13T17:30:00+02:00', pupil: 'p4'),
			self::slot(id: 't6', start: '2026-10-13T17:50:00+02:00'),
			self::slot(id: 't7', start: '2026-10-13T18:10:00+02:00', pupil: 'p5'),
			self::slot(id: 'h1', start: '2026-10-15T18:30:00+02:00', pupil: 'p6'),
			// This week: counts as planned, not on the card.
			self::slot(id: 'x1', start: '2026-10-06T16:10:00+02:00', pupil: 'p7'),
			// Another round of another teacher's group: not hers.
			['id' => 'o1', 'conferenceRoundId' => 'r2', 'teacherId' => 'pieter', 'startsAt' => '2026-10-13T19:00:00+02:00', 'lifecycle' => 'free'],
		];
	}//end slots()

	/**
	 * Profiles by user id: the pupils, p2's parents and p2's second guardian.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function profiles(): array {
		return [
			'p1' => ['givenName' => 'Lisa', 'familyName' => 'van Dijk'],
			'p2' => ['givenName' => 'Noor', 'familyName' => 'Bakker', 'guardianRefs' => ['g1', 'g2'], 'parentIds' => ['ouder-1', 'ouder-2']],
			'p3' => ['givenName' => 'Jesse', 'familyName' => 'de Wit'],
			'ouder-2' => ['givenName' => 'Arjen', 'familyName' => 'Bakker'],
		];
	}//end profiles()

	/**
	 * The card of Pieter's talks.
	 *
	 * @return array<string, mixed>
	 */
	private function card(): array {
		$talks  = new MentorTalks(l10n: $this->l10n());
		$other  = ['id' => 'r2', 'cohortIds' => ['other'], 'teacherIds' => ['pieter'], 'lifecycle' => 'booking-open'];
		$rounds = $talks->roundsOf(groups: self::mentorGroups(), rounds: [self::round(), $other], uid: 'pieter');
		self::assertSame(expected: ['r1'], actual: array_column($rounds, 'id'));

		return $talks->card(groups: self::mentorGroups(), rounds: $rounds, slots: self::slots(), profiles: self::profiles(), now: self::now());
	}//end card()

	/**
	 * The days of next week, the first four times by name and one line for the rest.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-talks-for-3hv-b
	 */
	public function testTheDaysListTheFirstFourTimesAndOneLineForTheRest(): void {
		$card = $this->card();

		self::assertSame(expected: ['2026-10-13', '2026-10-15'], actual: array_column($card['groups'], 'id'));
		self::assertSame(expected: 'Dinsdag 13 oktober', actual: $card['groups'][0]['name']);
		self::assertSame(
			expected: [
				['16:10', 'Lisa van Dijk'],
				['16:30', 'Noor Bakker and Arjen Bakker'],
				['16:50', 'Still free'],
				['17:10', 'Jesse de Wit'],
			],
			actual: array_map(static fn (array $item): array => [$item['time'], $item['who']], $card['groups'][0]['items'])
		);
		self::assertSame(expected: 'And 2 talks until 18:10', actual: $card['groups'][0]['rest']);
		self::assertSame(expected: '', actual: $card['groups'][1]['rest']);
		self::assertSame(expected: 'Donderdag 15 oktober', actual: $card['groups'][1]['name']);
	}//end testTheDaysListTheFirstFourTimesAndOneLineForTheRest()

	/**
	 * The planned count, the room, and who still has to choose.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-talks-for-3hv-b
	 */
	public function testTheCardCountsThePlannedTalksAndThePupilsWithoutATime(): void {
		$card = $this->card();

		self::assertSame(expected: [7, 10, 3], actual: [$card['planned'], $card['total'], $card['open']]);
		self::assertSame(expected: '7 of 10 planned · Lokaal 1.12', actual: $card['line']);
		self::assertSame(expected: 'Lokaal 1.12', actual: $card['room']);
		$pending = '3 pupils have not chosen a time yet. Choosing is possible until maandag 12 oktober.';
		self::assertSame(expected: [['label' => $pending]], actual: $card['pending']);
		self::assertTrue(condition: $card['canRemind']);
	}//end testTheCardCountsThePlannedTalksAndThePupilsWithoutATime()

	/**
	 * A round closed for booking: nothing to remind, and no line about choosing.
	 *
	 * @return void
	 */
	public function testAClosedRoundAsksNobodyToChoose(): void {
		$talks  = new MentorTalks(l10n: $this->l10n());
		$closed = ['lifecycle' => 'booking-closed'] + self::round();
		$card   = $talks->card(groups: self::mentorGroups(), rounds: [$closed], slots: self::slots(), profiles: [], now: self::now());

		self::assertSame(expected: [], actual: $card['pending']);
		self::assertFalse(condition: $card['canRemind']);
		self::assertNull(actual: (new MentorTalks(l10n: $this->l10n()))->openUntil(rounds: [$closed], now: self::now()));
	}//end testAClosedRoundAsksNobodyToChoose()

	/**
	 * A round still open for booking but nobody left to choose: no line about choosing, nothing to remind.
	 *
	 * @return void
	 */
	public function testNobodyLeftToChooseGivesNoNotice(): void {
		$talks = new MentorTalks(l10n: $this->l10n());
		$card  = $talks->card(groups: [], rounds: [self::round()], slots: self::slots(), profiles: [], now: self::now());

		self::assertSame(expected: 0, actual: $card['open']);
		self::assertSame(expected: [], actual: $card['pending']);
		self::assertFalse(condition: $card['canRemind']);
	}//end testNobodyLeftToChooseGivesNoNotice()

	/**
	 * The pupils without a chosen time, and the parents the card names.
	 *
	 * @return void
	 */
	public function testThePupilsWithoutATimeAndTheParentsToRead(): void {
		$talks = new MentorTalks(l10n: $this->l10n());

		$reminders = new MentorTalkReminders(objectService: $this->createMock(type: ObjectService::class));
		self::assertSame(expected: ['p8', 'p9', 'p10'], actual: $reminders->withoutTime(groups: self::mentorGroups(), slots: self::slots()));
		self::assertSame(expected: ['ouder-2'], actual: (new MentorTalkPeople())->parentIdsOf(slots: self::slots(), profiles: self::profiles()));
	}//end testThePupilsWithoutATimeAndTheParentsToRead()

	/**
	 * A mentor of no group, or with no slots next week, gets an empty card.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-no-talks-next-week
	 */
	public function testNoTalksNextWeekGivesNoDays(): void {
		$talks = new MentorTalks(l10n: $this->l10n());
		$card  = $talks->card(groups: [], rounds: [], slots: [], profiles: [], now: self::now());

		self::assertSame(expected: [], actual: $card['groups']);
		self::assertSame(expected: [0, 0, 0], actual: [$card['planned'], $card['total'], $card['open']]);
		self::assertSame(expected: '0 of 0 planned', actual: $card['line']);
	}//end testNoTalksNextWeekGivesNoDays()

	/**
	 * A pupil is reminded at most once a day.
	 *
	 * @return void
	 */
	public function testAPupilIsRemindedAtMostOnceADay(): void {
		$now = self::now();

		self::assertFalse(condition: MentorTalkReminders::remindedRecently(invitation: [], now: $now));
		self::assertTrue(condition: MentorTalkReminders::remindedRecently(invitation: ['remindedAt' => '2026-10-05T07:00:00+02:00'], now: $now));
		self::assertFalse(condition: MentorTalkReminders::remindedRecently(invitation: ['remindedAt' => '2026-10-04T07:00:00+02:00'], now: $now));
	}//end testAPupilIsRemindedAtMostOnceADay()

	/**
	 * Of the open rounds, one without a closing moment, one that cannot be read and one already closed do not count.
	 *
	 * @return void
	 */
	public function testOnlyAReadableFutureClosingCounts(): void {
		$talks = new MentorTalks(l10n: $this->l10n());
		$rounds = [
			['lifecycle' => 'booking-open'],
			['lifecycle' => 'booking-open', 'bookingClosesAt' => 'not a moment'],
			['lifecycle' => 'booking-open', 'bookingClosesAt' => '2026-10-01T12:00:00+02:00'],
		];

		self::assertNull($talks->openUntil(rounds: $rounds, now: self::now()));

		$rounds[] = ['lifecycle' => 'booking-open', 'bookingClosesAt' => '2026-10-20T12:00:00+02:00'];
		$rounds[] = self::round();
		self::assertSame('2026-10-12T23:59:00+02:00', $talks->openUntil(rounds: $rounds, now: self::now())?->format('c'));
	}//end testOnlyAReadableFutureClosingCounts()

	/**
	 * A day whose remaining times are all free says so; cancelled times are no times at all.
	 *
	 * @return void
	 */
	public function testARestOfFreeTimesAndCancelledTimes(): void {
		$slots = [];
		foreach (['16:10', '16:30', '16:50', '17:10', '17:30', '17:50'] as $index => $time) {
			$slots[] = self::slot(id: 'f' . $index, start: '2026-10-14T' . $time . ':00+02:00');
		}

		$slots[] = ['lifecycle' => 'cancelled'] + self::slot(id: 'c1', start: '2026-10-14T18:10:00+02:00');
		$card = (new MentorTalks(l10n: $this->l10n()))->card(groups: self::mentorGroups(), rounds: [self::round()], slots: $slots, profiles: [], now: self::now());

		self::assertSame('And 2 free times until 17:50', $card['groups'][0]['rest']);
		self::assertCount(4, $card['groups'][0]['items']);
	}//end testARestOfFreeTimesAndCancelledTimes()
}//end class
