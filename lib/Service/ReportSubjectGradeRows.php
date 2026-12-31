<?php

/**
 * Learniq ReportSubjectGradeRows
 *
 * A pupil's latest published report card as one row per subject
 * (`report-subject-grade`), so the parent portal can draw a bar per subject.
 * Portaliq lists rows of a collection; a report card keeps its subjects in
 * one nested `subjectGrades` list, which a list block cannot split. The
 * report card itself is never written.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-latest-report-reads-as-one-bar-per-subject
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\ReportSubjectGradeRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Writes and replaces the per-subject rows of a published report card.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-latest-report-reads-as-one-bar-per-subject
 */
class ReportSubjectGradeRows implements ReportSubjectGradeRowsInterface {

	private const REGISTER = 'learniq';

	public const SCHEMA = 'report-subject-grade';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads the names and writes the rows.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * The rows of one report card, without writing anything.
	 *
	 * One row per subject that has a name, in the card's order. The caption
	 * ("Rapport 2 · juni 2026 · Groep 6") and the teacher's words travel on
	 * every row; the bars read them from the first.
	 *
	 * @param array<string, mixed>  $card  The report card, with its id.
	 * @param array<string, string> $names Course and plan names by id.
	 * @param string                $group The group's name, or ''.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-latest-report-reads-as-one-bar-per-subject
	 */
	public static function rowsFor(array $card, array $names, string $group): array {
		$caption = self::captionOf(card: $card, group: $group);
		$rows    = [];
		foreach ((array)($card['subjectGrades'] ?? []) as $grade) {
			$name = self::subjectNameOf(grade: (array)$grade, names: $names);
			if ($name === '') {
				continue;
			}

			$rows[] = self::rowOf(card: $card, grade: (array)$grade, name: $name, caption: $caption, position: count($rows));
		}

		return $rows;
	}//end rowsFor()

	/**
	 * The caption line of a card: period, month and group, or null.
	 *
	 * @param array<string, mixed> $card  The report card.
	 * @param string               $group The group's name, or ''.
	 *
	 * @return string|null
	 */
	private static function captionOf(array $card, string $group): ?string {
		$caption = implode(' · ', array_values(array_filter([
			trim((string)($card['periodName'] ?? '')),
			self::monthOf(dateTime: (string)($card['composedAt'] ?? '')),
			$group,
		], static fn (string $part): bool => $part !== '')));

		return self::orNull(text: $caption);
	}//end captionOf()

	/**
	 * The display name of one subject grade, or '' when it has none.
	 *
	 * @param array<string, mixed>  $grade The subject grade.
	 * @param array<string, string> $names Course and plan names by id.
	 *
	 * @return string
	 */
	private static function subjectNameOf(array $grade, array $names): string {
		return ($names[(string)($grade['courseId'] ?? '')] ?? ($names[(string)($grade['curriculumPlanId'] ?? '')] ?? ''));
	}//end subjectNameOf()

	/**
	 * One portal row for one subject grade.
	 *
	 * @param array<string, mixed> $card     The report card.
	 * @param array<string, mixed> $grade    The subject grade.
	 * @param string               $name     The subject's name.
	 * @param string|null          $caption  The card's caption.
	 * @param int                  $position The row's place in the card.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowOf(array $card, array $grade, string $name, ?string $caption, int $position): array {
		return [
			'learnerRef'    => (string)($card['learnerRef'] ?? ''),
			'learnerId'     => (string)($card['learnerId'] ?? ''),
			'reportCardId'  => (string)($card['id'] ?? ''),
			'subjectName'   => $name,
			'periodAverage' => ($grade['periodAverage'] ?? null),
			'passed'        => ($grade['passed'] ?? null),
			'position'      => $position,
			'caption'       => $caption,
			'mentorComment' => ($card['mentorComment'] ?? null),
			'tenant_id'     => (string)($card['tenant_id'] ?? ''),
		];
	}//end rowOf()

	/**
	 * Replace the pupil's rows with those of this newly published card.
	 *
	 * The rows of the pupil's older cards go first, so the portal always
	 * shows the latest report. A card without a pupil or an id writes nothing.
	 *
	 * @param array<string, mixed> $card The report card that was published.
	 *
	 * @return int The rows written.
	 *
	 * @throws \Throwable When OpenRegister refuses a read or a write.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-latest-report-reads-as-one-bar-per-subject
	 */
	#[\Override]
	public function replace(array $card): int {
		$learnerRef = (string)($card['learnerRef'] ?? '');
		if ($learnerRef === '' || (string)($card['id'] ?? '') === '') {
			return 0;
		}

		foreach ($this->rowsOf(learnerRef: $learnerRef) as $old) {
			$this->objectService->deleteObject(
				new ObjectDeletion(
					uuid: (string)($old['id'] ?? ($old['uuid'] ?? '')),
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)
				),
				_rbac: false,
				_multitenancy: false
			);
		}

