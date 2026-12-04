<?php

/**
 * Learniq TimetableDayNotice
 *
 * Words the message a group's pupils read about the changes to one day of
 * their timetable (board vaartveld/Berichten): "Roosterwijziging voor maandag
 * 5 oktober", with one sentence per changed lesson in the order of the day:
 * "Economie zit het 3e uur in lokaal 0.21. Het 7e uur lichamelijke opvoeding
 * vervalt." A lesson names its lesson hour when the timetable gives one
 * (`lessonHour`), otherwise its start time.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Words a group's day-of-changes message.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
 */
final class TimetableDayNotice {

	/**
	 * Who the pupils read the message from.
	 */
	public const SENDER = 'Roosterkamer';

	/**
	 * The zone the school day is in.
	 */
	private const ZONE = 'Europe/Amsterdam';

	private const DAYS = ['maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag', 'zondag'];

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
	 * Subjects that keep their capital inside a sentence: the names of
	 * languages ("Het 6e uur Frans vervalt"), unlike "economie".
	 *
	 * @var list<string>
	 */
	private const CAPITALISED = [
		'Nederlands',
		'Engels',
		'Frans',
		'Duits',
		'Spaans',
		'Italiaans',
		'Latijn',
		'Grieks',
		'Fries',
		'Arabisch',
		'Turks',
		'Chinees',
		'Russisch',
		'Pools',
		'Portugees',
	];

	/**
	 * Whether a lesson changed in a way its pupils are told: cancelled, a
	 * substitute teacher, moved, or changed for a stated reason.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public static function isChanged(array $session): bool {
		if (($session['lifecycle'] ?? '') === 'cancelled') {
			return true;
		}

		foreach (['substituteTeacherId', 'movedAt', 'movedFromRoom', 'changeReasonKind'] as $field) {
			if (is_string($session[$field] ?? null) === true && trim($session[$field]) !== '') {
				return true;
			}
		}

		return false;
	}//end isChanged()

	/**
	 * The school day a lesson falls on (Y-m-d, Europe/Amsterdam), or '' when unreadable.
	 *
	 * @param mixed $startsAt The lesson's start.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public static function dayOf(mixed $startsAt): string {
		$moment = self::moment(value: $startsAt);
		if ($moment === null) {
			return '';
		}

		return $moment->format('Y-m-d');
	}//end dayOf()

	/**
	 * The line: "Roosterwijziging voor maandag 5 oktober".
	 *
	 * @param string $day The day (Y-m-d).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public static function subject(string $day): string {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone(self::ZONE));
		if ($date === false) {
			return 'Roosterwijziging';
		}

		return 'Roosterwijziging voor ' . self::DAYS[((int) $date->format('N')) - 1] . ' '
			. $date->format('j') . ' ' . self::MONTHS[((int) $date->format('n')) - 1];
	}//end subject()

	/**
	 * The text: one sentence per changed lesson, in the order of the day.
	 *
	 * @param array<int, array<string, mixed>> $sessions The day's lessons of one group.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public static function text(array $sessions): string {
		$changed = array_values(array_filter($sessions, static fn (array $session): bool => self::isChanged(session: $session)));
		usort($changed, static fn (array $left, array $right): int => strcmp(self::sortKey(session: $left), self::sortKey(session: $right)));

		$sentences = [];
		foreach ($changed as $session) {
			$sentences[] = self::sentence(session: $session);
		}

		return implode(' ', $sentences);
	}//end text()

	/**
	 * One changed lesson in a sentence.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public static function sentence(array $session): string {
		$title = trim((string) ($session['title'] ?? ''));
		if ($title === '') {
			$title = 'De les';
		}

		$hour = self::hourPhrase(session: $session);

		if (($session['lifecycle'] ?? '') === 'cancelled') {
			if (str_starts_with($hour, 'het ') === true) {
				return 'Het ' . substr($hour, 4) . ' ' . self::lowerFirst(word: $title) . ' vervalt.';
			}

			return self::upperFirst(word: $title) . ' ' . $hour . ' vervalt.';
		}

		if (is_string($session['substituteTeacherId'] ?? null) === true && $session['substituteTeacherId'] !== '') {
			return self::upperFirst(word: $title) . ' krijg je ' . $hour . ' van een invaller.';
		}

		$room = trim((string) ($session['location'] ?? ''));
		if ($room !== '') {
			return self::upperFirst(word: $title) . ' zit ' . $hour . ' in ' . self::lowerFirst(word: $room) . '.';
		}

		return self::upperFirst(word: $title) . ' is ' . $hour . ' anders dan in je rooster.';
	}//end sentence()

	/**
	 * "het 3e uur" when the timetable gives the lesson hour, else "om 10:30 uur".
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return string
	 */
	private static function hourPhrase(array $session): string {
		$lessonHour = $session['lessonHour'] ?? null;
		if (is_numeric($lessonHour) === true && (int) $lessonHour > 0) {
			return 'het ' . (int) $lessonHour . 'e uur';
		}

		$moment = self::moment(value: ($session['startsAt'] ?? null));
		if ($moment === null) {
			return 'vandaag';
		}

		return 'om ' . $moment->format('H:i') . ' uur';
	}//end hourPhrase()

	/**
	 * The order of the day: the start, as a sortable string.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return string
	 */
	private static function sortKey(array $session): string {
		$moment = self::moment(value: ($session['startsAt'] ?? null));
		if ($moment === null) {
			return '9999';
		}

		return $moment->format('Y-m-d\TH:i');
	}//end sortKey()

	/**
	 * A date-time in the school's zone, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone(self::ZONE));
		} catch (Throwable) {
			return null;
		}
	}//end moment()

	/**
	 * "Lichamelijke opvoeding" as "lichamelijke opvoeding"; "Frans", "SO" and "H1.03" stay.
	 *
	 * @param string $word The word.
	 *
	 * @return string
	 */
	private static function lowerFirst(string $word): string {
		$first = explode(' ', $word)[0];
		if (in_array($first, self::CAPITALISED, true) === true) {
			return $word;
		}

		if (mb_strlen($word) > 1 && mb_strtolower(mb_substr($word, 1, 1)) !== mb_substr($word, 1, 1)) {
			return $word;
		}

		return mb_strtolower(mb_substr($word, 0, 1)) . mb_substr($word, 1);
	}//end lowerFirst()

	/**
	 * The first letter as a capital, to open a sentence.
	 *
	 * @param string $word The word.
	 *
	 * @return string
	 */
	private static function upperFirst(string $word): string {
		return mb_strtoupper(mb_substr($word, 0, 1)) . mb_substr($word, 1);
	}//end upperFirst()
}//end class
