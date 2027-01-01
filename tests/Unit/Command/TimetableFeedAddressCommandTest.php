<?php

/**
 * Tests for the timetable feed address command.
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

use OCA\Learniq\Command\TimetableFeedAddressCommand;
use OCA\Learniq\Kernel\Contracts\TimetableFeedTokenServiceInterface;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command issues a token for an existing user and prints the feed address.
 */
#[CoversClass(\OCA\Learniq\Command\TimetableFeedAddressCommand::class)]
class TimetableFeedAddressCommandTest extends TestCase {

	private const TOKEN = 'ab12';

	/**
	 * Run the command.
	 *
	 * @param bool                 $exists  Whether the user exists.
	 * @param array<string, mixed> $options Extra input.
	 * @param int                  $issues  How often a token may be issued.
	 *
	 * @return CommandTester
	 */
	private function runCommand(bool $exists, array $options = [], int $issues = 1): CommandTester {
		$tokens = $this->createMock(TimetableFeedTokenServiceInterface::class);
		$tokens->expects(self::exactly($issues))->method('issue')->with('vo-leerling-121')->willReturn(self::TOKEN);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://school.example/index.php/apps/learniq/api/timetable/feed/' . self::TOKEN . '.ics');
		$urls->method('linkToRoute')->with('learniq.timetableFeed.feed', ['token' => self::TOKEN])
			->willReturn('/index.php/apps/learniq/api/timetable/feed/' . self::TOKEN . '.ics');

		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturn($exists);

		$tester = new CommandTester(new TimetableFeedAddressCommand(tokens: $tokens, urls: $urls, users: $users));
		$tester->execute(['uid' => 'vo-leerling-121'] + $options);
		return $tester;
	}//end runCommand()

	/**
	 * Without options the address is on the instance's own base.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-calendar-feed/spec.md#scenario-a-seed-subscribes-a-pupils-calendar-to-her-timetable
	 */
	public function testPrintsTheInstanceAddress(): void {
		$tester = $this->runCommand(exists: true);
		self::assertSame(Command::SUCCESS, $tester->getStatusCode());
		self::assertSame("https://school.example/index.php/apps/learniq/api/timetable/feed/ab12.ics\n", $tester->getDisplay());
	}//end testPrintsTheInstanceAddress()

	/**
	 * --base-url builds the address on the given base, without a doubled slash.
	 *
	 * @return void
	 */
	public function testBaseUrl(): void {
		$tester = $this->runCommand(exists: true, options: ['--base-url' => 'http://localhost/']);
		self::assertSame("http://localhost/index.php/apps/learniq/api/timetable/feed/ab12.ics\n", $tester->getDisplay());
	}//end testBaseUrl()

	/**
	 * --webcal prints the webcal:// form.
	 *
	 * @return void
	 */
	public function testWebcal(): void {
		$tester = $this->runCommand(exists: true, options: ['--base-url' => 'http://localhost', '--webcal' => true]);
		self::assertSame("webcal://localhost/index.php/apps/learniq/api/timetable/feed/ab12.ics\n", $tester->getDisplay());
	}//end testWebcal()

	/**
	 * An unknown user is refused and no token is issued.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-calendar-feed/spec.md#scenario-an-unknown-user-is-refused
	 */
	public function testUnknownUserIsRefused(): void {
		$tester = $this->runCommand(exists: false, issues: 0);
		self::assertSame(Command::FAILURE, $tester->getStatusCode());
		self::assertStringContainsString('No such user: vo-leerling-121', $tester->getDisplay());
	}//end testUnknownUserIsRefused()
}//end class
