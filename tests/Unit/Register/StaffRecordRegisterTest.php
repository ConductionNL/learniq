<?php

/**
 * Register test for the Staff record: roles, qualifications and working days.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-staff-is-persisted-as-an-openregister-record-with-roles-qualifications-and-working-days
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * A staff member's roles, qualifications and working days are three declared
 * list properties of the Staff schema, so a record that sets all three keeps them.
 */
final class StaffRecordRegisterTest extends TestCase {

	/**
	 * The Staff schema as the register declares it.
	 *
	 * @return array<string, mixed>
	 */
	private static function staff(): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas']['Staff'];
	}//end staff()

	/**
	 * Whether a value fits a declared list property: an array whose items have
	 * the declared type and, when the property lists them, one of its values.
	 *
	 * @param array<string, mixed> $property The declared property.
	 * @param mixed                $value    The value a record carries.
	 *
	 * @return bool
	 */
	private static function fits(array $property, mixed $value): bool {
		if ($property['type'] !== 'array' || is_array($value) === false || array_is_list($value) === false) {
			return false;
		}

		foreach ($value as $item) {
			if ($property['items']['type'] === 'string' && is_string($item) === false) {
				return false;
			}

			if (isset($property['items']['enum']) === true && in_array($item, $property['items']['enum'], true) === false) {
				return false;
			}
		}

		return true;
	}//end fits()

	/**
	 * The scenario's record: a teacher and mentor with qualifications and three
	 * working days fits every declared property.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-staff-members-roles-qualifications-and-working-days-are-recorded
	 */
	public function testAStaffMembersRolesQualificationsAndWorkingDaysAreRecorded(): void {
		$properties = self::staff()['properties'];
		$record     = [
			'roles'          => ['teacher', 'mentor'],
			'qualifications' => ['bevoegdheid groep 1-2', 'BHV'],
			'workingDays'    => ['monday', 'tuesday', 'thursday'],
		];

		foreach ($record as $field => $value) {
			self::assertArrayHasKey($field, $properties, "Staff declares {$field}");
			self::assertTrue(self::fits($properties[$field], $value), "Staff keeps {$field} as given");
		}

		self::assertSame('string', $properties['ncUserId']['type']);
	}//end testAStaffMembersRolesQualificationsAndWorkingDaysAreRecorded()

	/**
	 * The three lists are optional and default to empty, so a record with only a
	 * user id is valid and reads as three empty lists.
	 *
	 * @return void
	 */
	public function testTheListsAreOptionalAndStartEmpty(): void {
		$schema = self::staff();

		foreach (['roles', 'qualifications', 'workingDays'] as $field) {
			self::assertNotContains($field, $schema['required']);
			self::assertSame([], $schema['properties'][$field]['default'] ?? null, "{$field} defaults to an empty list");
		}

		self::assertContains('ncUserId', $schema['required']);
	}//end testTheListsAreOptionalAndStartEmpty()

	/**
	 * A role or a day outside the declared values does not fit, while a
	 * qualification is free text.
	 *
	 * @return void
	 */
	public function testOnlyDeclaredRolesAndDaysFitButAnyQualificationDoes(): void {
		$properties = self::staff()['properties'];

		self::assertFalse(self::fits($properties['roles'], ['headmaster']));
		self::assertFalse(self::fits($properties['workingDays'], ['sunday']));
		self::assertFalse(self::fits($properties['roles'], 'teacher'), 'a single role is not a list');
		self::assertTrue(self::fits($properties['qualifications'], ['Any free-text certificate']));
		self::assertFalse(self::fits($properties['qualifications'], [42]));
	}//end testOnlyDeclaredRolesAndDaysFitButAnyQualificationDoes()

	/**
	 * Staff is resource metadata, like Room: no lifecycle to move through.
	 *
	 * @return void
	 */
	public function testStaffHasNoLifecycle(): void {
		self::assertArrayNotHasKey('x-openregister-lifecycle', self::staff());
	}//end testStaffHasNoLifecycle()
}//end class
