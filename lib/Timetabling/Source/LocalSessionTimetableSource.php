<?php

/**
 * Learniq Local Session Timetable Source
 *
 * Learniq's own `Session` schema as a timetable source: the fallback for a
 * school without planninq, and the home of sessions a teacher creates by hand.
 * Reads go through OpenRegister's ObjectService with multitenancy on and the
 * caller's RBAC off: `Session` is readable by staff groups only
 * (timetabling-visibility-rules), so learners read their lessons through
 * learniq's timetable endpoints, which decide access before they ask this
 * source (cohort membership for "My timetable", an RBAC read of the cohort
 * for the cohort page, the school's visibility policy for other timetables).
 * Sessions are fetched with a filter on the asked cohorts
 * (one query per chunk of ids), and rows of any other cohort are dropped. The window is applied
 * by the caller ({@see \OCA\Learniq\Service\TimetableProjector}), because the
 * same rows also back the same-day changes list, whatever their start time.
 *
 * @category Timetabling
 * @package  OCA\Learniq\Timetabling\Source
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
 * @spec openspec/specs/timetable-source/spec.md#requirement-a-resolver-picks-planninq-when-it-is-installed-req-001
 */

declare(strict_types=1);

namespace OCA\Learniq\Timetabling\Source;

use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads timetable sessions from learniq's own Session schema.
 *
 * @spec openspec/specs/timetable-source/spec.md#requirement-a-resolver-picks-planninq-when-it-is-installed-req-001
 */
class LocalSessionTimetableSource implements TimetableSource, ChangedSessionsSource {

	public const NAME = 'learniq';

	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * Ids per IN filter.
	 */
	private const MAX_IN_VALUES = 200;

