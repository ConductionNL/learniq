<?php

/**
 * Learniq RoleSelector unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\RoleSelector;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the RoleSelector calculation helper used by the LearnerProfile schema.
 */
class RoleSelectorTest extends TestCase {
	/**
	 * Build a RoleSelector with a group manager that reports the given admin state.
	 *
	 * @param bool $isAdmin Whether groupManager::isAdmin() should return true.
	 *
	 * @return RoleSelector
	 */
	private function makeSelector(bool $isAdmin = false): RoleSelector {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);

		return new RoleSelector($groupManager, $this->createMock(LoggerInterface::class));
	}//end makeSelector()

	/**
	 * An NC admin-group member always resolves to 'admin'.
	 *
	 * @return void
	 */
	public function testNcAdminOverridesDeclaredRoles(): void {
		$selector = $this->makeSelector(isAdmin: true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');

		$result = $selector->calculate(
			[
				'object' => ['roles' => ['learner']],
				'user' => $user,
			]
		);

		$this->assertSame('admin', $result);
	}//end testNcAdminOverridesDeclaredRoles()

	/**
	 * The highest-priority declared role wins (compliance-officer beats learner).
	 *
	 * @return void
	 */
	public function testHighestPriorityRoleWins(): void {
		$selector = $this->makeSelector();

		$result = $selector->calculate(
			['object' => ['roles' => ['learner', 'compliance-officer', 'instructor']]]
		);

		$this->assertSame('compliance-officer', $result);
	}//end testHighestPriorityRoleWins()

	/**
	 * No declared roles falls back to 'learner'.
	 *
	 * @return void
	 */
	public function testNoRolesFallsBackToLearner(): void {
		$selector = $this->makeSelector();

		$this->assertSame('learner', $selector->calculate(['object' => []]));
		$this->assertSame('learner', $selector->calculate(['object' => ['roles' => []]]));
	}//end testNoRolesFallsBackToLearner()

	/**
	 * A non-array roles value falls back to 'learner'.
	 *
	 * @return void
	 */
	public function testNonArrayRolesFallsBackToLearner(): void {
		$selector = $this->makeSelector();

		$this->assertSame('learner', $selector->calculate(['object' => ['roles' => 'compliance-officer']]));
	}//end testNonArrayRolesFallsBackToLearner()

	/**
	 * Unknown role strings are ignored; the known role still wins.
	 *
	 * @return void
	 */
	public function testUnknownRolesAreIgnored(): void {
		$selector = $this->makeSelector();

		$result = $selector->calculate(['object' => ['roles' => ['gardener', 'hr', 'pilot']]]);

		$this->assertSame('hr', $result);
	}//end testUnknownRolesAreIgnored()
	/**
	 * With a user in context, a privileged role counts only when its NC group vouches for it.
	 *
	 * @return void
	 */
	public function testPrivilegedRoleNeedsBackingGroupWhenUserKnown(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->expects($this->exactly(2))
			->method('isInGroup')
			->willReturnCallback(
				static fn (string $userId, string $group): bool => $userId === 'bob' && $group === 'instructors'
			);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains('claims role {role}'),
				['uid' => 'bob', 'role' => 'hr', 'group' => 'hr']
			);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');

		$selector = new RoleSelector($groupManager, $logger);

		// 'manager' has no backing group at all, 'hr' is claimed but not vouched for,
		// so the vouched-for 'instructor' wins.
		$result = $selector->calculate(
			[
				'object' => ['roles' => ['learner', 'instructor', 'manager', 'hr']],
				'user' => $user,
			]
		);

		$this->assertSame('instructor', $result);
	}//end testPrivilegedRoleNeedsBackingGroupWhenUserKnown()

	/**
	 * A user whose privileged claims are all unbacked stays a learner.
	 *
	 * @return void
	 */
	public function testUnbackedClaimsDemoteToLearner(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturn(false);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('carol');

		$selector = new RoleSelector($groupManager, $this->createMock(LoggerInterface::class));

		$this->assertSame(
			'learner',
			$selector->calculate(['object' => ['roles' => ['learner', 'compliance-officer']], 'user' => $user])
		);
	}//end testUnbackedClaimsDemoteToLearner()
}//end class
