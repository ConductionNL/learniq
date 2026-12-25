<?php

/**
 * Learniq Roll Call Lessons
 *
 * The lesson a roll-call writes against: the asked one among the day's
 * lessons, else the first, and a new one when the group has no lesson that
 * day. A new lesson is timed like the group's most recent earlier lesson on
 * the same weekday, else like its most recent lesson, else 08:30 to 14:30.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Picks or creates the lesson of a roll-call.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
 */
class RollCallLessons {
	use RollCallRows;

	private const REGISTER = 'learniq';
	private const DEFAULT_START = '08:30';
	private const DEFAULT_END = '14:30';

	/**
	 * How far back a new lesson looks for its model.
	 */
	private const MODEL_DAYS = 60;

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OpenRegister object access.
	 * @param IL10N           $l10n          The lesson title's date.
	 * @param LoggerInterface $logger        PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The asked lesson among the day's lessons, else the first, else none.
	 *
	 * @param array<int, array<string, mixed>> $sessions  The day's lessons.
	 * @param string|null                      $sessionId The asked lesson.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
	 */
	public function chosen(array $sessions, ?string $sessionId): ?array {
		foreach ($sessions as $session) {
			if ($this->idOf(row: $session) === $sessionId) {
				return $session;
			}
		}

		return ($sessions[0] ?? null);
	}//end chosen()

