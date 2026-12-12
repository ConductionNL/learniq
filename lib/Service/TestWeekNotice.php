<?php

/**
 * Learniq TestWeekNotice
 *
 * Words the message the pupils of a test week's classes read when its
 * schedule is published (board vaartveld/Berichten): "Toetsweek 1: je rooster
 * staat klaar", with "De toetsweek is van 9 tot en met 13 november." and the
 * planner's own note to pupils after it.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;

/**
 * Words the line and the text of a published test week's pupil message.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
 */
final class TestWeekNotice {

	/**
	 * Dutch month names, January first.
	 *
	 * @var list<string>
	 */
	private const MONTHS = [
		'januari',
		'februari',
		'maart',
		'april',
		'mei',
		'juni',
		'juli',
		'augustus',
		'september',
		'oktober',
		'november',
		'december',
	];

	/**
	 * The line: the test week's name and that its schedule is ready.
	 *
	 * @param string $name The test week's name, such as "Toetsweek 1".
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
	 */
	public static function subject(string $name): string {
		$name = trim($name);
		if ($name === '') {
			return 'Je toetsrooster staat klaar';
		}

		return $name . ': je rooster staat klaar';
	}//end subject()

	/**
	 * The text: the days of the test week, then the planner's note to pupils.
	 * A date that cannot be read is left out rather than guessed.
	 *
	 * @param string $startsOn  The first day (Y-m-d).
	 * @param string $endsOn    The last day (Y-m-d).
	 * @param string $pupilNote What the planner tells the pupils.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
	 */
	public static function text(string $startsOn, string $endsOn, string $pupilNote): string {
		$sentences = [];
		$dates = self::dates(startsOn: $startsOn, endsOn: $endsOn);
		if ($dates !== '') {
			$sentences[] = 'De toetsweek is ' . $dates . '.';
		}

		$note = trim($pupilNote);
		if ($note !== '') {
			$sentences[] = $note;
		}

		return implode(' ', $sentences);
	}//end text()

	/**
	 * "van 9 tot en met 13 november", "van 30 november tot en met 4
	 * december", "op 9 november", or '' when the first day is unreadable.
	 *
	 * @param string $startsOn The first day (Y-m-d).
	 * @param string $endsOn   The last day (Y-m-d).
	 *
	 * @return string
	 */
	private static function dates(string $startsOn, string $endsOn): string {
		$first = self::day(value: $startsOn);
		if ($first === null) {
			return '';
		}

		$last = self::day(value: $endsOn);
		if ($last === null || $last <= $first) {
			return 'op ' . self::dayMonth(date: $first);
		}

		$from = $first->format('j');
		if ($first->format('Y-m') !== $last->format('Y-m')) {
			$from = self::dayMonth(date: $first);
		}

		return 'van ' . $from . ' tot en met ' . self::dayMonth(date: $last);
	}//end dates()

	/**
	 * A Y-m-d date (a date-time keeps only its day), or null.
	 *
	 * @param string $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function day(string $value): ?DateTimeImmutable {
		$value = substr(trim($value), 0, 10);
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			return null;
		}

		return $date;
	}//end day()

	/**
	 * "13 november".
	 *
	 * @param DateTimeImmutable $date The day.
	 *
	 * @return string
	 */
	private static function dayMonth(DateTimeImmutable $date): string {
		return $date->format('j') . ' ' . self::MONTHS[((int) $date->format('n')) - 1];
	}//end dayMonth()
}//end class
