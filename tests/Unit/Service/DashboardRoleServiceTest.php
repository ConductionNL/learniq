<?php

/**
 * Unit tests for DashboardRoleService.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DashboardRoleService;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\DashboardRoleService::class)]
class DashboardRoleServiceTest extends TestCase {
	/**
	 * Build a service whose group manager answers a fixed membership map.
	 *
	 * @param bool $isAdmin Whether the user is in the admin group.
	 * @param array<string, bool> $groups Map of group id => membership.
	 *
	 * @return DashboardRoleService
	 */
	private function serviceWith(bool $isAdmin, array $groups): DashboardRoleService {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);
		$groupManager->method('isInGroup')->willReturnCallback(
			static function (string $uid, string $gid) use ($groups): bool {
				return ($groups[$gid] ?? false);
			}
		);

		return new DashboardRoleService(groupManager: $groupManager);
	}//end serviceWith()

	/**
	 * Build a stub user with a fixed UID.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		return $user;
	}//end user()

	/**
	 * An admin-group member always resolves to the admin role + admin view.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-admin-sees-all-three-dashboard-items
	 */
	public function testAdminGroupResolvesToAdmin(): void {
		$service = $this->serviceWith(isAdmin: true, groups: []);
		$user = $this->user();

		$this->assertSame('admin', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('admin', $service->resolveDefaultView(user: $user));
		$this->assertSame(['admin', 'teacher', 'student', 'exam-board'], $service->resolveViews(user: $user));
	}//end testAdminGroupResolvesToAdmin()

	/**
	 * An instructor (group-backed, `instructors` group) resolves to the
	 * teacher view by default and can also see the student view. The group id
	 * moved from `scholiq-instructor` to the unprefixed `instructors`; the
	 * role string itself is unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-instructor-sees-teaching--my-learning
	 */
	public function testInstructorResolvesToTeacher(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['instructors' => true]);
		$user = $this->user();

		$this->assertSame('instructor', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('teacher', $service->resolveDefaultView(user: $user));
		$this->assertSame(['teacher', 'student'], $service->resolveViews(user: $user));
	}//end testInstructorResolvesToTeacher()

	/**
	 * A member of `administration-managers` resolves to `administration-manager`
	 * (renamed from `manager`) and gets the teacher-tier view.
	 *
	 * @return void
	 */
	public function testAdministrationManagerResolvesToTeacher(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['administration-managers' => true]);
		$user = $this->user();

		$this->assertSame('administration-manager', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('teacher', $service->resolveDefaultView(user: $user));
		$this->assertSame(['teacher', 'student'], $service->resolveViews(user: $user));
	}//end testAdministrationManagerResolvesToTeacher()

	/**
	 * A member of `team-leads` resolves to the new `team-lead` role and gets
	 * the teacher-tier view.
	 *
	 * @return void
	 */
	public function testTeamLeadResolvesToTeacher(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['team-leads' => true]);
		$user = $this->user();

		$this->assertSame('team-lead', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('teacher', $service->resolveDefaultView(user: $user));
		$this->assertSame(['teacher', 'student'], $service->resolveViews(user: $user));
	}//end testTeamLeadResolvesToTeacher()

	/**
	 * A member of `coordinators` resolves to the new `coordinator` role and
	 * gets the teacher-tier view.
	 *
	 * @return void
	 */
	public function testCoordinatorResolvesToTeacher(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['coordinators' => true]);
		$user = $this->user();

		$this->assertSame('coordinator', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('teacher', $service->resolveDefaultView(user: $user));
		$this->assertSame(['teacher', 'student'], $service->resolveViews(user: $user));
	}//end testCoordinatorResolvesToTeacher()

	/**
	 * A member of `guardians` resolves to the new `guardian` role and, unlike
	 * the other group-backed roles, falls through to the base student-tier
	 * view only — a guardian is not staff.
	 *
	 * @return void
	 */
	public function testGuardianResolvesToStudentOnly(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['guardians' => true]);
		$user = $this->user();

		$this->assertSame('guardian', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('student', $service->resolveDefaultView(user: $user));
		$this->assertSame(['student'], $service->resolveViews(user: $user));
	}//end testGuardianResolvesToStudentOnly()

	/**
	 * A user with no privileged group is a learner and only sees the student
	 * view — the refusal/negative case: proves the resolver does not grant a
	 * role nobody is entitled to, and that `learner` needs no group membership.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-learner-sees-only-the-my-learning-item-and-lands-on-it
	 */
	public function testNoGroupResolvesToLearnerStudent(): void {
		$service = $this->serviceWith(isAdmin: false, groups: []);
		$user = $this->user();

		$this->assertSame('learner', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('student', $service->resolveDefaultView(user: $user));
		$this->assertSame(['student'], $service->resolveViews(user: $user));
	}//end testNoGroupResolvesToLearnerStudent()

	/**
	 * Higher-priority group membership wins over lower-priority membership.
	 *
	 * @return void
	 */
	public function testHighestPriorityGroupWins(): void {
		$service = $this->serviceWith(
			isAdmin: false,
			groups: ['instructors' => true, 'hr' => true]
		);
		$user = $this->user();

		// hr outranks instructor, and hr maps to the admin view.
		$this->assertSame('hr', $service->resolvePrimaryRole(user: $user));
		$this->assertSame('admin', $service->resolveDefaultView(user: $user));
	}//end testHighestPriorityGroupWins()

	/**
	 * A teacher who is also the vertrouwenspersoon keeps the instructor role
	 * and the teacher view, and still holds the confidential function.
	 *
	 * @spec openspec/specs/confidential-counsel/spec.md#requirement-the-confidential-counsellor-has-one-declared-scope
	 *
	 * @return void
	 * @spec   openspec/specs/confidential-counsel/spec.md#scenario-a-teacher-who-is-also-the-vertrouwenspersoon-keeps-the-teacher-view
	 */
	public function testTeacherWhoIsAlsoConfidentialCounsellorKeepsTheTeacherRole(): void {
		$service = $this->serviceWith(
			isAdmin: false,
			groups: ['instructors' => true, 'confidential-counsellors' => true]
		);
		$user = $this->user();

		$this->assertSame('instructor', $service->resolvePrimaryRole(user: $user));
		$this->assertSame(['teacher', 'student'], $service->resolveViews(user: $user));
		$this->assertTrue($service->isConfidentialCounsellor(user: $user));
	}//end testTeacherWhoIsAlsoConfidentialCounsellorKeepsTheTeacherRole()

	/**
	 * An external vertrouwenspersoon with no staff group resolves to the
	 * confidential counsellor role, not to learner, with the base view only.
	 *
	 * @spec openspec/specs/confidential-counsel/spec.md#requirement-the-confidential-counsellor-has-one-declared-scope
	 *
	 * @return void
	 * @spec   openspec/specs/confidential-counsel/spec.md#scenario-an-external-vertrouwenspersoon-is-not-a-learner
	 */
	public function testConfidentialCounsellorOnlyResolvesToItsOwnRole(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['confidential-counsellors' => true]);
		$user = $this->user();

		$this->assertSame('confidential-counsellor', $service->resolvePrimaryRole(user: $user));
		$this->assertSame(['student'], $service->resolveViews(user: $user));
		$this->assertTrue($service->isConfidentialCounsellor(user: $user));
	}//end testConfidentialCounsellorOnlyResolvesToItsOwnRole()

	/**
	 * The confidential function comes from the group only: neither an admin
	 * nor a school leader gets it.
	 *
	 * @spec openspec/specs/confidential-counsel/spec.md#requirement-the-confidential-notes-menu-is-shown-to-confidential-counsellors-only
	 *
	 * @return void
	 */
	public function testAdminsAndSchoolLeadersAreNotConfidentialCounsellors(): void {
		$user = $this->user();

		$this->assertFalse($this->serviceWith(isAdmin: true, groups: [])->isConfidentialCounsellor(user: $user));
		$this->assertFalse(
			$this->serviceWith(
				isAdmin: false,
				groups: ['administration-managers' => true, 'compliance-officers' => true, 'coordinators' => true]
			)->isConfidentialCounsellor(user: $user)
		);
	}//end testAdminsAndSchoolLeadersAreNotConfidentialCounsellors()

	/**
	 * The exam board is the compliance-officers group: its members get the
	 * `exam-board` entry after their dashboard views, so the default view
	 * stays the first.
	 *
	 * @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
	 *
	 * @return void
	 */
	public function testComplianceOfficersAreTheExamBoard(): void {
		$service = $this->serviceWith(isAdmin: false, groups: ['compliance-officers' => true]);
		$user = $this->user();

		$this->assertSame(['admin', 'student', 'exam-board'], $service->resolveViews(user: $user));
		$this->assertSame('admin', $service->resolveDefaultView(user: $user));
	}//end testComplianceOfficersAreTheExamBoard()

	/**
	 * Teachers, HR and learners are not the exam board, so a reporter or an
	 * accused learner never gets the entry.
	 *
	 * @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
	 *
	 * @return void
	 */
	public function testOthersAreNotTheExamBoard(): void {
		$user = $this->user();
		foreach (['instructors', 'hr', 'coordinators', 'team-leads', 'guardians'] as $group) {
			$views = $this->serviceWith(isAdmin: false, groups: [$group => true])->resolveViews(user: $user);
			$this->assertNotContains('exam-board', $views, $group);
		}

		$this->assertNotContains('exam-board', $this->serviceWith(isAdmin: false, groups: [])->resolveViews(user: $user));
	}//end testOthersAreNotTheExamBoard()

	/**
	 * The resolver's group vocabulary matches the register's declared scopes,
	 * so a role can never point at a group nobody provisions.
	 *
	 * @spec openspec/specs/confidential-counsel/spec.md#requirement-the-confidential-counsellor-has-one-declared-scope
	 * @spec openspec/specs/dashboard/spec.md#scenario-gate-fails-on-a-group-name-no-declaration-provisions
	 * @spec openspec/specs/dashboard/spec.md#scenario-gate-passes-when-every-literal-and-every-group-are-accounted-for
	 *
	 * @return void
	 */
	public function testEveryRoleGroupIsADeclaredScope(): void {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);
		$scopes   = array_keys($register['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes']);

		foreach (DashboardRoleService::GROUP_BACKED_ROLES as $role => $group) {
			$this->assertContains($group, $scopes, "Role '$role' is backed by undeclared group '$group'.");
		}

		$this->assertContains(DashboardRoleService::CONFIDENTIAL_COUNSELLOR_GROUP, $scopes);
	}//end testEveryRoleGroupIsADeclaredScope()
}//end class
