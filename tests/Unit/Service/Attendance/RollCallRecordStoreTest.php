<?php

/**
 * Learniq roll-call record store tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\RollCallRecordStore;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A roll-call mark is saved as an attendance record in the learniq register,
 * created when new and updated in place when it already exists.
 */
#[CoversClass(\OCA\Learniq\Service\Attendance\RollCallRecordStore::class)]
class RollCallRecordStoreTest extends TestCase {

	/**
	 * Save one record and answer what reached the object service.
	 *
	 * @param array<string, mixed> $object The record fields.
	 * @param string|null          $uuid   The record to update, or null.
	 *
	 * @return array{object: mixed, options: ObjectSaveOptions, rbac: bool}
	 */
	private function saved(array $object, ?string $uuid): array {
		$seen    = [];
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->once())->method('saveObject')->willReturnCallback(
			function (mixed $object, ObjectSaveOptions $options, bool $_rbac = true) use (&$seen) {
				$seen = ['object' => $object, 'options' => $options, 'rbac' => $_rbac];
				return OrEntityFactory::make(['id' => 'rec-1'], 'attendance-record');
			}
		);

		(new RollCallRecordStore(objectService: $service))->save(object: $object, uuid: $uuid);

		return $seen;
	}//end saved()

	/**
	 * A new mark creates an attendance record with the fields as given.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function testANewMarkCreatesAnAttendanceRecord(): void {
		$fields = ['learnerRef' => 'l-1', 'lessonRef' => 'les-1', 'status' => 'present'];
		$seen   = $this->saved(object: $fields, uuid: null);

		$this->assertSame($fields, $seen['object']);
		$this->assertSame('learniq', $seen['options']->target->register);
		$this->assertSame('attendance-record', $seen['options']->target->schema);
		$this->assertNull($seen['options']->uuid);
	}//end testANewMarkCreatesAnAttendanceRecord()

	/**
	 * A changed mark updates the record with that uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function testAChangedMarkUpdatesItsRecord(): void {
		$seen = $this->saved(object: ['status' => 'absent'], uuid: 'rec-7');

		$this->assertSame('rec-7', $seen['options']->uuid);
		$this->assertSame('attendance-record', $seen['options']->target->schema);
	}//end testAChangedMarkUpdatesItsRecord()

	/**
	 * The store writes past RBAC: RollCallService checks the teacher's access before it saves.
	 *
	 * @return void
	 */
	public function testTheStoreWritesPastRbac(): void {
		$this->assertFalse($this->saved(object: ['status' => 'late'], uuid: null)['rbac']);
	}//end testTheStoreWritesPastRbac()
}//end class
