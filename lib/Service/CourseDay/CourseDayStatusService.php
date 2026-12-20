<?php

/**
 * Learniq CourseDayStatusService
 *
 * Re-derives a course day's status from what is stored: its bookings and
 * enrolments, its sessions' dates and the provider's decision, and writes it
 * back only when it moved.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CourseDay
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CourseDay;

use OCA\Learniq\Kernel\Contracts\CourseDayStatusServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Keeps `cohort.dayStatus` in step with the day's facts.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */
class CourseDayStatusService implements CourseDayStatusServiceInterface {
	use CourseDayRows;

	/**
	 * The register.
	 *
	 * @var string
	 */
	private const REGISTER = 'learniq';



	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService The OpenRegister object service.
	 * @param ITimeFactory  $time          The clock.
	 * @param CourseDayFacts $facts        The readings of a day's rows.
	 * @param CourseDayPlaces|null $places The day's places, built from the others when null.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ITimeFactory $time,
		private readonly CourseDayFacts $facts = new CourseDayFacts(),
		private ?CourseDayPlaces $places = null,
	) {
		$this->places = ($places ?? new CourseDayPlaces(objectService: $objectService, time: $time, facts: $facts));
	}//end __construct()

	/**
	 * Re-derive one course day and store its status when it moved.
	 *
	 * A cohort that is no course day (no `courseId`) is left alone.
	 *
	 * @param string $cohortId The cohort uuid.
	 *
	 * @return string|null The status, or null when the cohort is not a course day or is gone.
	 *
	 * @throws \Throwable When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	#[\Override]
	public function restamp(string $cohortId): ?string {
		$cohort = $this->courseDay(cohortId: $cohortId);
		if ($cohort === null) {
			return null;
		}

		$facts = $this->facts(cohort: $cohort, cohortId: $cohortId);
		$move  = self::standingMove(move: ($cohort['dayStatusMove'] ?? null), fingerprint: self::fingerprint(facts: $facts));
		$next  = [
			'dayStatus' => ($move['status'] ?? (new CourseDayStatus())->derive(facts: $facts)),
			'dayStatusMove' => $move,
			'dayDate' => $facts['dayDate'],
		];

		$changes = $this->restampChanges(cohort: $cohort, next: $next);
		if ($changes !== null) {
			$this->save(cohort: $cohort, cohortId: $cohortId, changes: $changes);
		}

		return $next['dayStatus'];
	}//end restamp()

	/**
	 * The changes a re-derivation stores, or null when nothing moved.
	 *
	 * A standing manual move is kept; one whose facts changed is cleared.
	 *
	 * @param array<string, mixed>                                                     $cohort The course day.
	 * @param array{dayStatus: string, dayStatusMove: array|null, dayDate: string|null} $next   The status, the standing move and the day's date.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	private function restampChanges(array $cohort, array $next): ?array {
		if (self::isSettled(cohort: $cohort, next: $next) === true) {
			return null;
		}

		$from    = ($cohort['dayStatus'] ?? null);
		$status  = $next['dayStatus'];
		$changes = ['dayStatus' => $status];
		if (($cohort['dayStatusMove'] ?? null) !== null) {
			$changes['dayStatusMove'] = $next['dayStatusMove'];
		}

		// The day's date, from its sessions, for the course days calendar.
		if (($cohort['dayDate'] ?? null) !== $next['dayDate']) {
			$changes['dayDate'] = $next['dayDate'];
		}

		if ($from !== $status) {
			$changes['dayStatusLog'] = $this->withLog(cohort: $cohort, entry: ['kind' => 'derived', 'from' => $from, 'to' => $status, 'by' => null]);
		}

		return $changes;
	}//end restampChanges()

	/**
	 * Whether the stored status already holds and no stale move needs clearing.
	 *
	 * @param array<string, mixed>                                                     $cohort The course day.
	 * @param array{dayStatus: string, dayStatusMove: array|null, dayDate: string|null} $next   The status, the standing move and the day's date.
	 *
	 * @return bool
	 */
	private static function isSettled(array $cohort, array $next): bool {
		$hadMove = ($cohort['dayStatusMove'] ?? null) !== null;
		$sameDay = ($cohort['dayDate'] ?? null) === $next['dayDate'];

		return $sameDay === true && ($cohort['dayStatus'] ?? null) === $next['dayStatus'] && ($hadMove === false || $next['dayStatusMove'] !== null);
	}//end isSettled()

	/**
	 * Move a course day to a status by hand, as a drag on the board does.
	 *
	 * The move is logged and lasts until the next change to the day's facts
	 * (bookings, enrolments, sessions, minimum, maximum, decision or the day
	 * passing); then the derived status takes over again.
	 *
	 * @param string $cohortId The cohort uuid.
	 * @param string $status   One of {@see CourseDayStatus::ALL}.
	 * @param string $userId   Who moved it.
	 *
	 * @return string The status.
	 *
	 * @throws CourseDayException When the status is unknown or the cohort is no course day.
	 * @throws \Throwable         When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	#[\Override]
	public function move(string $cohortId, string $status, string $userId): string {
		if (in_array($status, CourseDayStatus::ALL, true) === false) {
			throw new CourseDayException(message: 'Unknown course day status.', status: 400);
		}

		$cohort = $this->requireCourseDay(cohortId: $cohortId);
		$from   = ($cohort['dayStatus'] ?? null);
		$log    = $this->withLog(cohort: $cohort, entry: ['kind' => 'manual', 'from' => $from, 'to' => $status, 'by' => $userId]);
		$moved  = [
			'status' => $status,
			'from' => $from,
			'movedBy' => $userId,
			'movedAt' => end($log)['at'],
			'facts' => self::fingerprint(facts: $this->facts(cohort: $cohort, cohortId: $cohortId)),
		];
		$this->save(cohort: $cohort, cohortId: $cohortId, changes: ['dayStatus' => $status, 'dayStatusMove' => $moved, 'dayStatusLog' => $log]);

		return $status;
	}//end move()

	/**
	 * Record the provider's go/no-go decision on a course day and re-derive it.
	 *
	 * @param string      $cohortId The cohort uuid.
	 * @param string|null $decision `go`, `no-go`, or null to undo the decision.
	 * @param string      $userId   Who decided.
	 *
	 * @return string The status after the decision.
	 *
	 * @throws CourseDayException When the decision is unknown or the cohort is no course day.
	 * @throws \Throwable         When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	#[\Override]
	public function decide(string $cohortId, ?string $decision, string $userId): string {
		self::assertDecision(decision: $decision);
		$cohort = $this->requireCourseDay(cohortId: $cohortId);
		if ($this->facts->decision(value: ($cohort['goDecision'] ?? null)) !== $decision) {
			$entry = ['kind' => 'decision', 'from' => ($cohort['goDecision'] ?? null), 'to' => $decision, 'by' => $userId];
			$this->save(
				cohort: $cohort,
				cohortId: $cohortId,
				changes: ['goDecision' => $decision, 'dayStatusLog' => $this->withLog(cohort: $cohort, entry: $entry)]
			);
		}

		return (string)$this->restamp(cohortId: $cohortId);
	}//end decide()

	/**
	 * Refuse a decision that is neither go, no-go nor null.
	 *
	 * @param string|null $decision The decision.
	 *
	 * @return void
	 *
	 * @throws CourseDayException 400 on any other value.
	 */
	private static function assertDecision(?string $decision): void {
		if ($decision !== null && $decision !== 'go' && $decision !== 'no-go') {
			throw new CourseDayException(message: 'A decision is go or no-go.', status: 400);
		}
	}//end assertDecision()

	/**
	 * The other days of the same course that are still to come and have places.
	 *
	 * @param string $cohortId The cohort uuid.
	 *
	 * @return list<array{id: string, name: string, date: string|null, free: int|null}> Earliest first; free is null without a maximum.
	 *
	 * @throws CourseDayException When the cohort is no course day.
	 * @throws \Throwable         When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	#[\Override]
	public function alternatives(string $cohortId): array {
		$cohort = $this->requireCourseDay(cohortId: $cohortId);

		return $this->places->alternatives(courseId: (string)$cohort['courseId'], cohortId: $cohortId);
	}//end alternatives()

	/**
	 * Move the participants of a cancelled course day to another day of the
	 * same course: its open bookings and the enrolments holding a place.
	 *
	 * @param string $cohortId The cancelled day.
	 * @param string $targetId The day to move them to.
	 * @param string $userId   Who moved them.
	 *
	 * @return array{bookings: int, enrolments: int, targetId: string} What moved.
	 *
	 * @throws CourseDayException When the day is not cancelled, the target is not another coming
	 *                            day of the same course, or it lacks the places.
	 * @throws \Throwable         When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	#[\Override]
	public function moveParticipants(string $cohortId, string $targetId, string $userId): array {
		$cohort = $this->requireCourseDay(cohortId: $cohortId);
		if ($this->facts->decision(value: ($cohort['goDecision'] ?? null)) !== 'no-go') {
			throw new CourseDayException(message: 'Only the participants of a day that does not go ahead are moved.', status: 409);
		}

		$this->assertRoomOn(cohortId: $cohortId, targetId: $targetId);
		$route      = ['from' => $cohortId, 'to' => $targetId];
		$bookings   = $this->places->moveRows(schema: 'course-booking', route: $route);
		$enrolments = $this->places->moveRows(schema: 'enrolment', route: $route);

		$entry = ['kind' => 'participants-moved', 'from' => $cohortId, 'to' => $targetId, 'by' => $userId];
		$this->save(cohort: $cohort, cohortId: $cohortId, changes: ['dayStatusLog' => $this->withLog(cohort: $cohort, entry: $entry)]);
		$this->restamp(cohortId: $cohortId);
		$this->restamp(cohortId: $targetId);

		return ['bookings' => $bookings, 'enrolments' => $enrolments, 'targetId' => $targetId];
	}//end moveParticipants()

	/**
	 * Refuse a target that is no coming day of the same course or has too few places.
	 *
	 * @param string $cohortId The day the participants leave.
	 * @param string $targetId The day they go to.
	 *
	 * @return void
	 *
	 * @throws CourseDayException 409 when the target cannot take them.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	private function assertRoomOn(string $cohortId, string $targetId): void {
		$target = $this->places->dayById(days: $this->alternatives(cohortId: $cohortId), id: $targetId);
		if ($target === null) {
			throw new CourseDayException(message: 'Choose another coming day of the same course with places.', status: 409);
		}

		if ($target['free'] !== null && $this->places->placesTaken(cohortId: $cohortId) > $target['free']) {
			throw new CourseDayException(message: 'The chosen day has too few places for every participant.', status: 409);
		}
	}//end assertRoomOn()

	/**
	 * The places taken on a course day, as the status counts them.
	 *
	 * @param string $cohortId The cohort uuid.
	 *
	 * @return int
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-trainer-registers-attendance-per-part-of-the-day
	 */
	public function placesTakenOn(string $cohortId): int {
		return $this->places->placesTaken(cohortId: $cohortId);
	}//end placesTakenOn()

	/**
	 * The arguments of {@see (new CourseDayStatus())->derive()} for a course day.
	 *
	 * @param array<string, mixed> $cohort   The cohort row.
	 * @param string               $cohortId The cohort uuid.
	 *
	 * @return array{
	 *     participants: int, capacity: int|null, minimum: int|null, decision: string|null,
	 *     dayDate: string|null, today: string, openResults: bool
	 * }
	 */
	private function facts(array $cohort, string $cohortId): array {
		$enrolments = $this->many(schema: 'enrolment', filters: ['cohortId' => $cohortId]);

		return [
			'participants' => $this->participants(
				bookings: $this->many(schema: 'course-booking', filters: ['cohortId' => $cohortId]),
				enrolments: $enrolments
			),
			'capacity' => $this->facts->intOrNull(value: $cohort['capacity'] ?? null),
			'minimum' => $this->facts->intOrNull(value: $cohort['minParticipants'] ?? null),
			'decision' => $this->facts->decision(value: $cohort['goDecision'] ?? null),
			'dayDate' => $this->facts->lastDay(sessions: $this->many(schema: 'session', filters: ['cohortId' => $cohortId])),
			'today' => $this->time->getDateTime()->format('Y-m-d'),
			'openResults' => $this->facts->hasOpenResults(enrolments: $enrolments),
		];
	}//end facts()

	/**
	 * A fingerprint of the facts a status derives from. Today counts only as
	 * whether the day has passed, so a manual move outlives a new date but not
	 * the day itself.
	 *
	 * @param array<string, mixed> $facts The facts from {@see self::facts()}.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public static function fingerprint(array $facts): string {
		$past = (new CourseDayStatus())->isPast(facts: $facts);
		unset($facts['today']);
		$facts['past'] = $past;
		ksort($facts);

		return hash('sha256', (string)json_encode($facts));
	}//end fingerprint()

	/**
	 * The stored manual move when it still stands, else null.
	 *
	 * @param mixed  $move        The stored `dayStatusMove`.
	 * @param string $fingerprint The facts' fingerprint now.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function standingMove(mixed $move, string $fingerprint): ?array {
		if (is_array($move) === false
			|| in_array(($move['status'] ?? null), CourseDayStatus::ALL, true) === false
			|| ($move['facts'] ?? null) !== $fingerprint
		) {
			return null;
		}

		return $move;
	}//end standingMove()

	/**
	 * The log with one entry added, keeping the latest fifty.
	 *
	 * @param mixed                $log   The stored `dayStatusLog`.
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function logged(mixed $log, array $entry): array {
		$entries = [];
		if (is_array($log) === true) {
			$entries = array_values(array_filter($log, 'is_array'));
		}

		$entries[] = $entry;

		return array_slice($entries, -50);
	}//end logged()

	/**
	 * The cohort's status log with one entry added, stamped now.
	 *
	 * @param array<string, mixed> $cohort The course day.
	 * @param array<string, mixed> $entry  The entry, without its time.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function withLog(array $cohort, array $entry): array {
		$entry['at'] = $this->now();

		return self::logged(log: ($cohort['dayStatusLog'] ?? null), entry: $entry);
	}//end withLog()

	/**
	 * Now, as an ISO 8601 timestamp.
	 *
	 * @return string
	 */
	private function now(): string {
		return $this->time->getDateTime()->format(DATE_ATOM);
	}//end now()

	/**
	 * The cohort when it is a course day (it has a course), else null.
	 *
	 * @param string $cohortId The cohort uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function courseDay(string $cohortId): ?array {
		$cohort = $this->one(schema: 'cohort', id: $cohortId);
		if ($cohort === null || (string)($cohort['courseId'] ?? '') === '') {
			return null;
		}

		return $cohort;
	}//end courseDay()

	/**
	 * The course day, or a 404 refusal.
	 *
	 * @param string $cohortId The cohort uuid.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws CourseDayException When the cohort is gone or no course day.
	 */
	private function requireCourseDay(string $cohortId): array {
		$cohort = $this->courseDay(cohortId: $cohortId);
		if ($cohort === null) {
			throw new CourseDayException(message: 'Course day not found.', status: 404);
		}

		return $cohort;
	}//end requireCourseDay()

	/**
	 * Write fields onto a cohort.
	 *
	 * @param array<string, mixed> $cohort   The cohort row.
	 * @param string               $cohortId The cohort uuid.
	 * @param array<string, mixed> $changes  The fields to write.
	 *
	 * @return void
	 */
	private function save(array $cohort, string $cohortId, array $changes): void {
		$this->objectService->saveObject(
			object: array_merge($cohort, $changes),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'cohort'),
				uuid: $cohortId
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * The places taken: each enrolment once, and each open booking for its
	 * places or for its enrolments, whichever is more.
	 *
	 * @param list<array<string, mixed>> $bookings   The day's company bookings.
	 * @param list<array<string, mixed>> $enrolments The day's enrolments.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	#[\Override]
	public function participants(array $bookings, array $enrolments): int {
		return $this->facts->participants(bookings: $bookings, enrolments: $enrolments);
	}//end participants()
}//end class
