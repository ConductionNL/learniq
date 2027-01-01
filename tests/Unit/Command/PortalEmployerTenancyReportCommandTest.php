<?php

/**
 * Tests for PortalEmployerTenancyReportCommand.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Command;

use OCA\Learniq\Command\PortalEmployerTenancyReportCommand;
use OCA\Learniq\Kernel\Contracts\EmployerCompanyTenancyInterface;
use OCA\Learniq\Portal\EmployerAccounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The report lists the employer accounts whose company lies outside their
 * portal's organisation, changes nothing, and says when its listing was cut short.
 */
#[CoversClass(PortalEmployerTenancyReportCommand::class)]
class PortalEmployerTenancyReportCommandTest extends TestCase {

	private const NOT_HELD = 'outside';

	/**
	 * Two accounts of organisation `acme` and one of `beta`.
	 *
	 * @return list<array{subjectRef: string, organisation: string, organisationRef: string}>
	 */
	private static function accounts(): array {
		return [
			['subjectRef' => 's-1', 'organisation' => 'acme', 'organisationRef' => 'o-1'],
			['subjectRef' => 's-2', 'organisation' => 'acme', 'organisationRef' => 'o-2'],
			['subjectRef' => 's-3', 'organisation' => 'beta', 'organisationRef' => 'o-3'],
		];
	}//end accounts()

	/**
	 * The command over a listing and a tenancy that holds only for the organisation refs given.
	 *
	 * @param array<int, array<string, string>>|RuntimeException $listing  The accounts, or what the listing throws.
	 * @param array<int, string>                                 $holds    The organisation refs whose company is inside.
	 * @param bool                                               $capped   Whether the listing stopped at the cap.
	 *
	 * @return CommandTester
	 */
	private function tester(array|RuntimeException $listing, array $holds=[], bool $capped=false): CommandTester {
		$accounts = $this->createStub(type: EmployerAccounts::class);
		if ($listing instanceof RuntimeException) {
			$accounts->method('withCompany')->willThrowException($listing);
		} else {
			$accounts->method('withCompany')->willReturn($listing);
		}

		$accounts->method('stoppedAtCap')->willReturn($capped);
		$tenancy = $this->createStub(type: EmployerCompanyTenancyInterface::class);
		$tenancy->method('verdict')->willReturnCallback(
			static function (string $organisationRef, string $organisation) use ($holds): string {
				if (in_array($organisationRef, $holds, true) === true) {
					return EmployerCompanyTenancyInterface::HOLDS;
				}

				return self::NOT_HELD;
			}
		);

		return new CommandTester(new PortalEmployerTenancyReportCommand(accounts: $accounts, tenancy: $tenancy));
	}//end tester()

	/**
	 * The command is registered under its name with an optional organisation filter.
	 *
	 * @return void
	 */
	public function testTheCommandIsNamedAndTakesAnOrganisationFilter(): void {
		$definition = (new PortalEmployerTenancyReportCommand(
			accounts: $this->createStub(type: EmployerAccounts::class),
			tenancy: $this->createStub(type: EmployerCompanyTenancyInterface::class)
		));

		$this->assertSame(expected: 'learniq:portal:employer-tenancy-report', actual: $definition->getName());
		$this->assertSame(expected: '', actual: $definition->getDefinition()->getOption(name: 'organisation')->getDefault());
	}//end testTheCommandIsNamedAndTakesAnOrganisationFilter()

	/**
	 * Only the accounts whose company does not hold are listed, tab separated, then the count.
	 *
	 * @return void
	 */
	public function testOnlyTheAccountsOutsideTheirOrganisationAreListed(): void {
		$tester = $this->tester(listing: self::accounts(), holds: ['o-2']);

		$status = $tester->execute(input: []);

		$this->assertSame(expected: Command::SUCCESS, actual: $status);
		$this->assertSame(
			expected: "s-1\tacme\to-1\toutside\ns-3\tbeta\to-3\toutside\n2 of 3 employer accounts name a company outside their portal's organisation.\n",
			actual: $tester->getDisplay()
		);
	}//end testOnlyTheAccountsOutsideTheirOrganisationAreListed()

	/**
	 * The organisation option narrows the check to that slug and the count to its accounts.
	 *
	 * @return void
	 */
	public function testTheOrganisationOptionNarrowsTheReport(): void {
		$tester = $this->tester(listing: self::accounts(), holds: []);

		$tester->execute(input: ['--organisation' => ' acme ']);

		$this->assertSame(
			expected: "s-1\tacme\to-1\toutside\ns-2\tacme\to-2\toutside\n2 of 2 employer accounts name a company outside their portal's organisation.\n",
			actual: $tester->getDisplay()
		);
	}//end testTheOrganisationOptionNarrowsTheReport()

	/**
	 * When every company holds, nothing is listed and the count says so.
	 *
	 * @return void
	 */
	public function testNothingIsListedWhenEveryCompanyHolds(): void {
		$tester = $this->tester(listing: self::accounts(), holds: ['o-1', 'o-2', 'o-3']);

		$status = $tester->execute(input: []);

		$this->assertSame(expected: Command::SUCCESS, actual: $status);
		$this->assertSame(expected: "0 of 3 employer accounts name a company outside their portal's organisation.\n", actual: $tester->getDisplay());
	}//end testNothingIsListedWhenEveryCompanyHolds()

	/**
	 * A listing that stopped at its cap is said so after the count.
	 *
	 * @return void
	 */
	public function testACappedListingIsNoted(): void {
		$tester = $this->tester(listing: [self::accounts()[0]], holds: ['o-1'], capped: true);

		$tester->execute(input: []);

		$this->assertStringEndsWith(
			suffix: sprintf("The listing stopped at %d accounts; there may be more that this report did not check.\n", EmployerAccounts::CAP),
			string: $tester->getDisplay()
		);
	}//end testACappedListingIsNoted()

	/**
	 * Accounts that cannot be read fail the command with the reason, and nothing is counted.
	 *
	 * @return void
	 */
	public function testUnreadableAccountsFailTheCommand(): void {
		$tester = $this->tester(listing: new RuntimeException('register gone'));

		$status = $tester->execute(input: []);

		$this->assertSame(expected: Command::FAILURE, actual: $status);
		$this->assertSame(expected: "The employer accounts could not be read: register gone\n", actual: $tester->getDisplay());
	}//end testUnreadableAccountsFailTheCommand()
}//end class
