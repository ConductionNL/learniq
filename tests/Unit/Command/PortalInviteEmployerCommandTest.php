<?php

/**
 * The occ command that invites a client company's contact person to the employer portal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Command;

use OCA\Learniq\Command\PortalInviteEmployerCommand;
use OCA\Learniq\Kernel\Contracts\EmployerPortalInvitationInterface;
use OCA\Learniq\Kernel\Contracts\PortalTenantsInterface;
use OCA\Learniq\Portal\PortalTenant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(\OCA\Learniq\Command\PortalInviteEmployerCommand::class)]
#[UsesClass(\OCA\Learniq\Portal\PortalTenant::class)]
class PortalInviteEmployerCommandTest extends TestCase {

	/**
	 * A tester for the command over a portal that knows the `esdoorn` organisation and answers an invitation as told.
	 *
	 * @param array<string, mixed>|null $answer The invitation's answer; null makes the invitation fail the test if called.
	 *
	 * @return CommandTester
	 */
	private function tester(?array $answer): CommandTester {
		$tenant = new PortalTenant('esdoorn', 'tenant-uuid');
		$tenants = $this->createMock(originalClassName: PortalTenantsInterface::class);
		$tenants->method('bySlug')->willReturnCallback(static fn (string $slug): ?PortalTenant => match ($slug) {
				'esdoorn' => $tenant,
				default => null,
			});

		$invitations = $this->createMock(originalClassName: EmployerPortalInvitationInterface::class);
		if ($answer === null) {
			$invitations->expects($this->never())->method('invite');
		} else {
			$invitations->expects($this->once())->method('invite')->with('company-1', $tenant, 'contact@example.test')->willReturn($answer);
		}

		return new CommandTester(new PortalInviteEmployerCommand($invitations, $tenants));
	}//end tester()

	/**
	 * The command is named and takes the company, the organisation and an optional address.
	 *
	 * @return void
	 */
	public function testTheCommandIsNamedAndTakesItsArguments(): void {
		$command = new PortalInviteEmployerCommand(
			$this->createMock(originalClassName: EmployerPortalInvitationInterface::class),
			$this->createMock(originalClassName: PortalTenantsInterface::class)
		);

		$this->assertSame('learniq:portal:invite-employer', $command->getName());
		$this->assertSame(['organisationRef', 'organisation', 'email'], array_keys($command->getDefinition()->getArguments()));
		$this->assertTrue($command->getDefinition()->getArgument('organisationRef')->isRequired());
		$this->assertFalse($command->getDefinition()->getArgument('email')->isRequired());
	}//end testTheCommandIsNamedAndTakesItsArguments()

	/**
	 * An invited company's contact is reported with the portal account, and the address is passed on.
	 *
	 * @return void
	 */
	public function testAnInvitedContactIsReported(): void {
		$tester = $this->tester(['status' => 'invited', 'subjectRef' => 'subject-9']);

		$code = $tester->execute(['organisationRef' => 'company-1', 'organisation' => 'esdoorn', 'email' => 'contact@example.test']);

		$this->assertSame(Command::SUCCESS, $code);
		$this->assertStringContainsString('Invited. Portal account: subject-9', $tester->getDisplay());
	}//end testAnInvitedContactIsReported()

	/**
	 * A refused invitation fails the command and names the reason, or says it is unknown.
	 *
	 * @return void
	 */
	public function testARefusedInvitationFailsWithItsReason(): void {
		$refused = $this->tester(['status' => 'refused', 'reason' => 'no-contact-email']);
		$code = $refused->execute(['organisationRef' => 'company-1', 'organisation' => 'esdoorn', 'email' => 'contact@example.test']);
		$this->assertSame(Command::FAILURE, $code);
		$this->assertStringContainsString('Not invited: no-contact-email', $refused->getDisplay());

		$unknown = $this->tester(['status' => 'refused']);
		$unknown->execute(['organisationRef' => 'company-1', 'organisation' => 'esdoorn', 'email' => 'contact@example.test']);
		$this->assertStringContainsString('Not invited: unknown', $unknown->getDisplay());
	}//end testARefusedInvitationFailsWithItsReason()

	/**
	 * An organisation the portal does not know fails before any invitation is sent.
	 *
	 * @return void
	 */
	public function testAnUnknownOrganisationIsRefused(): void {
		$tester = $this->tester(null);

		$code = $tester->execute(['organisationRef' => 'company-1', 'organisation' => 'nowhere']);

		$this->assertSame(Command::FAILURE, $code);
		$this->assertStringContainsString('Not invited: organisation-unknown', $tester->getDisplay());
	}//end testAnUnknownOrganisationIsRefused()
}//end class
