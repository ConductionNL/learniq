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

	use PlainRows;

	/**
	 * The register every read targets.
	 *
	 * @var string
	 */
	private const REGISTER = 'learniq';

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
		$ids = array_values(array_unique(array_filter($ids, static fn ($id): bool => is_string($id) === true && $id !== '')));
		if ($ids === []) {
			return [];
		}

		$found = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => 'learner-profile'],
				'ids'     => $ids,
				'limit'   => count($ids),
			],
			_rbac: false
		);

		$names = [];
		foreach ($found as $object) {
			$row = $object;
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$row = $object->jsonSerialize();
			}

			if (is_array($row) === false) {
				continue;
			}

			$id = (string)($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? '')));
			if ($id === '' || in_array($id, $ids, true) === false) {
				continue;
			}

			$names[$id] = [
				'fullName'   => (string)($row['fullName'] ?? ''),
				'givenName'  => (string)($row['givenName'] ?? ''),
				'familyName' => (string)($row['familyName'] ?? ''),
				'groupLabel' => (string)($row['groupLabel'] ?? ''),
			];
		}

		return $names;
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
		$userIds = array_values(array_unique(array_filter($userIds, static fn ($id): bool => is_string($id) === true && $id !== '')));
		if ($userIds === []) {
			return [];
		}

		$found = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => 'learner-profile', 'ncUserId' => $userIds],
				'limit'   => count($userIds),
			],
			_rbac: false
		);

		$names = [];
		foreach ($found as $object) {
			$row    = ($this->plainRow(object: $object) ?? []);
			$userId = (string)($row['ncUserId'] ?? '');

			if ($userId === '' || in_array($userId, $userIds, true) === false || isset($names[$userId]) === true) {
				continue;
			}

			$names[$userId] = [
				'fullName'   => (string)($row['fullName'] ?? ''),
				'givenName'  => (string)($row['givenName'] ?? ''),
				'familyName' => (string)($row['familyName'] ?? ''),
				'groupLabel' => (string)($row['groupLabel'] ?? ''),
			];
		}

		return $names;
	}//end pupilNamesByUser()
}//end class
