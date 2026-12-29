<?php

/**
 * Learniq StaffGroupCheck unit tests.
 *
 * A user is staff when an admin or a member of one of the named staff groups.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\StaffGroupCheck;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StaffGroupCheck::isStaff.
 */
#[CoversClass(StaffGroupCheck::class)]
final class StaffGroupCheckTest extends TestCase {

	/**
	 * A group manager that says whether the user is an admin, and the groups the user is in.
	 *
	 * @param bool          $admin    Whether the user is an admin.
	 * @param array<string> $memberOf The groups the user is in.
	 *
	 * @return IGroupManager&MockObject
	 */
	private function groupManager(bool $admin, array $memberOf): IGroupManager {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn($admin);
		$manager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => in_array($group, $memberOf, true)
		);

		return $manager;
	}//end groupManager()

	/**
	 * An admin is staff without any group being asked.
	 *
	 * @return void
	 */
	public function testAnAdminIsStaffWithoutAskingTheGroups(): void {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(true);
		$manager->expects($this->never())->method('isInGroup');

		$this->assertTrue((new StaffGroupCheck($manager, ['teachers']))->isStaff('alice'));
	}//end testAnAdminIsStaffWithoutAskingTheGroups()

	/**
	 * A member of any one staff group is staff.
	 *
	 * @return void
	 */
	public function testAMemberOfOneStaffGroupIsStaff(): void {
		$check = new StaffGroupCheck($this->groupManager(admin: false, memberOf: ['planning']), ['teachers', 'planning']);

		$this->assertTrue($check->isStaff('bob'));
	}//end testAMemberOfOneStaffGroupIsStaff()

	/**
	 * A user in none of the staff groups, and not an admin, is not staff.
	 *
	 * @return void
	 */
	public function testAUserInNoStaffGroupIsNotStaff(): void {
		$check = new StaffGroupCheck($this->groupManager(admin: false, memberOf: ['learners']), ['teachers', 'planning']);

		$this->assertFalse($check->isStaff('carol'));
	}//end testAUserInNoStaffGroupIsNotStaff()

	/**
	 * Without any staff group only an admin is staff.
	 *
	 * @return void
	 */
	public function testWithoutStaffGroupsOnlyAnAdminIsStaff(): void {
		$this->assertFalse((new StaffGroupCheck($this->groupManager(admin: false, memberOf: ['teachers']), []))->isStaff('dave'));
		$this->assertTrue((new StaffGroupCheck($this->groupManager(admin: true, memberOf: []), []))->isStaff('erin'));
	}//end testWithoutStaffGroupsOnlyAnAdminIsStaff()
}//end class
