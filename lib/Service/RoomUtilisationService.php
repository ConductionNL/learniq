<?php

/**
 * Learniq Room Utilisation Service
 *
 * The hours rooms are open over a period (timetabling-room-utilisation): the
 * opening hours per weekday on the period's teaching days, with the holidays
 * and closed study days of the report periods left out. The room use figures
 * themselves come from OpenRegister's report engine (template `room-use`);
 * the screen divides them by these open hours. Nothing is stored.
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
 * @spec openspec/specs/school-structure/spec.md#requirement-a-planner-sees-how-well-rooms-are-used
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\RoomUtilisationServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Computes the open hours of a period for the room use report.
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-planner-sees-how-well-rooms-are-used
 */
class RoomUtilisationService implements RoomUtilisationServiceInterface {

	private const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService           $objectService Report periods (caller's RBAC).
	 * @param OpeningHoursSettings    $openingHours  Opening hours per weekday.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly OpeningHoursSettings $openingHours,
	) {
	}//end __construct()

	/**
	 * The hours a room is open in a window: the teaching days, the open hours per room and the window per weekday.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Day after the last day, `Y-m-d`.
	 *
	 * @return array{teachingDays:int,openHoursPerRoom:float,weekdays:list<array{weekday:int,opens:int,closes:int,days:int}>}
	 *
	 * @spec openspec/changes/room-use-engine-template/proposal.md
	 */
	#[\Override]
	public function openHoursForPeriod(string $from, string $to): array {
		$days = $this->teachingDays(window: [$from, $to], settings: $this->openingHours->get());
		return [
			'teachingDays' => count($days),
			'openHoursPerRoom' => round(array_sum(array_column($days, 'minutes')) / 60, 1),
			'weekdays' => $this->weekdayRanges(days: $days),
		];
	}//end openHoursForPeriod()

	/**
	 * The widest opening hours and the number of teaching days per weekday.
	 *
	 * @param array<string,array{weekday:int,opens:int,closes:int,minutes:int}> $days The teaching days.
	 *
	 * @return list<array{weekday:int,opens:int,closes:int,days:int}>
	 */
	private function weekdayRanges(array $days): array {
		$weekdays = [];
		foreach ($days as $day) {
			$weekday = $day['weekday'];
			$weekdays[$weekday] ??= ['weekday' => $weekday, 'opens' => $day['opens'], 'closes' => $day['closes'], 'days' => 0];
			$weekdays[$weekday]['opens'] = min($weekdays[$weekday]['opens'], $day['opens']);
			$weekdays[$weekday]['closes'] = max($weekdays[$weekday]['closes'], $day['closes']);
			$weekdays[$weekday]['days']++;
		}

		ksort($weekdays);
		return array_values($weekdays);
	}//end weekdayRanges()

	/**
	 * The teaching days of the window with their opening hours in minutes of the day.
	 *
	 * @param array{0:string,1:string} $window   First day and the day after the last day, `Y-m-d`.
	 * @param array<string,mixed>      $settings The opening hours.
	 *
	 * @return array<string,array{weekday:int,opens:int,closes:int,minutes:int}> Keyed by `Y-m-d`.
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-planner-sees-how-well-rooms-are-used
	 */
	public function teachingDays(array $window, array $settings): array {
		$range = $this->dayRange(window: $window);
		if ($range === null) {
			return [];
		}

		$closed = $this->closedDays(settings: $settings);
		$days = [];
		for ($day = $range[0]; $day < $range[1]; $day = $day->modify('+1 day')) {
			$hours = $this->openHours(day: $day, settings: $settings);
			if ($hours === null || isset($closed[$day->format('Y-m-d')]) === true) {
				continue;
			}

			$days[$day->format('Y-m-d')] = $hours;
		}

		return $days;
	}//end teachingDays()

