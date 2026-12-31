<?php

/**
 * Whether the acting user is in one of a guard's role groups.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Role-group plumbing shared by several guards, not a behavioural requirement of its own.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\ActorGroups;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that only a known user in at least one of the named groups qualifies.
 */
#[CoversClass(ActorGroups::class)]
class ActorGroupsTest extends TestCase {

	/**
	 * Build the subject for an actor with the given group ids; null stands for an unknown user.
	 *
	 * @param array<int,string>|null $actorGroups The group ids of the actor, or null for no such user
	 *
	 * @return ActorGroups
	 */
	private function subject(?array $actorGroups): ActorGroups {
		$user  = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('teacher1')->willReturn(($actorGroups === null) ? null : $user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->with($user)->willReturn($actorGroups ?? []);

		return new ActorGroups($users, $groups);
	}//end subject()

	/**
	 * An actor in one of the groups qualifies.
	 *
	 * @return void
	 */
	public function testActorInOneOfTheGroupsQualifies(): void {
		$this->assertTrue($this->subject(['staff', 'teachers'])->isInAny(actor: 'teacher1', groups: ['admins', 'teachers']));
	}//end testActorInOneOfTheGroupsQualifies()

	/**
	 * An actor in none of the groups does not, and neither does an empty group list.
	 *
	 * @return void
	 */
	public function testActorOutsideTheGroupsDoesNotQualify(): void {
		$this->assertFalse($this->subject(['staff'])->isInAny(actor: 'teacher1', groups: ['admins', 'teachers']));
		$this->assertFalse($this->subject(['staff'])->isInAny(actor: 'teacher1', groups: []));
		$this->assertFalse($this->subject([])->isInAny(actor: 'teacher1', groups: ['teachers']));
	}//end testActorOutsideTheGroupsDoesNotQualify()

	/**
	 * An unknown user never qualifies and no group lookup is made for them.
	 *
	 * @return void
	 */
	public function testUnknownUserDoesNotQualify(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('getUserGroupIds');

		$this->assertFalse((new ActorGroups($users, $groups))->isInAny(actor: 'ghost', groups: ['teachers']));
	}//end testUnknownUserDoesNotQualify()
}//end class