	/**
	 * A lesson's length in minutes, or null.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function lengthOf(array $session): ?int {
		$start = $this->moment(value: ($session['startsAt'] ?? null));
		$end = $this->moment(value: ($session['endsAt'] ?? null));
		if ($start === null || $end === null || $end <= $start) {
			return null;
		}

		return intdiv(($end->getTimestamp() - $start->getTimestamp()), 60);
	}//end lengthOf()

	/**
	 * Create the day's lesson for a group.
	 *
	 * @param array<string, mixed> $cohort The group.
	 * @param string               $date   The day.
	 * @param DateTimeZone         $zone   The caller's time zone.
	 *
	 * @return array<string, mixed> The created lesson.
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
	 */
	public function create(array $cohort, string $date, DateTimeZone $zone): array {
		$session = $this->sessionFor(cohort: $cohort, when: ['date' => $date, 'zone' => $zone]);

		$created = $this->objectService->saveObject(
			object: $session,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'session')),
			_rbac: false
		);
		$row = (array)$created->jsonSerialize();
		$row['id'] = $this->idOf(row: $row);
		if ($row['id'] === '') {
			$row['id'] = (string)$created->getUuid();
		}

		$this->logger->info('[RollCallLessons] Created the lesson {title} for a roll-call.', ['title' => $session['title']]);

		return array_merge($session, $row);
	}//end create()

	/**
	 * The lesson object to save for a group on a day.
	 *
	 * @param array<string, mixed> $cohort The group.
	 * @param array{date: string, zone: DateTimeZone} $when The day and the caller's time zone.
	 *
	 * @return array<string, mixed>
	 */
	private function sessionFor(array $cohort, array $when): array {
		$cohortId = $this->idOf(row: $cohort);
		$day = new DateTimeImmutable($when['date'] . 'T12:00:00', $when['zone']);
		[$start, $end] = $this->timesFor(cohortId: $cohortId, day: $day, zone: $when['zone']);

		return $this->withCourse(cohort: $cohort, session: [
			'cohortId' => $cohortId,
			'title' => (string)($cohort['name'] ?? '') . ', ' . $this->dayName(day: $day),
			'startsAt' => $this->isoAt(when: $when, time: $start),
			'endsAt' => $this->isoAt(when: $when, time: $end),
			'tenant_id' => (string)($cohort['tenant_id'] ?? ''),
		]);
	}//end sessionFor()

	/**
	 * A time (`H:i`) on the day, in the caller's zone, as an ISO 8601 string.
	 *
	 * @param array{date: string, zone: DateTimeZone} $when The day and the caller's time zone.
	 * @param string                                  $time The time, `H:i`.
	 *
	 * @return string
	 */
	private function isoAt(array $when, string $time): string {
		return (new DateTimeImmutable($when['date'] . 'T' . $time . ':00', $when['zone']))->format(DATE_ATOM);
	}//end isoAt()

	/**
	 * The lesson with the group's course, when the group has one.
	 *
	 * @param array<string, mixed> $cohort  The group.
	 * @param array<string, mixed> $session The lesson without a course.
	 *
	 * @return array<string, mixed>
	 */
	private function withCourse(array $cohort, array $session): array {
		if (is_string($cohort['courseId'] ?? null) === true && $cohort['courseId'] !== '') {
			$session['courseId'] = $cohort['courseId'];
		}

		return $session;
	}//end withCourse()

	/**
	 * The day in the user's language, for instance "donderdag 17 september 2026".
	 *
	 * IL10N::l() on Nextcloud 34 takes a mutable \DateTime; a DateTimeImmutable
	 * falls through to `(int)$data` and is formatted as 1 January 1970.
	 *
	 * @param DateTimeImmutable $day Noon of the day, in the caller's zone.
	 *
	 * @return string
	 */
	private function dayName(DateTimeImmutable $day): string {
		return (string)$this->l10n->l('date', new DateTime($day->format(DATE_ATOM), $day->getTimezone()), ['width' => 'full']);
	}//end dayName()

	/**
	 * The start and end time (`H:i`) of a new lesson.
	 *
	 * @param string            $cohortId The group.
	 * @param DateTimeImmutable $day      Noon of the day, in the caller's zone.
	 * @param DateTimeZone      $zone     The caller's time zone.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function timesFor(string $cohortId, DateTimeImmutable $day, DateTimeZone $zone): array {
		$earlier = $this->lessonsBefore(cohortId: $cohortId, day: $day);
		$model = ($earlier[0] ?? null);
		foreach ($earlier as $lesson) {
			$moment = $this->moment(value: $lesson['startsAt']);
			if ($moment !== null && $moment->setTimezone($zone)->format('N') === $day->format('N')) {
				$model = $lesson;
				break;
			}
		}

		$start = $this->moment(value: ($model['startsAt'] ?? null));
		$end = $this->moment(value: ($model['endsAt'] ?? null));
		if ($start === null || $end === null) {
			return [self::DEFAULT_START, self::DEFAULT_END];
		}

		return [$start->setTimezone($zone)->format('H:i'), $end->setTimezone($zone)->format('H:i')];
	}//end timesFor()

	/**
	 * The group's lessons in the weeks before a day, newest first.
	 *
	 * @param string            $cohortId The group.
	 * @param DateTimeImmutable $day      Noon of the day, in the caller's zone.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lessonsBefore(string $cohortId, DateTimeImmutable $day): array {
		$midnight = $day->setTime(0, 0);
		$lessons  = [];
		foreach ($this->findLessons(cohortId: $cohortId, midnight: $midnight) as $row) {
			$lesson = self::asLesson(row: $row);
			$start  = $this->startBefore(lesson: $lesson, midnight: $midnight);
			if (($lesson['cohortId'] ?? null) === $cohortId && $start !== null) {
				$lessons[] = ['at' => $start->getTimestamp()] + $lesson;
			}
		}

		usort($lessons, static fn (array $left, array $right): int => ($right['at'] <=> $left['at']));

		return $lessons;
	}//end lessonsBefore()

	/**
	 * The group's lessons in the model window before midnight, newest first,
	 * read without RBAC or tenancy.
	 *
	 * @param string            $cohortId The group.
	 * @param DateTimeImmutable $midnight The start of the day.
	 *
	 * @return array<int, mixed>
	 */
	private function findLessons(string $cohortId, DateTimeImmutable $midnight): array {
		return $this->objectService->findAll(
			config: [
				'filters' => self::lessonFilters(cohortId: $cohortId, midnight: $midnight),
				'sort' => ['startsAt' => 'DESC'],
				'limit' => 20,
			],
			_rbac: false,
			_multitenancy: false
		);
	}//end findLessons()

	/**
	 * The filters of the group's lessons in the model window before midnight.
	 *
	 * @param string            $cohortId The group.
	 * @param DateTimeImmutable $midnight The start of the day.
	 *
	 * @return array<string, mixed>
	 */
	private static function lessonFilters(string $cohortId, DateTimeImmutable $midnight): array {
		return [
			'register' => self::REGISTER,
			'schema' => 'session',
			'cohortId' => $cohortId,
			'startsAt' => ['lt' => $midnight->format(DATE_ATOM), 'gte' => $midnight->modify('-' . self::MODEL_DAYS . ' days')->format(DATE_ATOM)],
		];
	}//end lessonFilters()

	/**
	 * A row as a lesson array.
	 *
	 * @param mixed $row A row or an entity.
	 *
	 * @return array<mixed>
	 */
	private static function asLesson(mixed $row): array {
		if (is_array($row) === false) {
			return (array)$row->jsonSerialize();
		}

		return $row;
	}//end asLesson()

	/**
	 * The lesson's start when it lies before midnight, else null.
	 *
	 * @param array<mixed>      $lesson   The lesson.
	 * @param DateTimeImmutable $midnight The start of the day.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function startBefore(array $lesson, DateTimeImmutable $midnight): ?DateTimeImmutable {
		$start = $this->moment(value: ($lesson['startsAt'] ?? null));
		if ($start !== null && $start < $midnight) {
			return $start;
		}

		return null;
	}//end startBefore()
}//end class