	/**
	 * The first day and the day after the last as dates, or null when either is no date or the window is empty.
	 *
	 * @param array{0:string,1:string} $window First day and the day after the last day, `Y-m-d`.
	 *
	 * @return array{0:DateTimeImmutable,1:DateTimeImmutable}|null
	 */
	private function dayRange(array $window): ?array {
		$start = $this->parseDay(day: $window[0]);
		$end = $this->parseDay(day: $window[1]);
		if ($start === null || $end === null || $end <= $start) {
			return null;
		}

		return [$start, $end];
	}//end dayRange()

	/**
	 * The opening hours of a day's weekday in minutes of the day, or null when it is closed.
	 *
	 * @param DateTimeImmutable   $day      The day.
	 * @param array<string,mixed> $settings The opening hours.
	 *
	 * @return array{weekday:int,opens:int,closes:int,minutes:int}|null
	 */
	private function openHours(DateTimeImmutable $day, array $settings): ?array {
		$weekday = ((int)$day->format('N')) - 1;
		$hours = ($settings['weekdays'][OpeningHoursSettings::WEEKDAYS[$weekday]] ?? null);
		if (is_array($hours) === false) {
			return null;
		}

		$opens = $this->minutesOf(time: (string)$hours['opens']);
		$closes = $this->minutesOf(time: (string)$hours['closes']);
		return ['weekday' => $weekday, 'opens' => $opens, 'closes' => $closes, 'minutes' => max(0, $closes - $opens)];
	}//end openHours()

	/**
	 * A `Y-m-d` day at midnight, or null when it is not a real date.
	 *
	 * @param string $day The day.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-planner-sees-how-well-rooms-are-used
	 */
	#[\Override]
	public function parseDay(string $day): ?DateTimeImmutable {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return null;
		}

		try {
			$parsed = new DateTimeImmutable($day . 'T00:00:00');
		} catch (Throwable $exception) {
			return null;
		}

		if ($parsed->format('Y-m-d') !== $day) {
			return null;
		}

		return $parsed;
	}//end parseDay()

	/**
	 * The holidays, and the study days when rooms close then, of every report period.
	 *
	 * @param array<string,mixed> $settings The opening hours.
	 *
	 * @return array<string,true> Closed days keyed by `Y-m-d`.
	 */
	private function closedDays(array $settings): array {
		$closed = [];
		foreach ($this->read(schema: 'report-period', filters: []) as $period) {
			foreach ((array)($period['holidays'] ?? []) as $holiday) {
				$closed += $this->dateRange(from: (string)($holiday['startDate'] ?? ''), to: (string)($holiday['endDate'] ?? ''));
			}

			if (($settings['closedOnStudyDays'] ?? false) !== true) {
				continue;
			}

			foreach ((array)($period['studyDays'] ?? []) as $studyDay) {
				$closed += $this->dateRange(from: (string)($studyDay['date'] ?? ''), to: (string)($studyDay['date'] ?? ''));
			}
		}

		return $closed;
	}//end closedDays()

	/**
	 * Every day from `$from` to `$to`, both inclusive.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 *
	 * @return array<string,true>
	 */
	private function dateRange(string $from, string $to): array {
		$start = $this->parseDay(day: $from);
		$end = $this->parseDay(day: $to);
		if ($start === null || $end === null) {
			return [];
		}

		$out = [];
		$guard = 0;
		for ($day = $start; $day <= $end && $guard < 400; $day = $day->modify('+1 day')) {
			$out[$day->format('Y-m-d')] = true;
			$guard++;
		}

		return $out;
	}//end dateRange()

	/**
	 * `HH:MM` as minutes of the day.
	 *
	 * @param string $time The clock time.
	 *
	 * @return int
	 */
	private function minutesOf(string $time): int {
		[$hours, $minutes] = array_pad(explode(':', $time), 2, '0');
		return ((int)$hours * 60) + (int)$minutes;
	}//end minutesOf()

	/**
	 * Read learniq objects as plain arrays.
	 *
	 * @param string              $schema  Schema slug.
	 * @param array<string,mixed> $filters Equality filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = $this->objectService->findAll(
			['filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters)]
		);

		$out = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = (array)$row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$out[] = $row;
			}
		}

		return $out;
	}//end read()
}//end class
