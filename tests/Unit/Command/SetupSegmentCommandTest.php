<?php

/**
 * Tests for the setup segment command.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Command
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Command;

use OCA\Learniq\Command\SetupSegmentCommand;
use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command stores the segment the way the wizard's segment step does.
 */
#[CoversClass(\OCA\Learniq\Command\SetupSegmentCommand::class)]
class SetupSegmentCommandTest extends TestCase {

	/**
	 * Build a tester.
	 *
	 * @param SegmentServiceInterface $segments The segment service mock.
	 * @param array<int, string>|null $admins   Members of the admin group, null for no group.
	 * @param bool                    $exists   What userExists answers.
	 *
	 * @return CommandTester
	 */
	private function tester(SegmentServiceInterface $segments, ?array $admins = ['admin'], bool $exists = true): CommandTester {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturn($exists);

		$groups = $this->createMock(IGroupManager::class);
		$group  = null;
		if ($admins !== null) {
			$group   = $this->createMock(IGroup::class);
			$members = [];
			foreach ($admins as $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$members[] = $user;
			}

			$group->method('getUsers')->willReturn($members);
		}

		$groups->method('get')->with('admin')->willReturn($group);

		return new CommandTester(new SetupSegmentCommand(segments: $segments, users: $users, groups: $groups));
	}//end tester()

	/**
	 * Without --by the first admin is stamped.
	 *
	 * @return void
	 */
	public function testStoresTheSegmentAsTheFirstAdmin(): void {
		$segments = $this->createMock(SegmentServiceInterface::class);
		$segments->expects(self::once())->method('setSegment')->with('vo', 'admin');

		$tester = $this->tester(segments: $segments, admins: ['zz-beheer', 'admin']);
		$tester->execute(['--segment' => 'vo']);

		self::assertSame(Command::SUCCESS, $tester->getStatusCode());
		self::assertStringContainsString('Segment: vo, chosen by admin', $tester->getDisplay());
	}//end testStoresTheSegmentAsTheFirstAdmin()

	/**
	 * --by names the chooser.
	 *
	 * @return void
	 */
	public function testStampsTheGivenUser(): void {
		$segments = $this->createMock(SegmentServiceInterface::class);
		$segments->expects(self::once())->method('setSegment')->with('po', 'directeur');

		$tester = $this->tester(segments: $segments);
		$tester->execute(['--segment' => 'po', '--by' => 'directeur']);

		self::assertSame(Command::SUCCESS, $tester->getStatusCode());
	}//end testStampsTheGivenUser()

	/**
	 * An unknown code writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-an-unknown-code-is-refused
	 */
	public function testRefusesAnUnknownSegment(): void {
		$segments = $this->createMock(SegmentServiceInterface::class);
		$segments->expects(self::never())->method('setSegment');

		$tester = $this->tester(segments: $segments);
		$tester->execute(['--segment' => 'kindergarten']);

		self::assertSame(Command::INVALID, $tester->getStatusCode());
	}//end testRefusesAnUnknownSegment()

	/**
	 * A --by user that does not exist writes nothing.
	 *
	 * @return void
	 */
	public function testRefusesAnUnknownUser(): void {
		$segments = $this->createMock(SegmentServiceInterface::class);
		$segments->expects(self::never())->method('setSegment');

		$tester = $this->tester(segments: $segments, exists: false);
		$tester->execute(['--segment' => 'vo', '--by' => 'niemand']);

		self::assertSame(Command::FAILURE, $tester->getStatusCode());
	}//end testRefusesAnUnknownUser()

	/**
	 * Without an admin group the segment is stored without a chooser.
	 *
	 * @return void
	 */
	public function testStoresWithoutChooserWhenNoAdminExists(): void {
		$segments = $this->createMock(SegmentServiceInterface::class);
		$segments->expects(self::once())->method('setSegment')->with('vo', null);

		$tester = $this->tester(segments: $segments, admins: null);
		$tester->execute(['--segment' => 'vo']);

		self::assertSame(Command::SUCCESS, $tester->getStatusCode());
		self::assertStringContainsString('not counted as chosen', $tester->getDisplay());
	}//end testStoresWithoutChooserWhenNoAdminExists()

	/**
	 * An admin group without members is no chooser either.
	 *
	 * @return void
	 */
	public function testStoresWithoutChooserWhenTheAdminGroupIsEmpty(): void {
		$segments = $this->createMock(SegmentServiceInterface::class);
		$segments->expects(self::once())->method('setSegment')->with('vo', null);

		$tester = $this->tester(segments: $segments, admins: []);
		$tester->execute(['--segment' => 'vo']);

		self::assertSame(Command::SUCCESS, $tester->getStatusCode());
		self::assertStringContainsString('not counted as chosen', $tester->getDisplay());
	}//end testStoresWithoutChooserWhenTheAdminGroupIsEmpty()
}//end class