	/**
	 * Turns one OpenRegister result into a plain array.
	 *
	 * @var ObjectRow
	 */
	private readonly ObjectRow $objectRow;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object query service (RBAC-scoped).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
		$this->objectRow = new ObjectRow();
	}//end __construct()

	/**
	 * The source's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/timetable-source/spec.md#requirement-a-resolver-picks-planninq-when-it-is-installed-req-001
	 */
	#[\Override]
	public function name(): string {
		return self::NAME;
	}//end name()

	/**
	 * Every Session of the given cohorts that overlaps the window: it starts
	 * before the window end and ends at or after the window start. Whatever
	 * the caller's window rule (starts inside, or overlaps), a lesson outside
	 * those bounds never counts, so the query cuts it; a long lesson that
	 * began before the window start and still runs into it is kept. Without
	 * the start bound a one-week timetable read every lesson of the year.
	 *
	 * @param array<int,string> $cohortIds Cohort UUIDs.
	 * @param string|null       $from      Inclusive window start (ISO 8601), or null for no cut.
	 * @param string|null       $to        Exclusive window end (ISO 8601), or null for no cut.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/timetable-source/spec.md#requirement-both-timetable-pages-read-through-the-adapter-req-005
	 */
	#[\Override]
	public function sessionsForCohorts(array $cohortIds, ?string $from, ?string $to): array {
		return $this->sessionsHolding(
			field: 'cohortId',
			ids: $cohortIds,
			filters: $this->endsFrom(from: $from) + $this->startsBefore(to: $to)
		);
	}//end sessionsForCohorts()

	/**
	 * The sessions of the given cohorts changed at or after a moment, whatever
	 * their date (today's change list carries a lesson cancelled today that
	 * falls in another week).
	 *
	 * @param array<int,string> $cohortIds Cohort UUIDs.
	 * @param string            $since     ISO 8601 moment.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
	 */
	#[\Override]
	public function sessionsChangedSince(array $cohortIds, string $since): array {
		return $this->sessionsHolding(field: 'cohortId', ids: $cohortIds, filters: ['changedAt' => ['gte' => $since]]);
	}//end sessionsChangedSince()

	/**
	 * The sessions whose field holds one of the ids, grouped per id in the
	 * asked order and sorted by start within each id. One query per chunk of
	 * ids (an IN filter; a single id stays an equality filter) instead of one
	 * per id: a teacher's eight-week timetable asked nine cohorts one by one.
	 * A repeated or empty id is skipped.
	 *
	 * @param string                $field   The session field the ids are matched on.
	 * @param array<int,string>     $ids     The wanted ids.
	 * @param array<string, mixed> $filters Further query filters.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/timetable-source/spec.md#requirement-both-timetable-pages-read-through-the-adapter-req-005
	 */
	private function sessionsHolding(string $field, array $ids, array $filters): array {
		$wanted = array_values(array_unique(array_filter($ids, static fn ($id): bool => $id !== '')));
		$byId   = [];
		foreach ($wanted as $id) {
			$byId[$id] = [];
		}

		foreach (array_chunk($wanted, self::MAX_IN_VALUES) as $chunk) {
			$match = $chunk;
			if (count($chunk) === 1) {
				$match = $chunk[0];
			}

			$results = $this->objectService->findAll(
				[
					'filters' => [
						'register' => self::LEARNIQ_REGISTER,
						'schema' => 'session',
						$field => $match,
					] + $filters,
					'sort' => ['startsAt' => 'ASC'],
				],
				_rbac: false
			);

			$asked = array_flip($chunk);
			foreach ($results as $row) {
				$data = $this->toArray(row: $row);
				$id   = (string) ($data[$field] ?? '');
				if (isset($asked[$id]) === false) {
					continue;
				}

				$data['source'] = self::NAME;
				$byId[$id][]    = $data;
			}
		}

		return array_merge([], ...array_values($byId));
	}//end sessionsHolding()

	/**
	 * The query filter that cuts the lessons that ended before the window start.
	 *
	 * A lesson overlaps the window only when it ends at or after its start
	 * (endsAt is required on Session), so a lesson that began before the
	 * window start and still runs into it is kept.
	 *
	 * @param string|null $from Inclusive window start (ISO 8601), or null.
	 *
	 * @return array<string,array<string,string>> Empty when there is no usable start.
	 */
	private function endsFrom(?string $from): array {
		if ($from === null || $from === '' || strtotime($from) === false) {
			return [];
		}

		return ['endsAt' => ['gte' => $from]];
	}//end endsFrom()

	/**
	 * The query filter that cuts the lessons starting at or after the window end.
	 *
	 * @param string|null $to Exclusive window end (ISO 8601), or null.
	 *
	 * @return array<string,array<string,string>> Empty when there is no usable end.
	 */
	private function startsBefore(?string $to): array {
		if ($to === null || $to === '' || strtotime($to) === false) {
			return [];
		}

		return ['startsAt' => ['lt' => $to]];
	}//end startsBefore()

	/**
	 * The Sessions the caller covers as substitute teacher (learniq#1134).
	 *
	 * A learniq Session's regular teachers come through its cohort, which the
	 * caller already reads. A substitute is often neither a teacher nor a
	 * learner of the cohort they cover, so those lessons are read here on
	 * `substituteTeacherId` (declared on Session). Only the covered lessons
	 * load, never the rest of that cohort's timetable. Each is marked
	 * `cover: true`. The window is left to the caller.
	 *
	 * @param string      $userId The caller's Nextcloud user id.
	 * @param string|null $from   Unused: the caller windows the rows.
	 * @param string|null $to     Unused: the caller windows the rows.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-substitute-teacher-sees-the-lessons-they-cover
	 */
	#[\Override]
	public function sessionsForTeacher(string $userId, ?string $from, ?string $to): array {
		unset($from, $to);

		if ($userId === '') {
			return [];
		}

		$results = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => 'session',
					'substituteTeacherId' => $userId,
				],
				'sort' => ['startsAt' => 'ASC'],
			],
			_rbac: false
		);

		$rows = [];
		foreach ($results as $row) {
			$data = $this->toArray(row: $row);
			// Defensive: never show a lesson another teacher covers.
			if ((string)($data['substituteTeacherId'] ?? '') !== $userId) {
				continue;
			}

			$data['cover'] = true;
			$data['source'] = self::NAME;
			$rows[] = $data;
		}

		return $rows;
	}//end sessionsForTeacher()

	/**
	 * The sessions of the given courses (electives) that overlap the window,
	 * from learniq's own `Session` objects: the same cut as
	 * sessionsForCohorts. Without it a one-week timetable or the elective
	 * slot list read every lesson of the year for each elective.
	 *
	 * @param array<int,string> $courseIds Course UUIDs.
	 * @param string|null       $from      Inclusive window start (ISO 8601), or null for no cut.
	 * @param string|null       $to        Exclusive window end (ISO 8601), or null for no cut.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/timetable-student-choice/spec.md#requirement-elective-sessions-in-the-personal-timetable
	 */
	#[\Override]
	public function sessionsForCourses(array $courseIds, ?string $from, ?string $to): array {
		return $this->sessionsHolding(
			field: 'courseId',
			ids: $courseIds,
			filters: $this->endsFrom(from: $from) + $this->startsBefore(to: $to)
		);
	}//end sessionsForCourses()

	/**
	 * Normalise an ObjectService row (entity or array) to a plain array.
	 *
	 * @param mixed $row The row returned by ObjectService::findAll.
	 *
	 * @return array<string,mixed>
	 */
	private function toArray(mixed $row): array {
		return $this->objectRow->asArray(object: $row);
	}//end toArray()
}//end class
