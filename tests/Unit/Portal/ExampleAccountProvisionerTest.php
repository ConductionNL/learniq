<?php

/**
 * Learniq ExampleAccountProvisioner unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ExampleAccountProvisioner;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Creating and naming the staff accounts a portal names.
 */
class ExampleAccountProvisionerTest extends TestCase {

	/**
	 * A user double with a display name that can be changed.
	 *
	 * @param string $uid   The user id.
	 * @param string $name  The display name.
	 * @param string $email The email address.
	 *
	 * @return IUser
	 */
	private function user(string $uid, string $name, string $email=''): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getSystemEMailAddress')->willReturnCallback(static function () use (&$email): ?string {
			if ($email === '') {
				return null;
			}

			return $email;
		});
		$user->method('setSystemEMailAddress')->willReturnCallback(static function (string $next) use (&$email): void {
			$email = $next;
		});
		$user->method('getDisplayName')->willReturnCallback(static function () use (&$name): string {
			return $name;
		});
		$user->method('setDisplayName')->willReturnCallback(static function (string $next) use (&$name): bool {
			$name = $next;
			return true;
		});
		return $user;
	}//end user()

	/**
	 * A missing account is created with the name; an unnamed one is named; a chosen name is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-the-staff-a-portal-names-have-accounts-with-those-names
	 */
	public function testAccountsAreCreatedOrNamedAndAChosenNameIsKept(): void {
		$unnamed = $this->user(uid: 'po-leerkracht-07', name: 'po-leerkracht-07');
		$chosen  = $this->user(uid: 'po-ib-01', name: 'Marieke (IB)');
		$created = $this->user(uid: 'po-leerkracht-09', name: 'po-leerkracht-09');

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([
			['po-leerkracht-09', null],
			['po-leerkracht-07', $unnamed],
			['po-ib-01', $chosen],
		]);
		$users->expects(self::once())->method('createUser')
			->with('po-leerkracht-09', self::callback(static fn (string $password): bool => strlen($password) === 72))
			->willReturn($created);

		$instructors = $this->createMock(IGroup::class);
		$instructors->method('inGroup')->willReturn(false);
		$instructors->expects(self::exactly(2))->method('addUser');
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(static fn (string $id): ?IGroup => ($id === 'instructors' ? $instructors : null));

		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('x', 72));

		$counts = (new ExampleAccountProvisioner($users, $groups, $random, $this->createMock(LoggerInterface::class)))->provision([
			['userId' => 'po-leerkracht-09', 'displayName' => 'Meester Daan', 'groups' => ['instructors']],
			['userId' => 'po-leerkracht-07', 'displayName' => 'Juf Esra', 'groups' => ['instructors']],
			['userId' => 'po-ib-01', 'displayName' => 'Marieke de Wit', 'groups' => ['coordinators']],
			['userId' => '', 'displayName' => 'Nobody'],
		]);

		self::assertSame(['created' => 1, 'named' => 1, 'kept' => 1, 'failed' => 0], $counts);
		self::assertSame('Meester Daan', $created->getDisplayName());
		self::assertSame('Juf Esra', $unnamed->getDisplayName());
		self::assertSame('Marieke (IB)', $chosen->getDisplayName());
	}//end testAccountsAreCreatedOrNamedAndAChosenNameIsKept()

	/**
	 * A backend that refuses is counted as failed, not thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-the-staff-a-portal-names-have-accounts-with-those-names
	 */
	public function testARefusedAccountIsCountedAsFailed(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$users->method('createUser')->willReturn(false);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('x', 72));

		$counts = (new ExampleAccountProvisioner($users, $this->createMock(IGroupManager::class), $random, $this->createMock(LoggerInterface::class)))
			->provision([['userId' => 'po-directeur-01', 'displayName' => 'Hanneke Postma']]);

		self::assertSame(['created' => 0, 'named' => 0, 'kept' => 0, 'failed' => 1], $counts);
	}//end testARefusedAccountIsCountedAsFailed()

	/**
	 * A declared email address is written on an account without one; an
	 * address of the account's own is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-account-may-declare-its-email-address
	 */
	public function testADeclaredEmailIsWrittenOnlyWhereNoneIsSet(): void {
		$created = $this->user(uid: 'vo-docent-01', name: 'vo-docent-01');
		$own     = $this->user(uid: 'vo-decaan-01', name: 'Marloes Peters', email: 'marloes@thuis.example');

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnMap([
			['vo-docent-01', null],
			['vo-decaan-01', $own],
		]);
		$users->method('createUser')->willReturn($created);
		$random = $this->createMock(originalClassName: ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('x', 72));

		$provisioner = new ExampleAccountProvisioner(
			userManager: $users,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			random: $random,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$provisioner->provision(accounts: [
			['userId' => 'vo-docent-01', 'displayName' => 'Pieter Jansen', 'email' => 'pieter.jansen@zuiddrechtcollege.example'],
			['userId' => 'vo-decaan-01', 'displayName' => 'Marloes Peters', 'email' => 'marloes.peters@zuiddrechtcollege.example'],
		]);

		self::assertSame(expected: 'pieter.jansen@zuiddrechtcollege.example', actual: $created->getSystemEMailAddress());
		self::assertSame(expected: 'marloes@thuis.example', actual: $own->getSystemEMailAddress());
	}//end testADeclaredEmailIsWrittenOnlyWhereNoneIsSet()
	/**
	 * The po and vo sets declare the story's accounts the provisioner reads:
	 * Meester Daan in instructors, and Pieter Jansen with his school address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-meester-daan-has-his-name
	 * @spec openspec/specs/example-sets/spec.md#scenario-pieter-jansen-gets-his-school-address
	 */
	public function testThePoAndVoSetsDeclareTheStoryAccounts(): void {
		$declared = static function (string $set, string $userId): array {
			$file = dirname(__DIR__, 3) . '/lib/Settings/portals/' . $set . '.json';
			$json = json_decode((string)file_get_contents($file), true);
			$hits = array_values(array_filter($json['accounts'] ?? [], static fn (array $account): bool => ($account['userId'] ?? '') === $userId));
			self::assertCount(1, $hits, $set . ' declares ' . $userId . ' once');
			return $hits[0];
		};

		$daan = $declared('po', 'po-leerkracht-09');
		self::assertSame('Meester Daan', $daan['displayName']);
		self::assertContains('instructors', $daan['groups']);

		$pieter = $declared('vo', 'vo-docent-01');
		self::assertSame('Pieter Jansen', $pieter['displayName']);
		self::assertSame('pieter.jansen@zuiddrechtcollege.example', $pieter['email']);
	}//end testThePoAndVoSetsDeclareTheStoryAccounts()
}//end class
