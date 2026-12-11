<?php

/**
 * Learniq Pupil Page Reader
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads what the pupil's page shows from the learniq register: the pupil's
 * profile, a guardian's profile, and the pupil's conference slots, placements,
 * placement visits, attendance flags and learning plans. Who may read a pupil
 * is decided before it is asked (PupilPageService), so it reads without
 * OpenRegister's per-object checks, the way the register's reader does.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Reads a pupil's records for the pupil's page.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilPageReader {

	private const REGISTER = 'learniq';

	/**
	 * Upper bound on one read.
	 *
	 * @var int
	 */
	private const MAX_ROWS = 500;

	/**
	 * Upper bound on one read for a whole group.
	 *
	 * @var int
	 */
	private const GROUP_MAX_ROWS = 5000;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * The pupil's profile, or null when there is none.
	 *
	 * @param string $learnerId The pupil's Nextcloud user id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 */
	public function profileOf(string $learnerId): ?array {
		foreach ($this->rows(schema: 'learner-profile', filters: ['ncUserId' => $learnerId]) as $row) {
			if ((string)($row['ncUserId'] ?? '') === $learnerId) {
				return $row;
			}
		}

		return null;
	}//end profileOf()

	/**
	 * A profile by its id, or null when it is not there.
	 *
	 * @param string $profileId The profile's uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 */
	public function profileById(string $profileId): ?array {
		if ($profileId === '') {
			return null;
		}

		return $this->byId(schema: 'learner-profile', id: $profileId);
	}//end profileById()

	/**
	 * One row of a schema by its id, or null when it is not there.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The row's uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T4
	 */
	public function byId(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		// By its id with find(): a findAll() filter on `id` is not a property
		// filter, so OpenRegister answers it with nothing. A missing row throws.
		try {
			$options = new ObjectFindOptions(register: self::REGISTER, schema: $schema);
			$row     = self::asArray(object: $this->objectService->find(id: $id, options: $options, _rbac: false, _multitenancy: false));
		} catch (Throwable) {
			return null;
		}

		if ($row === [] || $this->idOf(row: $row) !== $id) {
			return null;
		}

		return $row;
	}//end byId()

	/**
	 * The support lesson the pupil follows, as its row in the people column:
	 * none, or the one SupportLessonFollowed picks from her sign-ups.
	 *
	 * @param string $learnerId The pupil's Nextcloud user id.
	 * @param string $today     Today as Y-m-d.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T4
	 */
	public function supportLessonOf(string $learnerId, string $today): array {
		$followed = new SupportLessonFollowed();
		$signUp   = $followed->pick(signUps: $this->ofPupil(schema: 'elective-sign-up', learnerId: $learnerId), today: $today);
		if ($signUp === null) {
			return [];
		}

		return [$followed->line(signUp: $signUp, offer: $this->byId(schema: 'elective-offer', id: (string)($signUp['offerId'] ?? '')))];
	}//end supportLessonOf()

	/**
	 * Rows of a schema that belong to the pupil (their `learnerId`).
	 *
	 * @param string $schema    The schema slug: conference-slot, bpv-placement, attendance-flag or learning-plan.
	 * @param string $learnerId The pupil's Nextcloud user id.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 */
	public function ofPupil(string $schema, string $learnerId): array {
		return array_values(
			array_filter(
				$this->rows(schema: $schema, filters: ['learnerId' => $learnerId]),
				static fn (array $row): bool => (string)($row['learnerId'] ?? '') === $learnerId
			)
		);
	}//end ofPupil()

	/**
	 * The ids of the grade scales whose values are no numbers on 1 to 10 (a
	 * band such as onvoldoende/voldoende/goed), so an average skips them.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function nonNumericScaleIds(): array {
		$ids = [];
		foreach ($this->rows(schema: 'grade-scale', filters: []) as $scale) {
			if ((string)($scale['kind'] ?? 'numeric') !== 'numeric') {
				$ids[] = $this->idOf(row: $scale);
			}
		}

		return $ids;
	}//end nonNumericScaleIds()

	/**
	 * The pupil's register marks of being late, for the last late day on the page.
	 *
	 * @param string $learnerId The pupil's Nextcloud user id.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function lateMarksOf(string $learnerId): array {
		return array_values(
			array_filter(
				$this->rows(schema: 'attendance-record', filters: ['learnerId' => $learnerId, 'status' => 'late']),
				static fn (array $row): bool => (string)($row['learnerId'] ?? '') === $learnerId && ($row['status'] ?? '') === 'late'
			)
		);
	}//end lateMarksOf()

	/**
	 * The published assignments, for her open homework (the figures pick hers by `learnerRefs`).
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function publishedAssignments(): array {
		return array_values(
			array_filter(
				$this->rows(schema: 'assignment', filters: ['lifecycle' => 'published'], limit: self::GROUP_MAX_ROWS),
				static fn (array $row): bool => (string)($row['lifecycle'] ?? '') === 'published'
			)
		);
	}//end publishedAssignments()

	/**
	 * Her hand-ins: submissions whose `learnerRef` is her profile or whose `learnerIds` name her.
	 *
	 * @param string $learnerId Her Nextcloud user id.
	 * @param string $profileId Her LearnerProfile uuid.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function handInsOf(string $learnerId, string $profileId): array {
		if ($profileId === '') {
			return [];
		}

		return array_values(
			array_filter(
				$this->rows(schema: 'submission', filters: ['learnerRef' => $profileId]),
				static fn (array $row): bool => (string)($row['learnerRef'] ?? '') === $profileId
					|| in_array($learnerId, (array)($row['learnerIds'] ?? []), true) === true
			)
		);
	}//end handInsOf()

	/**
	 * Rows of a schema that belong to any of the pupils, keyed by pupil.
	 *
	 * @param string       $schema     The schema slug.
	 * @param list<string> $learnerIds The pupils' Nextcloud user ids.
	 * @param string       $field      The field that names the pupil: `learnerId`, or `ncUserId` for profiles.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T2
	 */
	public function ofPupils(string $schema, array $learnerIds, string $field='learnerId'): array {
		$learnerIds = array_values(array_filter($learnerIds, static fn (mixed $id): bool => is_string($id) === true && $id !== ''));
		if ($learnerIds === []) {
			return [];
		}

		$byPupil = [];
		foreach ($this->rows(schema: $schema, filters: [$field => $learnerIds], limit: self::GROUP_MAX_ROWS) as $row) {
			$learnerId = $row[$field] ?? null;
			if (is_string($learnerId) === true && in_array($learnerId, $learnerIds, true) === true) {
				$byPupil[$learnerId][] = $row;
			}
		}

		return $byPupil;
	}//end ofPupils()

	/**
	 * The visits of placements.
	 *
	 * @param list<string> $placementIds The placements' uuids.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 */
	public function visitsOf(array $placementIds): array {
		$placementIds = array_values(array_filter($placementIds, static fn (string $id): bool => $id !== ''));
		if ($placementIds === []) {
			return [];
		}

		return array_values(
			array_filter(
				$this->rows(schema: 'bpv-visit', filters: ['bpvPlacementId' => $placementIds]),
				static fn (array $row): bool => in_array((string)($row['bpvPlacementId'] ?? ''), $placementIds, true)
			)
		);
	}//end visitsOf()

	/**
	 * A row's id: its `id`, else its `uuid`, else ''.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 */
	public function idOf(array $row): string {
		$id = ($row['id'] ?? ($row['uuid'] ?? ''));
		if (is_string($id) === false) {
			return '';
		}

		return $id;
	}//end idOf()

	/**
	 * Rows of a learniq schema, as arrays with their id.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Filters; a list is an IN filter.
	 * @param int                  $limit   Upper bound on the rows read.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters, int $limit=self::MAX_ROWS): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters),
				'limit' => $limit,
			],
			_rbac: false,
			_multitenancy: false
		);

		$result = [];
		foreach (array_values($rows) as $object) {
			$row = self::asArray(object: $object);
			if ($row === []) {
				continue;
			}

			if (isset($row['id']) === false) {
				$row['id'] = $this->idOf(row: $row);
			}

			$result[] = $row;
		}

		return $result;
	}//end rows()

	/**
	 * An array as it is, an entity as its serialisation, anything else as [].
	 *
	 * @param mixed $object An entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private static function asArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return [];
	}//end asArray()
}//end class
