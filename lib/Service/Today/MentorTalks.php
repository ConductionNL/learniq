<?php

/**
 * Learniq Mentor Talks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mentor talks of next week on a mentor's Today (board vaartveld/LqRoleB,
 * "Mentorgesprekken volgende week"): her times per day, who comes or that a
 * time is still free, and how many of her pupils chose no time yet. Takes the
 * rows already read, so every line is a unit test.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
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

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use IntlDateFormatter;
use OCP\IL10N;

/**
 * Builds the card of a mentor's talks next week.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */
final class MentorTalks {

	/**
	 * Times a day lists by name; the rest of the day is one line.
	 */
	public const SHOWN_PER_DAY = 4;

	/**
	 * Slot states in which a time is chosen (MentorGroupFacts counts the same).
	 *
	 * @var list<string>
	 */
	private const CHOSEN = ['booked', 'acknowledged', 'confirmed'];

	/**
	 * Slot states that are no time at all.
	 *
	 * @var list<string>
	 */
	private const GONE = ['cancelled', 'declined'];

	/**
	 * Round states that hold no talks to come.
	 *
	 * @var list<string>
	 */
	private const ROUND_GONE = ['draft', 'cancelled', 'completed'];

	/**
	 * Names the pupils and the parents who booked.
	 *
	 * @var MentorTalkPeople
	 */
	private readonly MentorTalkPeople $people;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
		$this->people = new MentorTalkPeople();
	}//end __construct()

	/**
	 * The rounds of her mentor talks: a round of one of her mentor groups in which she holds talks.
	 *
	 * @param list<array<string, mixed>> $groups Her mentor groups (MentorGroupFacts::mentored()).
	 * @param list<array<string, mixed>> $rounds Conference rounds.
	 * @param string                     $uid    The mentor.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 */
	public function roundsOf(array $groups, array $rounds, string $uid): array {
		$cohorts = [];
		foreach ($groups as $group) {
			$cohort = (array)($group['cohort'] ?? []);
			$id     = (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));
			if ($id !== '') {
				$cohorts[$id] = true;
			}
		}

		return array_values(
			array_filter(
				$rounds,
				static fn (array $round): bool => in_array((string)($round['lifecycle'] ?? ''), self::ROUND_GONE, true) === false
					&& in_array($uid, (array)($round['teacherIds'] ?? []), true) === true
					&& array_intersect_key(array_flip(array_map('strval', (array)($round['cohortIds'] ?? []))), $cohorts) !== []
			)
		);
	}//end roundsOf()

	/**
	 * The card: per day of next week her times, the planned count and who still has to choose.
	 *
	 * @param list<array<string, mixed>>         $groups   Her mentor groups.
	 * @param list<array<string, mixed>>         $rounds   Her talk rounds (roundsOf()).
	 * @param list<array<string, mixed>>         $slots    Her conference slots.
	 * @param array<string, array<string, mixed>> $profiles Learner profiles by Nextcloud user id: her pupils and their parents.
	 * @param DateTimeImmutable                  $now      Now, in the reader's time zone.
	 *
	 * @return array<string, mixed> `{groups, line, room, planned, total, open, pending, canRemind}`.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 */
	public function card(array $groups, array $rounds, array $slots, array $profiles, DateTimeImmutable $now): array {
		$facts   = new MentorGroupFacts();
		$talks   = $this->talksOf(rounds: $rounds, slots: $slots);
		$planned = $facts->talksPlanned(groups: $groups, slots: $talks, from: $now->format('Y-m-d'));
		$week    = $this->nextWeek(slots: $talks, now: $now);
		$room    = self::roomOf(slots: $week);
		$days    = $this->days(slots: $week, profiles: $profiles, pupils: $facts->pupils(groups: $groups), now: $now);
		$closes  = $this->openUntil(rounds: $rounds, now: $now);

		$count = $this->l10n->t('%1$s of %2$s planned', [(string)$planned['count'], (string)$planned['total']]);
		$line  = implode(' · ', array_filter([$count, $room], static fn (string $part): bool => $part !== ''));

		$pending = $this->pendingNotice(open: (int)$planned['open'], closes: $closes);

		return [
			'groups' => $days,
			'line' => $line,
			'room' => $room,
			'planned' => $planned['count'],
			'total' => $planned['total'],
			'open' => $planned['open'],
			'pending' => $pending,
			'canRemind' => ($pending !== []),
		];
	}//end card()

	/**
	 * The slots that belong to one of her rounds.
	 *
	 * @param list<array<string, mixed>> $rounds Her talk rounds.
	 * @param list<array<string, mixed>> $slots  Her conference slots.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function talksOf(array $rounds, array $slots): array {
		$roundIds = array_flip(array_map(static fn (array $round): string => self::idOf(row: $round), $rounds));

		return array_values(
			array_filter($slots, static fn (array $slot): bool => isset($roundIds[(string)($slot['conferenceRoundId'] ?? '')]) === true)
		);

	}//end talksOf()

	/**
	 * The "has not chosen yet" notice, empty when nobody is open or no round is open for booking.
	 *
	 * @param int                    $open   Pupils without a chosen time.
	 * @param DateTimeImmutable|null $closes When choosing closes.
	 *
	 * @return list<array{label: string}>
	 */
	private function pendingNotice(int $open, ?DateTimeImmutable $closes): array {
		if ($open <= 0 || $closes === null) {
			return [];
		}

		return [
			[
				'label' => $this->l10n->n(
					'%n pupil has not chosen a time yet. Choosing is possible until %1$s.',
					'%n pupils have not chosen a time yet. Choosing is possible until %1$s.',
					$open,
					[$this->dayText(day: $closes)]
				),
			],
		];

	}//end pendingNotice()

	/**
	 * The last moment of the first of her rounds that is still open for booking, or null.
	 *
	 * @param list<array<string, mixed>> $rounds Her talk rounds.
	 * @param DateTimeImmutable          $now    Now.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
	 */
	public function openUntil(array $rounds, DateTimeImmutable $now): ?DateTimeImmutable {
		$closing = array_values(
			array_filter(
				array_map(fn (array $round): ?DateTimeImmutable => $this->closesLater(round: $round, now: $now), $rounds)
			)
		);
		if ($closing === []) {
			return null;
		}

		return min($closing);
	}//end openUntil()

	/**
	 * When an open booking round closes, if that moment is still ahead.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param DateTimeImmutable    $now   Now.
	 *
	 * @return DateTimeImmutable|null The closing moment, or null for a round that is not open or already closed.
	 */
	private function closesLater(array $round, DateTimeImmutable $now): ?DateTimeImmutable {
		if (($round['lifecycle'] ?? '') !== 'booking-open') {
			return null;
		}

		$closes = self::moment(value: (string)($round['bookingClosesAt'] ?? ''), now: $now);
		if ($closes === null || $closes <= $now) {
			return null;
		}

		return $closes;
	}//end closesLater()

	/**
	 * Her talk slots in the week after this one, earliest first.
	 *
	 * @param list<array<string, mixed>> $slots Her talk slots.
	 * @param DateTimeImmutable          $now   Now.
	 *
	 * @return list<array<string, mixed>> Each with `_at`, its start in the reader's time zone.
	 */
	private function nextWeek(array $slots, DateTimeImmutable $now): array {
		$from  = $now->setTime(0, 0)->modify('monday next week');
		$until = $from->modify('+7 days');
		$week  = [];
		foreach ($slots as $slot) {
			if (in_array((string)($slot['lifecycle'] ?? ''), self::GONE, true) === true) {
				continue;
			}

			$start = self::moment(value: (string)($slot['startsAt'] ?? ''), now: $now);
			if ($start !== null && $start >= $from && $start < $until) {
				$week[] = $slot + ['_at' => $start];
			}
		}

		usort($week, static fn (array $one, array $two): int => $one['_at'] <=> $two['_at']);
		return $week;
	}//end nextWeek()

	/**
	 * The days as groups: a title, the first times by name and one line for the rest.
	 *
	 * @param list<array<string, mixed>>          $slots    The week's slots, earliest first.
	 * @param array<string, array<string, mixed>> $profiles Profiles by Nextcloud user id.
	 * @param array<string, true>                 $pupils   Her pupils.
	 * @param DateTimeImmutable                   $now      Now.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function days(array $slots, array $profiles, array $pupils, DateTimeImmutable $now): array {
		$byDay = [];
		foreach ($slots as $slot) {
			$byDay[$slot['_at']->format('Y-m-d')][] = $slot;
		}

		$days = [];
		foreach ($byDay as $date => $daySlots) {
			$items = [];
			foreach (array_slice($daySlots, 0, self::SHOWN_PER_DAY) as $slot) {
				$items[] = [
					'id' => self::idOf(row: $slot),
					'time' => $slot['_at']->format('H:i'),
					'who' => $this->who(slot: $slot, profiles: $profiles, pupils: $pupils),
					'free' => (self::chosen(slot: $slot) === false),
				];
			}

			$day    = $daySlots[0]['_at'];
			$days[] = [
				'id' => $date,
				'name' => self::capital(text: $this->dayText(day: $day->setTimezone($now->getTimezone()))),
				'items' => $items,
				'rest' => $this->restLine(rest: array_slice($daySlots, self::SHOWN_PER_DAY)),
			];
		}

		return $days;
	}//end days()

	/**
	 * "En 5 gesprekken tot 19:10 uur": the talks of the day after the ones listed, or its free times.
	 *
	 * @param list<array<string, mixed>> $rest The day's slots after the ones listed.
	 *
	 * @return string '' when nothing follows.
	 */
	private function restLine(array $rest): string {
		if ($rest === []) {
			return '';
		}

		$last   = end($rest)['_at']->format('H:i');
		$chosen = count(array_filter($rest, static fn (array $slot): bool => self::chosen(slot: $slot)));
		if ($chosen > 0) {
			return $this->l10n->n('And %n talk until %1$s', 'And %n talks until %1$s', $chosen, [$last]);
		}

		return $this->l10n->n('And %n free time until %1$s', 'And %n free times until %1$s', count($rest), [$last]);
	}//end restLine()

	/**
	 * Who comes: the pupil, with the parent who booked the time; "Still free" for a free time.
	 *
	 * @param array<string, mixed>                $slot     The slot.
	 * @param array<string, array<string, mixed>> $profiles Profiles by Nextcloud user id.
	 * @param array<string, true>                 $pupils   Her pupils.
	 *
	 * @return string
	 */
	private function who(array $slot, array $profiles, array $pupils): string {
		$learnerId = (string)($slot['learnerId'] ?? '');
		if (self::chosen(slot: $slot) === false || $learnerId === '') {
			return $this->l10n->t('Still free');
		}

		$pupil = (array)($profiles[$learnerId] ?? []);
		$fallback = $this->l10n->t('A pupil');
		if (isset($pupils[$learnerId]) === true) {
			$fallback = $learnerId;
		}

		$name   = $this->people->nameOf(profile: $pupil, fallback: $fallback);
		$parent = $this->people->parentOf(slot: $slot, pupil: $pupil, profiles: $profiles);
		if ($parent === '') {
			return $name;
		}

		return $this->l10n->t('%1$s and %2$s', [$name, $parent]);
	}//end who()

	/**
	 * The room of most of the week's talks, as the slots name it.
	 *
	 * @param list<array<string, mixed>> $slots The week's slots.
	 *
	 * @return string
	 */
	private static function roomOf(array $slots): string {
		$rooms = [];
		foreach ($slots as $slot) {
			$room = trim((string)($slot['location'] ?? ''));
			if ($room !== '' && str_starts_with($room, 'http') === false) {
				$rooms[$room] = (($rooms[$room] ?? 0) + 1);
			}
		}

		if ($rooms === []) {
			return '';
		}

		arsort($rooms);
		return (string)array_key_first($rooms);
	}//end roomOf()

	/**
	 * A row's id.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? (((array)($row['@self'] ?? []))['id'] ?? '')));
	}//end idOf()

	/**
	 * Whether a time is chosen.
	 *
	 * @param array<string, mixed> $slot The slot.
	 *
	 * @return bool
	 */
	private static function chosen(array $slot): bool {
		return in_array((string)($slot['lifecycle'] ?? ''), self::CHOSEN, true) === true;
	}//end chosen()

	/**
	 * An ISO moment in the time zone of now, or null.
	 *
	 * @param string            $value The ISO 8601 text.
	 * @param DateTimeImmutable $now   Now.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function moment(string $value, DateTimeImmutable $now): ?DateTimeImmutable {
		if (trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value, $now->getTimezone()))->setTimezone($now->getTimezone());
		} catch (\Exception) {
			return null;
		}
	}//end moment()

	/**
	 * "dinsdag 13 oktober" in the reader's language.
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return string
	 */
	private function dayText(DateTimeImmutable $day): string {
		$formatter = new IntlDateFormatter(
			$this->l10n->getLanguageCode(),
			IntlDateFormatter::FULL,
			IntlDateFormatter::NONE,
			$day->getTimezone(),
			IntlDateFormatter::GREGORIAN,
			'EEEE d MMMM'
		);
		$text      = $formatter->format($day);

		if (is_string($text) === false) {
			return $day->format('Y-m-d');
		}

		return $text;
	}//end dayText()

	/**
	 * The text with a capital first letter, as a heading.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private static function capital(string $text): string {
		return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
	}//end capital()
}//end class
