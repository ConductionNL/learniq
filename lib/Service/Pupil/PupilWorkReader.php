<?php

/**
 * Learniq Pupil Work Reader
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the work and the visits the pupil's page shows: her late marks, the
 * published assignments, her hand-ins and the visits of her placements.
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

use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads a pupil's work, late marks and placement visits for the pupil's page.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilWorkReader {

	use ReadsLearniqRows;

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
}//end class
