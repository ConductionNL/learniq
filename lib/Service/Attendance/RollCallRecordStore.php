<?php

/**
 * Learniq Roll Call Record Store
 *
 * Writes the AttendanceRecord a roll-call mark becomes.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Saves AttendanceRecords for the roll-call.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */
class RollCallRecordStore {

	private const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister writes.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * Create an AttendanceRecord, or update the one with this uuid.
	 *
	 * @param array<string, mixed> $object The record fields.
	 * @param string|null          $uuid   The record to update; null to create.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function save(array $object, ?string $uuid): void {
		$target = new ObjectFindTarget(register: self::REGISTER, schema: 'attendance-record');
		$options = new ObjectSaveOptions(target: $target, uuid: $uuid);
		$this->objectService->saveObject(object: $object, options: $options, _rbac: false);
	}//end save()
}//end class
