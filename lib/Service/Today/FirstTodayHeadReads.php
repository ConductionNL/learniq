<?php

/**
 * Learniq First Today Head Reads
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lists a head, a mentor and a school coach read on Today beside the
 * card: cancelled lessons, pupils to report, absence per year, the mentor
 * group's day and BPV hours per company.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * Answers the lists on Today beside the First today card.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */
class FirstTodayHeadReads {

	use GuardedRead;

	/**
	 * Today's groups and lessons, read once per request.
	 *
	 * @var FirstTodayProbe
	 */
	private readonly FirstTodayProbe $probe;

	/**
	 * Constructor.
	 *
	 * @param FirstTodayReader     $reader The reads behind each list, and the clock.
	 * @param FirstTodayPupilNames $names  The names of pupils a record points at.
	 * @param LoggerInterface      $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FirstTodayReader $reader,
		private readonly FirstTodayPupilNames $names,
		private readonly LoggerInterface $logger,
	) {
		$this->probe = new FirstTodayProbe(reader: $reader);
	}//end __construct()

	/**
	 * The lessons of today that are cancelled, one row per teacher, for a head's Today (board vaartveld/LqRoleC,
	 * Lesuitval vandaag).
	 *
	 * Read with the reader's own rights over every group she may open, so a head reads the whole school and a
	 * teacher only her own groups. Null when the read failed, so the page says so instead of showing no lessons.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, string|int>>, hours: int, teachers: int}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
	 */
	public function droppedFor(IUser $user, IL10N $l10n): ?array {
		return $this->loggedRead(
			failure: 'The lessons cancelled today could not be read',
			read: function () use ($user, $l10n): array {
				$context = $this->reader->contextFor(user: $user);

				return (new LessonsDroppedToday(l10n: $l10n))->rows(
					groups: $this->reader->droppedGroupsToday(context: $context),
					staff: $this->reader->staffByUser()
				);
			}
		);
	}//end droppedFor()

	/**
	 * The pupils the school must still report to the attendance officer, for a head's Today (board
	 * vaartveld/LqRoleC, Te melden bij leerplicht).
	 *
	 * The attendance flags are read with the reader's own rights; the pupils' names and groups without them (only
	 * those four fields, only for the flags she could read). Null when the read failed, so the page says so instead
	 * of showing nobody.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, pupils: int}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	public function toReportFor(IUser $user, IL10N $l10n): ?array {
		return $this->loggedRead(
			failure: 'The pupils to report on Today could not be read',
			read: function () use ($user, $l10n): array {
				$context = $this->reader->contextFor(user: $user);
				$flags   = $this->reader->rows(schema: 'attendance-flag', filters: ['lifecycle' => ['open', 'in-handling']]);
				$pupils  = array_map(static fn (array $flag): string => (string)($flag['learnerId'] ?? ''), $flags);

				return (new AbsenceToReport(l10n: $l10n))->rows(
					flags: $flags,
					pupils: $this->names->pupilNamesByUser(userIds: $pupils),
					staff: $this->reader->staffByUser(),
					zone: $context->zone()
				);
			}
		);
	}//end toReportFor()

	/**
	 * Absence and results per year of a programme, for a head's Today (board vaartveld/LqRoleC, Afwezigheid en
	 * resultaten per leerjaar).
	 *
	 * Over the groups the reader may open (as the head's tiles count them): present today, lesson hours without
	 * notice over four weeks, the average of the current final grades and the pupils with three or more
	 * insufficient final grades. Null when the read failed.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, mixed>>}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
	 */
	public function perYearFor(IUser $user, IL10N $l10n): ?array {
		return $this->loggedRead(
			failure: 'Absence and results per year could not be read',
			read: function () use ($user, $l10n): array {
				$context    = $this->reader->contextFor(user: $user);
				$groups     = $this->probe->groups(context: $context, own: false);
				$pupils     = (new MentorGroupFacts())->pupils(groups: $groups);
				$learnerIds = array_map('strval', array_keys($pupils));

				return (new YearOverview(l10n: $l10n))->rows(
					groups: $groups,
					programmes: $this->programmesById(),
					unexcused: $this->reader->unexcusedOf(learnerIds: $learnerIds),
					finalGrades: $this->gradesOf(learnerIds: $learnerIds, filters: ['current' => true]),
					fails: $this->gradesOf(learnerIds: $learnerIds, filters: ['passed' => false]),
					now: $context->now
				);
			}
		);
	}//end perYearFor()

