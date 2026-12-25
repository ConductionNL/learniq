<?php

/**
 * Every Kernel contract is bound to a Service class that implements it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 *
 * @spec exclude Structural composition, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * ContractBindings registers one alias per contract, and each alias resolves to a class that implements it.
 */
#[CoversClass(ContractBindings::class)]
class ContractBindingsTest extends TestCase {

	/**
	 * The aliases ContractBindings registers, in order.
	 *
	 * @return array<string, string> Contract => implementation.
	 */
	private function registered(): array {
		$aliases = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases, $context): IRegistrationContext {
				$aliases[$alias] = $target;

				return $context;
			}
		);

		(new ContractBindings())->register($context);

		return $aliases;
	}//end registered()

	/**
	 * The BINDINGS constant, read directly.
	 *
	 * @return array<string, string>
	 */
	private static function declared(): array {
		return (new ReflectionClass(ContractBindings::class))->getConstant('BINDINGS');
	}//end declared()

	/**
	 * register() aliases every declared contract to its implementation, and nothing else.
	 *
	 * @return void
	 */
	public function testRegisterAliasesEveryDeclaredBinding(): void {
		$declared = self::declared();

		$this->assertNotEmpty(actual: $declared);
		$this->assertSame(expected: $declared, actual: $this->registered());
	}//end testRegisterAliasesEveryDeclaredBinding()

	/**
	 * Every contract key is an interface that exists.
	 *
	 * @return void
	 */
	public function testEveryContractIsAnExistingInterface(): void {
		$missing = [];
		foreach (array_keys(self::declared()) as $contract) {
			if (interface_exists($contract) === false) {
				$missing[] = $contract;
			}
		}

		$this->assertSame(expected: [], actual: $missing, message: 'Contracts that are not interfaces: ' . implode(', ', $missing));
	}//end testEveryContractIsAnExistingInterface()

	/**
	 * Every implementation is a concrete class that implements the contract it is bound to.
	 *
	 * @return void
	 */
	public function testEveryImplementationImplementsItsContract(): void {
		$wrong = [];
		foreach (self::declared() as $contract => $implementation) {
			if (class_exists($implementation) === false
				|| (new ReflectionClass($implementation))->isInstantiable() === false
				|| is_subclass_of($implementation, $contract) === false
			) {
				$wrong[] = $contract . ' => ' . $implementation;
			}
		}

		$this->assertSame(expected: [], actual: $wrong, message: 'Bindings that do not resolve: ' . implode('; ', $wrong));
	}//end testEveryImplementationImplementsItsContract()
}//end class
