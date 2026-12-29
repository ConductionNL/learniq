<?php
/**
 * StaffGroupCheck test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec exclude Role-group plumbing shared by several classes, not a behavioural requirement of its own.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\StaffGroupCheck;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * A user is staff when an admin or a member of one of the staff groups, asked in order.
 */
class StaffGroupCheckTest extends TestCase {

	/**
	 * An admin is staff without any group being asked.
	 *
	 * @return void
	 */
	public function testAdminIsStaffWithoutAskingTheGroups(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->with('root')->willReturn(true);
		$groups->expects($this->never())->method('isInGroup');

		$this->assertTrue(condition: (new StaffGroupCheck(groupManager: $groups, staffGroups: ['teachers']))->isStaff(uid: 'root'));
	}//end testAdminIsStaffWithoutAskingTheGroups()

	/**
	 * A member of a later staff group is staff, and the groups after the match are not asked.
	 *
	 * @return void
	 */
	public function testMemberOfALaterStaffGroupIsStaff(): void {
		$asked = [];
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturnCallback(
			static function (string $uid, string $group) use (&$asked): bool {
				$asked[] = $group;
				return $group === 'office';
			}
		);

		$check = new StaffGroupCheck(groupManager: $groups, staffGroups: ['teachers', 'office', 'caretakers']);

		$this->assertTrue(condition: $check->isStaff(uid: 'anna'));
		$this->assertSame(expected: ['teachers', 'office'], actual: $asked);
	}//end testMemberOfALaterStaffGroupIsStaff()

	/**
	 * Someone who is neither admin nor in any staff group is not staff.
	 *
	 * @return void
	 */
	public function testOutsiderIsNotStaff(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(false);

		$this->assertFalse(condition: (new StaffGroupCheck(groupManager: $groups, staffGroups: ['teachers']))->isStaff(uid: 'pupil'));
	}//end testOutsiderIsNotStaff()

	/**
	 * With no staff groups only an admin is staff.
	 *
	 * @return void
	 */
	public function testNoStaffGroupsMeansOnlyAdminsAreStaff(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		$this->assertFalse(condition: (new StaffGroupCheck(groupManager: $groups, staffGroups: []))->isStaff(uid: 'anna'));
	}//end testNoStaffGroupsMeansOnlyAdminsAreStaff()
}//end class
