<?php

/**
 * Learniq School Talks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mentor talks over the whole school on a head's Today (board vaartveld/LqRoleC,
 * "Mentorgesprekken 13 en 15 oktober"): how many of the invited pupils have a time,
 * on which days the talks are and until when a time can be chosen. Takes the rows
 * already read, so every line is a unit test.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use IntlDateFormatter;
use OCP\IL10N;

/**
 * Builds the card of the school's mentor talks for a head.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
 */
final class SchoolTalks {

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
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The card: one row with the planned count over the invited pupils, the days and the booking deadline.
	 *
	 * A pupil counts when she is in a group the reader may open whose cohort a current round invites (its
	 * `cohortIds`); she is planned when a slot of such a round from today on is chosen for her. No current round
	 * for any of the groups gives no row.
	 *
	 * @param list<array<string, mixed>> $groups The groups the reader may open (FirstTodayReader::groupsToday).
	 * @param list<array<string, mixed>> $rounds Conference rounds.
	 * @param list<array<string, mixed>> $slots  Conference slots.
	 * @param DateTimeImmutable          $now    Now, in the reader's time zone.
	 *
	 * @return array{rows: list<array<string, mixed>>, planned: int, total: int, days: string, closing: string}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 */
	public function card(array $groups, array $rounds, array $slots, DateTimeImmutable $now): array {
		$current = $this->currentRounds(groups: $groups, rounds: $rounds);
		$pupils  = self::invitedPupils(groups: $groups, rounds: $current);
		if ($pupils === []) {
			return ['rows' => [], 'planned' => 0, 'total' => 0, 'days' => '', 'closing' => ''];
		}

		[$planned, $days] = self::plannedAndDays(slots: $slots, rounds: $current, pupils: $pupils, now: $now);
		$count = count($planned);
		$total = count($pupils);
		$when  = $this->daysText(days: $days);

		$closing = $this->closingText(when: $when, rounds: array_values($current), facts: [$count, $total, $now]);

		return [
			'rows' => [
				[
					'id' => 'school-talks',
					'count' => (string)$count,
					'line' => $this->l10n->n('of %n talk planned', 'of %n talks planned', $total),
					'planned' => $count,
					'total' => $total,
				],
			],
			'planned' => $count,
			'total' => $total,
			'days' => $when,
			'closing' => $closing,
		];
	}//end card()

	/**
	 * The closing sentences: when the talks are, and until when choosing is possible while pupils are still open.
	 *
	 * @param string                     $when   The days text, empty when there are none.
	 * @param list<array<string, mixed>> $rounds The current rounds.
	 * @param array{0: int, 1: int, 2: DateTimeImmutable} $facts Planned count, total and now.
	 *
	 * @return string
	 */
	private function closingText(string $when, array $rounds, array $facts): string {
		[$count, $total, $now] = $facts;
		$closing = [];
		if ($when !== '') {
			$closing[] = $this->l10n->t('On %s.', [$when]);
		}

		$closes = (new MentorTalks(l10n: $this->l10n))->openUntil(rounds: $rounds, now: $now);
		if ($closes !== null && $count < $total) {
			$closing[] = $this->l10n->t('Choosing is possible until %s.', [$this->format(day: $closes, pattern: 'EEEE d MMMM')]);
		}

		return implode(' ', $closing);
	}//end closingText()

	/**
	 * The pupils of the groups whose cohort one of the current rounds invites, once each.
	 *
	 * @param list<array<string, mixed>>           $groups The groups the reader may open.
	 * @param array<string, array<string, mixed>> $rounds The current rounds.
	 *
	 * @return array<string, true>
	 */
	private static function invitedPupils(array $groups, array $rounds): array {
		$invited = [];
		foreach ($rounds as $round) {
			$invited += array_flip(array_map('strval', (array)($round['cohortIds'] ?? [])));
		}

		return (new MentorGroupFacts())->pupils(
			groups: array_values(array_filter($groups, static fn (array $group): bool => isset($invited[self::cohortIdOf(group: $group)]) === true))
		);
	}//end invitedPupils()

