<?php

/**
 * Lifecycle contract bindings tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conductio.nl>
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

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Kernel\Contracts\AssessmentScoringHandlerInterface;
use OCA\Learniq\Kernel\Contracts\SessionChangeGuardInterface;
use OCA\Learniq\Kernel\Contracts\SubmissionWindowGuardInterface;
use OCA\Learniq\Lifecycle\AssessmentScoringHandler;
use OCA\Learniq\Lifecycle\LifecycleContractBindings;
use OCA\Learniq\Lifecycle\SessionChangeGuard;
use OCA\Learniq\Lifecycle\SubmissionWindowGuard;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every Lifecycle contract is aliased to the class that implements it.
 */
#[CoversClass(LifecycleContractBindings::class)]
class LifecycleContractBindingsTest extends TestCase {

	/**
	 * Register records each alias exactly once, contract first.
	 *
	 * @return array<string, string> Contract => implementation as registered
	 */
	private function registeredAliases(): array {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(3))
			->method('registerServiceAlias')
			->willReturnCallback(
				function (string $alias, string $target) use (&$aliases): void {
					$this->assertArrayNotHasKey($alias, $aliases, 'A contract is aliased once.');
					$aliases[$alias] = $target;
				}
			);
		(new LifecycleContractBindings())->register($context);

		return $aliases;
	}//end registeredAliases()

	/**
	 * The three Lifecycle contracts map to their implementations.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToItsImplementation(): void {
		$this->assertSame(
			[
				AssessmentScoringHandlerInterface::class => AssessmentScoringHandler::class,
				SessionChangeGuardInterface::class => SessionChangeGuard::class,
				SubmissionWindowGuardInterface::class => SubmissionWindowGuard::class,
			],
			$this->registeredAliases()
		);
	}//end testEveryContractIsAliasedToItsImplementation()

	/**
	 * An alias that points at a class which does not implement its contract
	 * would fail at resolution time, so each target implements its contract.
	 *
	 * @return void
	 */
	public function testEveryTargetImplementsItsContract(): void {
		foreach ($this->registeredAliases() as $contract => $implementation) {
			$this->assertTrue(
				is_a($implementation, $contract, true),
				$implementation . ' must implement ' . $contract
			);
		}
	}//end testEveryTargetImplementsItsContract()
}//end class
