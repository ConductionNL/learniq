<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-students-exam-progress-reads-in-words
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Exam;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Keuzedeel\KeuzedeelRules;
use OCA\Learniq\Service\Keuzedeel\KeuzedeelStore;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes a student's exam progress, next sitting and keuzedeel line onto her
 * learner profile (the page's "Examens en keuzedelen" block).
 *
 * Reads her programme enrolment, its curriculum plan, her grade entries and
 * the planned sittings of her cohorts, derives the lines with ExamProgress
 * and saves them only when they differ. Never fatal to the write that
 * triggered it.
 *
 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T4
 */
class ExamProgressRestamp {

	/**
	 * The learniq register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'learniq';

	/**
	 * The fields this restamp writes on the profile.
	 *
	 * @var list<string>
	 */
	public const FIELDS = [
		'examComponentsPassed',
		'examComponentsTotal',
		'examProgressLabel',
		'nextExamSittingId',
		'nextExamLabel',
		'keuzedeelLabel'
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads the student's records and writes the profile.
	 * @param LoggerInterface $logger        Logs a failed restamp.
	 * @param ExamProgress    $progress      Derives the lines.
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T4
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly ExamProgress $progress = new ExamProgress(),
	) {
	}//end __construct()

	/**
	 * Restamp the student with this Nextcloud user id.
	 *
	 * @param string                 $learnerUserId The student's user id.
	 * @param DateTimeImmutable|null $now           The moment; now when null.
	 *
	 * @return bool True when the profile was written.
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T4
	 */
	public function restamp(string $learnerUserId, ?DateTimeImmutable $now = null): bool {
		if ($learnerUserId === '') {
			return false;
		}

		try {
			return $this->restampProfile(learnerUserId: $learnerUserId, now: $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')));
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ExamProgressRestamp] The exam progress of {user} could not be written: {msg}',
				['user' => $learnerUserId, 'msg' => $exception->getMessage()]
			);
			return false;
		}//end try
	}//end restamp()

	/**
	 * Write the exam progress copies onto the learner's profile when they changed.
	 *
	 * @param string            $learnerUserId The learner's Nextcloud user id.
	 * @param DateTimeImmutable $now           The moment.
	 *
	 * @return bool Whether the profile was written.
	 */
	private function restampProfile(string $learnerUserId, DateTimeImmutable $now): bool {
		$profile = $this->first(schema: 'learner-profile', filters: ['ncUserId' => $learnerUserId]);
		if ($profile === null) {
			return false;
		}

		$copies = $this->copies(learnerUserId: $learnerUserId, now: $now);
		if (self::differs(profile: $profile, copies: $copies) === false) {
			return false;
		}

		$this->writeProfile(profile: $profile, copies: $copies);
		return true;
	}//end restampProfile()

	/**
	 * Write the profile back with its derived copies.
	 *
	 * @param array<string, mixed> $profile The stored learner profile.
	 * @param array<string, mixed> $copies  The freshly derived copies.
	 *
	 * @return void
	 */
	private function writeProfile(array $profile, array $copies): void {
		$uuid   = (string) ($profile['id'] ?? ($profile['uuid'] ?? ''));
		$object = array_merge($profile, $copies);
		unset($object['@self'], $object['id']);
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'learner-profile'), uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end writeProfile()

	/**
	 * The derived copies for one student.
	 *
	 * @param string            $learnerUserId The student.
	 * @param DateTimeImmutable $now           The moment.
	 *
	 * @return array<string, mixed>
	 */
	private function copies(string $learnerUserId, DateTimeImmutable $now): array {
		$enrolments = $this->rows(schema: 'enrolment', filters: ['learnerId' => $learnerUserId]);
		$active     = array_filter(
			$enrolments,
			static fn (array $enrolment): bool => in_array($enrolment['lifecycle'] ?? null, ['withdrawn', 'failed'], true) === false
		);
		$cohortIds  = self::filledValues(rows: $active, key: 'cohortId');
		$programmes = self::filledValues(rows: $active, key: 'programmeId');
		$plan       = $this->firstPlan(programmeIds: $programmes);

		$entries  = $this->rows(schema: 'grade-entry', filters: ['learnerId' => $learnerUserId]);
		$sittings = $this->plannedSittings(cohortIds: $cohortIds);

		$keuzedelen = new KeuzedeelStore(objectService: $this->objectService);
		$line       = (new KeuzedeelRules())->line(
			offers: $keuzedelen->offersFor(learnerUserId: $learnerUserId),
			mine: $keuzedelen->choices(filters: ['learnerId' => $learnerUserId]),
			now: $now
		);

		return $this->progress->derive(plan: $plan, entries: $entries, sittings: $sittings, now: $now) + ['keuzedeelLabel' => $line];
	}//end copies()

	/**
	 * The non-empty string values one key holds across rows, in row order.
	 *
	 * @param array<array<string, mixed>> $rows The rows.
	 * @param string                      $key  The key to read.
	 *
	 * @return list<string>
	 */
	private static function filledValues(array $rows, string $key): array {
		$values = [];
		foreach ($rows as $row) {
			$value = $row[$key] ?? null;
			if (is_string($value) === true && $value !== '') {
				$values[] = $value;
			}
		}

		return $values;
	}//end filledValues()

	/**
	 * The planned sittings of the cohorts, each with its exam code.
	 *
	 * @param list<string> $cohortIds The student's cohorts.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function plannedSittings(array $cohortIds): array {
		if ($cohortIds === []) {
			return [];
		}

		$sittings = [];
		foreach ($this->rows(schema: 'exam-sitting', filters: ['lifecycle' => 'planned']) as $sitting) {
			if (array_intersect((array) ($sitting['cohortIds'] ?? []), $cohortIds) !== []) {
				$sitting['examCode'] = $this->examCode(assessmentId: (string) ($sitting['assessmentId'] ?? ''));
				$sittings[] = $sitting;
			}
		}

		return $sittings;
	}//end plannedSittings()

	/**
	 * The first non-empty curriculum plan among the programmes, in order, or an empty plan.
	 *
	 * @param list<string> $programmeIds The programmes of the active enrolments.
	 *
	 * @return array<string, mixed>
	 */
	private function firstPlan(array $programmeIds): array {
		foreach ($programmeIds as $programmeId) {
			$plan = $this->planOf(programmeId: $programmeId);
			if ($plan !== []) {
				return $plan;
			}
		}

		return [];
	}//end firstPlan()

	/**
	 * The curriculum plan of a programme.
	 *
	 * @param string $programmeId The programme.
	 *
	 * @return array<string, mixed>
	 */
	private function planOf(string $programmeId): array {
		$programme = $this->first(schema: 'programme', filters: [], ids: [$programmeId]);
		$planId    = $programme['curriculumPlanId'] ?? null;
		if (is_string($planId) === false || $planId === '') {
			return [];
		}

		return $this->first(schema: 'curriculum-plan', filters: [], ids: [$planId]) ?? [];
	}//end planOf()

	/**
	 * The code a sitting's exam reads as: the assessment's title.
	 *
	 * @param string $assessmentId The assessment.
	 *
	 * @return string
	 */
	private function examCode(string $assessmentId): string {
		if ($assessmentId === '') {
			return '';
		}

		return trim((string) (($this->first(schema: 'exam', filters: [], ids: [$assessmentId]) ?? [])['title'] ?? ''));
	}//end examCode()

	/**
	 * Whether any copy differs from the profile.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param array<string, mixed> $copies  The derived copies.
	 *
	 * @return bool
	 */
	private static function differs(array $profile, array $copies): bool {
		foreach ($copies as $key => $value) {
			if (($profile[$key] ?? null) !== $value) {
				return true;
			}
		}

		return false;
	}//end differs()

	/**
	 * The first row of a schema matching the filters (and ids).
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 * @param list<string>         $ids     Restrict to these ids.
	 *
	 * @return array<string, mixed>|null
	 */
	private function first(string $schema, array $filters, array $ids = []): ?array {
		foreach ($this->rows(schema: $schema, filters: $filters, ids: $ids) as $row) {
			if ($ids === [] || in_array((string) ($row['id'] ?? ($row['uuid'] ?? '')), $ids, true) === true) {
				return $row;
			}
		}

		return null;
	}//end first()

	/**
	 * The rows of a schema matching the filters, as arrays.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 * @param list<string>         $ids     Restrict to these ids.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters, array $ids = []): array {
		$config = ['filters' => ['register' => self::REGISTER, 'schema' => $schema] + $filters, 'limit' => 5000];
		if ($ids !== []) {
			$config['ids'] = $ids;
		}

		$rows = [];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $row) {
			$data = self::rowData(row: $row);
			if (self::matches(data: $data, filters: $filters) === true) {
				$rows[] = $data;
			}
		}

		return $rows;
	}//end rows()

	/**
	 * A found row as an array.
	 *
	 * @param mixed $row An array or a serialisable object.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowData(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		return (array) $row->jsonSerialize();
	}//end rowData()

	/**
	 * Whether a row holds exactly the filtered value in every filtered field.
	 *
	 * @param array<string, mixed> $data    The row.
	 * @param array<string, mixed> $filters The field filters.
	 *
	 * @return bool
	 */
	private static function matches(array $data, array $filters): bool {
		foreach ($filters as $field => $value) {
			if (($data[$field] ?? null) !== $value) {
				return false;
			}
		}

		return true;
	}//end matches()
}//end class
