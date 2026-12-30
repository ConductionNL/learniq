<?php

/**
 * Learniq First Today Pupil Names
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the names and groups of pupils for the head's First today lists,
 * without the caller's rights and for the pupils a record she can read
 * points at.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads pupils' names for the head's First today lists.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */
class FirstTodayPupilNames {

	/**
	 * The reader that does the work, so this class and PupilNames never carry the same code twice.
	 *
	 * @var PupilNames
	 */
	private readonly PupilNames $pupilNames;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		ObjectService $objectService,
	) {
		$this->pupilNames = new PupilNames(objectService: $objectService);
	}//end __construct()

	/**
	 * The name and group of pupils by their profile ids, keyed by id: only `fullName`, `givenName`, `familyName`
	 * and `groupLabel`.
	 *
	 * Read without the caller's rights on purpose, and only for profiles that a record she could read points at
	 * (a leave request's `learnerRef`): a teamleider decides leave but may not read a pupil's profile, with its
	 * address and medical lines, and the request she decides must still say whose it is. Nothing else of the
	 * profile leaves this method.
	 *
	 * @param list<string> $ids The profile ids.
	 *
	 * @return array<string, array{fullName: string, givenName: string, familyName: string, groupLabel: string}>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
	 */
	public function pupilNamesOf(array $ids): array {
		return $this->pupilNames->pupilNamesOf(ids: $ids);
	}//end pupilNamesOf()

	/**
	 * The name and group of pupils by their Nextcloud user ids, keyed by user id: only `fullName`, `givenName`,
	 * `familyName` and `groupLabel`.
	 *
	 * Read without the caller's rights on purpose, and only for pupils that a record she could read points at
	 * (an attendance flag's `learnerId`): a teamleider sees which pupils the school must report but may not read
	 * a pupil's profile. Nothing else of the profile leaves this method.
	 *
	 * @param list<string> $userIds The pupils' user ids.
	 *
	 * @return array<string, array{fullName: string, givenName: string, familyName: string, groupLabel: string}>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	public function pupilNamesByUser(array $userIds): array {
		return $this->pupilNames->pupilNamesByUser(userIds: $userIds);
	}//end pupilNamesByUser()
}//end class