	/**
	 * Every programme, keyed by its id (or uuid).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function programmesById(): array {
		$programmes = [];
		foreach ($this->reader->rows(schema: 'programme') as $programme) {
			$programmes[(string)($programme['id'] ?? ($programme['uuid'] ?? ''))] = $programme;
		}

		return $programmes;
	}//end programmesById()

	/**
	 * The final grades of the given pupils that match the filters. The year
	 * overview only counts the pupils of the groups the reader may open, so
	 * the read asks for those pupils instead of every final grade of the
	 * school (which also ran into the reader's row cap). No pupils, no read.
	 *
	 * @param list<string>         $learnerIds The pupils.
	 * @param array<string, mixed> $filters    Further field filters.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
	 */
	private function gradesOf(array $learnerIds, array $filters): array {
		if ($learnerIds === []) {
			return [];
		}

		return $this->reader->rows(schema: 'final-grade', filters: $filters + ['learnerId' => $learnerIds]);
	}//end gradesOf()

	/**
	 * The lessons of today of the groups the signed-in mentor mentors that she should know about, for Today in my
	 * mentor group: the ones she teaches, cancelled ones, moved ones and ones a substitute teaches.
	 *
	 * Null when the read failed, so the page says so instead of showing a quiet day.
	 *
	 * @param IUser $user The mentor.
	 * @param IL10N $l10n The mentor's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, groupName: string}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function groupDayFor(IUser $user, IL10N $l10n): ?array {
		return $this->loggedRead(
			failure: 'Today in my mentor group could not be read',
			read: function () use ($user, $l10n): array {
				$context = $this->reader->contextFor(user: $user);
				$uid = $context->uid();
				$groups = [];
				$learnerIds = [];
				foreach ($this->reader->mentorGroupsToday(context: $context) as $group) {
					$cohort = (array)($group['cohort'] ?? []);
					$group['subjectTeachers'] = $this->reader->subjectTeachersOf(cohortId: (string)($cohort['id'] ?? ($cohort['uuid'] ?? '')));
					$groups[] = $group;
					foreach ((array)($cohort['learnerIds'] ?? []) as $learnerId) {
						if (is_string($learnerId) === true && $learnerId !== '') {
							$learnerIds[$learnerId] = $learnerId;
						}
					}
				}

				return (new GroupDayToday(l10n: $l10n))->rows(
					groups: $groups,
					profiles: $this->reader->profilesOf(learnerIds: array_values($learnerIds)),
					uid: $uid
				);
			}
		);
	}//end groupDayFor()

	/**
	 * The hours of the user's BPV students that wait for their company, per company, or null when they could not be read.
	 *
	 * @param IUser $user The caller, as school coach.
	 *
	 * @return array<string, mixed>|null `companies`, the longest waiting first (PlacementFacts::hoursPerCompany()).
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 */
	public function hoursPerCompanyFor(IUser $user): ?array {
		return $this->loggedRead(
			failure: 'The BPV hours on Today could not be read',
			read: function () use ($user): array {
				$context = $this->reader->contextFor(user: $user);
				$placements = $this->reader->rows(schema: 'bpv-placement', filters: ['schoolCoachId' => $context->uid()]);
				if ($placements === []) {
					return ['companies' => []];
				}

				return [
					'companies' => (new PlacementFacts())->hoursPerCompany(
						bpv: [
							'placements' => $placements,
							'weeks' => $this->reader->rows(schema: 'bpv-hour-week', filters: ['lifecycle' => 'submitted']),
						],
						context: $context
					),
				];
			}
		);
	}//end hoursPerCompanyFor()

	/**
	 * The logger a failed read is written to.
	 *
	 * @return LoggerInterface
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) GuardedRead calls it.
	 */
	#[\Override]
	private function failureLogger(): LoggerInterface {
		return $this->logger;
	}//end failureLogger()
}//end class
