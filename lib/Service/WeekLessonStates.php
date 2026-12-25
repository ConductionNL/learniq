<?php

/**
 * Learniq Week Lesson States
 *
 * What each lesson of a teacher's week says on the week grid: whether its
 * register is filled in, and whether it holds a test. Board vaartveld/LqBoard
 * draws today's started lessons with "Ingevuld" or "Nog invullen" and a lesson
 * with a test with "SO". The register state is given only for a lesson the
 * caller teaches (the projector's `canAddNote`), started and of today; the
 * reads go past OpenRegister's rights like the register's own reads, because
 * the caller's access was settled when her lessons were resolved.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Attendance\RollCallReader;
use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Adds `register` and `test` to the week's projected lessons.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
class WeekLessonStates {

	private const REGISTER = 'learniq';

	/**
	 * Upper bound of the week's tests read at once.
	 */
	private const MAX_TESTS = 500;

	/**
	 * Rows as arrays.
	 *
	 * @var ObjectRow
	 */
	private ObjectRow $objectRow;

	/**
	 * The register's reads.
	 *
	 * @var RollCallReader
	 */
	private readonly RollCallReader $register;

	/**
	 * Constructor.
	 *
	 * @param ObjectService       $objectService OpenRegister's object service.
	 * @param RollCallReader|null $register      The register's reads (saved marks per lesson); by default
	 *                                           a RollCallReader on the same object access.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		?RollCallReader $register=null,
	) {
		$this->register  = ($register ?? new RollCallReader(objectService: $objectService));
		$this->objectRow = new ObjectRow();
	}//end __construct()

	/**
	 * The lessons with `register` ('filled', 'open' or '') and `test` (bool).
	 *
	 * A read that fails leaves the lessons as they were, so the week still shows.
	 *
	 * @param array<int,array<string,mixed>> $sessions The projected lessons.
	 * @param DateTimeImmutable              $now      Now.
	 * @param DateTimeZone                   $zone     The zone that decides which day is today.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
	 */
	public function annotate(array $sessions, DateTimeImmutable $now, DateTimeZone $zone): array {
		try {
			$tests = $this->testedSessionIds(sessions: $sessions);
		} catch (Throwable) {
			$tests = [];
		}

		$today = $now->setTimezone($zone)->format('Y-m-d');
		foreach ($sessions as $index => $session) {
			$id = (string) ($session['id'] ?? '');
			$sessions[$index]['test'] = ($id !== '' && isset($tests[$id]) === true && ($session['lifecycle'] ?? '') !== 'cancelled');
			$sessions[$index]['register'] = $this->registerOf(session: $session, now: $now, today: $today, zone: $zone);
		}

		return $sessions;
	}//end annotate()

	/**
	 * 'filled' when a started lesson of today that she teaches has saved marks, 'open' when it has none, else ''.
	 *
	 * @param array<string,mixed> $session The lesson.
	 * @param DateTimeImmutable   $now     Now.
	 * @param string              $today   Today as Y-m-d in the zone.
	 * @param DateTimeZone        $zone    The zone.
	 *
	 * @return string
	 */
	private function registerOf(array $session, DateTimeImmutable $now, string $today, DateTimeZone $zone): string {
		if (($session['canAddNote'] ?? false) !== true || ($session['lifecycle'] ?? '') === 'cancelled') {
			return '';
		}

		$starts = strtotime((string) ($session['startsAt'] ?? ''));
		if ($starts === false || $starts > $now->getTimestamp()) {
			return '';
		}

		if ((new DateTimeImmutable('@'.$starts))->setTimezone($zone)->format('Y-m-d') !== $today) {
			return '';
		}

		try {
			$marks = $this->register->recordsOf(sessionId: (string) ($session['id'] ?? ''));
		} catch (Throwable) {
			return '';
		}

		foreach ($marks as $mark) {
			if ((string) ($mark['status'] ?? '') !== '') {
				return 'filled';
			}
		}

		return 'open';
	}//end registerOf()

	/**
	 * The ids of the week's lessons that hold a test: a published assignment
	 * on that lesson that counts in a plan (curriculumPlanComponentId), as Today reads it.
	 *
	 * @param array<int,array<string,mixed>> $sessions The projected lessons.
	 *
	 * @return array<string,true>
	 */
	private function testedSessionIds(array $sessions): array {
		$ids = array_values(
			array_filter(
				array_map(static fn (array $session): string => (string) ($session['id'] ?? ''), $sessions),
				static fn (string $id): bool => $id !== ''
			)
		);
		if ($ids === []) {
			return [];
		}

		$rows = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => 'assignment', 'lifecycle' => 'published', 'sessionId' => $ids],
				'limit'   => self::MAX_TESTS,
			],
			_rbac: false,
			_multitenancy: false
		);

		$tested = [];
		foreach ($rows as $row) {
			$assignment = $this->objectRow->asArray(object: $row);
			$sessionId  = (string) ($assignment['sessionId'] ?? '');
			if ($sessionId !== '' && in_array($sessionId, $ids, true) === true && (string) ($assignment['curriculumPlanComponentId'] ?? '') !== '') {
				$tested[$sessionId] = true;
			}
		}

		return $tested;
	}//end testedSessionIds()
}//end class
