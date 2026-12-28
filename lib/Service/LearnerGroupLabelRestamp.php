<?php

/**
 * Learniq LearnerGroupLabelRestamp
 *
 * Writes a pupil's group line (`LearnerProfile.groupLabel`) again after an
 * enrolment of that pupil changed, so the guardian's menu never names the
 * old group. Saves only when the line actually moved.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\LearnerGroupLabelRestampInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-derives and saves one learner profile's group line.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
 */
class LearnerGroupLabelRestamp implements LearnerGroupLabelRestampInterface {

	private const REGISTER = 'learniq';

	private const SCHEMA = 'learner-profile';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads and writes the profile.
	 * @param IUserManager    $users         Names the group's teacher.
	 * @param LoggerInterface $logger        Reports a profile that could not be written.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the current group line on one profile, when it differs.
	 *
	 * @param string $learnerRef The learner profile id.
	 *
	 * @return bool Whether the profile was saved.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
	 */
	#[\Override]
	public function restamp(string $learnerRef): bool {
		try {
			$profile = $this->profile(id: $learnerRef);
			if ($profile === null) {
				return false;
			}

			$copies = self::copies(group: new LearnerGroupLabel(objectService: $this->objectService, users: $this->users), profile: $profile);
			if (self::differs(profile: $profile, copies: $copies) === false) {
				return false;
			}

			// The row as read carries OpenRegister's `@self` block; saving it
			// back would make OpenRegister check the acting user's folder rights.
			$object = array_merge($profile, $copies);
			unset($object['@self'], $object['id']);
			$this->objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
					uuid: $learnerRef
				),
				_rbac: false,
				_multitenancy: false
			);
			return true;
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[LearnerGroupLabelRestamp] The group line of profile {id} could not be written: {msg}',
				['id' => $learnerRef, 'msg' => $exception->getMessage()]
			);
			return false;
		}//end try
	}//end restamp()

	/**
	 * The group line and the group's teacher as the profile should carry them.
	 *
	 * @param LearnerGroupLabel    $group   Derives them.
	 * @param array<string, mixed> $profile The profile as read.
	 *
	 * @return array{groupLabel: string|null, teacherName: string|null, teacherRef: string|null}
	 *
	 * @throws Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
	 */
	private static function copies(LearnerGroupLabel $group, array $profile): array {
		return array_merge(['groupLabel' => $group->derive(profile: $profile)], $group->teacher(profile: $profile));
	}//end copies()

	/**
	 * Whether the profile carries other values than these copies.
	 *
	 * @param array<string, mixed> $profile The profile as read.
	 * @param array<string, mixed> $copies  The copies it should carry.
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
	 * The learner profile with this id, with its `id`, or null.
	 *
	 * @param string $id The profile id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Throwable When OpenRegister cannot be read.
	 */
	private function profile(string $id): ?array {
		if ($id === '') {
			return null;
		}

		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA], 'ids' => [$id], 'limit' => 1],
			_rbac: false,
			_multitenancy: false
		);
		foreach ($rows as $row) {
			$data = self::asArray(row: $row);
			if (($data['id'] ?? ($data['uuid'] ?? null)) === $id) {
				return ['id' => $id] + $data;
			}
		}

		return null;
	}//end profile()

	/**
	 * A found row as a plain array; empty when it is neither an array nor serialisable.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed> The row data.
	 */
	private static function asArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end asArray()
}//end class