		$rows = self::rowsFor(card: $card, names: $this->names(card: $card), group: $this->groupName(cohortId: (string)($card['cohortId'] ?? '')));
		foreach ($rows as $row) {
			$this->objectService->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
				_rbac: false,
				_multitenancy: false
			);
		}

		return count($rows);
	}//end replace()

	/**
	 * The text, or null when it is empty.
	 *
	 * @param string $text The text.
	 *
	 * @return string|null
	 */
	private static function orNull(string $text): ?string {
		if ($text === '') {
			return null;
		}

		return $text;
	}//end orNull()

	/**
	 * "juni 2026" from an ISO date-time, or ''.
	 *
	 * @param string $dateTime The date-time.
	 *
	 * @return string
	 */
	private static function monthOf(string $dateTime): string {
		if (preg_match('/^(\d{4})-(\d{2})/', $dateTime, $match) !== 1) {
			return '';
		}

		$months = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

		return ($months[((int)$match[2]) - 1] ?? '') . ' ' . $match[1];
	}//end monthOf()

	/**
	 * The stored rows of a pupil.
	 *
	 * @param string $learnerRef The pupil's profile id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function rowsOf(string $learnerRef): array {
		return $this->rows(config: ['filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'learnerRef' => $learnerRef], 'limit' => 200]);
	}//end rowsOf()

	/**
	 * The names of the card's courses and plans, by id.
	 *
	 * @param array<string, mixed> $card The report card.
	 *
	 * @return array<string, string>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function names(array $card): array {
		$names = [];
		foreach (['course' => 'courseId', 'curriculum-plan' => 'curriculumPlanId'] as $schema => $field) {
			$ids = $this->gradeIds(card: $card, field: $field);
			if ($ids === []) {
				continue;
			}

			foreach ($this->readByIds(schema: $schema, ids: $ids) as $row) {
				$id = (string)($row['id'] ?? ($row['uuid'] ?? ''));
				$names[$id] = ($names[$id] ?? trim((string)($row['name'] ?? '')));
			}
		}

		return array_filter($names, static fn (string $name): bool => $name !== '');
	}//end names()

	/**
	 * The distinct, non-empty ids the card's subject grades name in one field.
	 *
	 * @param array<string, mixed> $card  The report card.
	 * @param string               $field `courseId` or `curriculumPlanId`.
	 *
	 * @return array<int, string>
	 */
	private function gradeIds(array $card, string $field): array {
		$ids = [];
		foreach ((array)($card['subjectGrades'] ?? []) as $grade) {
			$ids[] = (string)(((array)$grade)[$field] ?? '');
		}

		return array_values(array_unique(array_filter($ids)));
	}//end gradeIds()

	/**
	 * The name of the card's group, or ''.
	 *
	 * @param string $cohortId The cohort id.
	 *
	 * @return string
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function groupName(string $cohortId): string {
		if ($cohortId === '') {
			return '';
		}

		return trim((string)(($this->readByIds(schema: 'cohort', ids: [$cohortId])[0] ?? [])['name'] ?? ''));
	}//end groupName()

	/**
	 * The rows of a learniq schema with these ids, as arrays.
	 *
	 * @param string             $schema The schema slug.
	 * @param array<int, string> $ids    Ids to read.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function readByIds(string $schema, array $ids): array {
		return $this->rows(config: ['filters' => ['register' => self::REGISTER, 'schema' => $schema], 'limit' => count($ids), 'ids' => $ids]);
	}//end readByIds()

	/**
	 * The rows a query finds, across tenants and without RBAC, as arrays.
	 *
	 * @param array<string, mixed> $config The findAll() query.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function rows(array $config): array {
		$out = [];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = (array)$row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$out[] = $row;
			}
		}

		return $out;
	}//end rows()
}//end class
