<?php
/**
 * Learniq PortalContractBindings tests
 *
 * Every Kernel contract that a caller type-hints is aliased to the Portal class that implements it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude Structural composition, no functional requirement.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Kernel\Contracts\BpvPortalInvitationInterface;
use OCA\Learniq\Kernel\Contracts\CallerOrganisationsInterface;
use OCA\Learniq\Kernel\Contracts\EmployerCompanyTenancyInterface;
use OCA\Learniq\Kernel\Contracts\EmployerPortalInvitationInterface;
use OCA\Learniq\Kernel\Contracts\EmployerSitePagesInterface;
use OCA\Learniq\Kernel\Contracts\ExamplePortalAccountGrantsInterface;
use OCA\Learniq\Kernel\Contracts\ExamplePortalProvisionerInterface;
use OCA\Learniq\Kernel\Contracts\GuardianPortalInvitationInterface;
use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Kernel\Contracts\PortalTenantsInterface;
use OCA\Learniq\Portal\PortalContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the contract to implementation aliases.
 *
 * @spec exclude Structural composition, no functional requirement.
 */
class PortalContractBindingsTest extends TestCase {

	/**
	 * Register through a mock that collects the aliases.
	 *
	 * @return array<string, string>
	 */
	private function collect(): array {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new PortalContractBindings())->register($context);

		return $aliases;
	}//end collect()

	/**
	 * Each of the ten contracts is registered once, to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToAnImplementationOfIt(): void {
		$aliases = $this->collect();

		$this->assertEqualsCanonicalizing(
			[
				BpvPortalInvitationInterface::class,
				CallerOrganisationsInterface::class,
				EmployerCompanyTenancyInterface::class,
				EmployerPortalInvitationInterface::class,
				EmployerSitePagesInterface::class,
				ExamplePortalAccountGrantsInterface::class,
				ExamplePortalProvisionerInterface::class,
				GuardianPortalInvitationInterface::class,
				PortalAssertionVerifierInterface::class,
				PortalTenantsInterface::class,
			],
			array_keys($aliases)
		);

		foreach ($aliases as $contract => $implementation) {
			$this->assertTrue(class_exists($implementation), $implementation . ' exists');
			$this->assertTrue(is_subclass_of($implementation, $contract), $implementation . ' implements ' . $contract);
		}
	}//end testEveryContractIsAliasedToAnImplementationOfIt()

	/**
	 * Registering twice gives the same aliases, so a repeated bootstrap changes nothing.
	 *
	 * @return void
	 */
	public function testRegisteringTwiceGivesTheSameAliases(): void {
		$this->assertSame($this->collect(), $this->collect());
	}//end testRegisteringTwiceGivesTheSameAliases()
}//end class