	/**
	 * The pupils with a chosen time from today on, and the days of the rounds' times from today on.
	 *
	 * @param list<array<string, mixed>>           $slots  Conference slots.
	 * @param array<string, array<string, mixed>> $rounds The current rounds by id.
	 * @param array<string, true>                 $pupils The invited pupils.
	 * @param DateTimeImmutable                   $now    Now.
	 *
	 * @return array{0: array<string, true>, 1: list<DateTimeImmutable>} The planned pupils; the days, earliest first.
	 */
	private static function plannedAndDays(array $slots, array $rounds, array $pupils, DateTimeImmutable $now): array {
		$today   = $now->format('Y-m-d');
		$planned = [];
		$days    = [];
		foreach ($slots as $slot) {
			$state = (string)($slot['lifecycle'] ?? '');
			$start = self::moment(value: (string)($slot['startsAt'] ?? ''), now: $now);
			if (isset($rounds[(string)($slot['conferenceRoundId'] ?? '')]) === false
				|| in_array($state, self::GONE, true) === true
				|| $start === null
				|| $start->format('Y-m-d') < $today
			) {
				continue;
			}

			$days[$start->format('Y-m-d')] = $start;
			$learnerId = (string)($slot['learnerId'] ?? '');
			if (in_array($state, self::CHOSEN, true) === true && isset($pupils[$learnerId]) === true) {
				$planned[$learnerId] = true;
			}
		}

		ksort($days);
		return [$planned, array_values($days)];
	}//end plannedAndDays()

	/**
	 * The current rounds of the reader's groups, by id: not draft, cancelled or completed, inviting a cohort of
	 * one of the groups.
	 *
	 * @param list<array<string, mixed>> $groups The groups the reader may open.
	 * @param list<array<string, mixed>> $rounds Conference rounds.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function currentRounds(array $groups, array $rounds): array {
		$cohorts = [];
		foreach ($groups as $group) {
			$id = self::cohortIdOf(group: $group);
			if ($id !== '') {
				$cohorts[$id] = true;
			}
		}

		$current = [];
		foreach ($rounds as $round) {
			$id = (string)($round['id'] ?? ($round['uuid'] ?? (((array)($round['@self'] ?? []))['id'] ?? '')));
			if ($id === ''
				|| in_array((string)($round['lifecycle'] ?? ''), self::ROUND_GONE, true) === true
				|| array_intersect_key(array_flip(array_map('strval', (array)($round['cohortIds'] ?? []))), $cohorts) === []
			) {
				continue;
			}

			$current[$id] = $round;
		}

		return $current;
	}//end currentRounds()

	/**
	 * "13 en 15 oktober": the days in one month share its name; days of several months each carry their own.
	 *
	 * @param list<DateTimeImmutable> $days The days, earliest first.
	 *
	 * @return string '' without days.
	 */
	private function daysText(array $days): string {
		if ($days === []) {
			return '';
		}

		$months = array_unique(array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m'), $days));
		$parts  = array_map(fn (DateTimeImmutable $day): string => $this->format(day: $day, pattern: 'd MMMM'), $days);
		if (count($months) === 1) {
			// One month: only the last day carries its name ("13 en 15 oktober").
			$parts = array_map(static fn (DateTimeImmutable $day): string => $day->format('j'), $days);
			$parts[count($parts) - 1] = $this->format(day: $days[count($days) - 1], pattern: 'd MMMM');
		}

		$last = array_pop($parts);
		if ($parts === []) {
			return $last;
		}

		return $this->l10n->t('%1$s and %2$s', [implode(', ', $parts), $last]);
	}//end daysText()

	/**
	 * A day in the reader's language.
	 *
	 * @param DateTimeImmutable $day     The day.
	 * @param string            $pattern The ICU pattern.
	 *
	 * @return string
	 */
	private function format(DateTimeImmutable $day, string $pattern): string {
		$formatter = new IntlDateFormatter(
			$this->l10n->getLanguageCode(),
			IntlDateFormatter::FULL,
			IntlDateFormatter::NONE,
			$day->getTimezone(),
			IntlDateFormatter::GREGORIAN,
			$pattern
		);
		$text      = $formatter->format($day);
		if (is_string($text) === false) {
			return $day->format('Y-m-d');
		}

		return $text;
	}//end format()

	/**
	 * The id of a group's cohort.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return string
	 */
	private static function cohortIdOf(array $group): string {
		$cohort = (array)($group['cohort'] ?? []);
		return (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));
	}//end cohortIdOf()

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
}//end class
