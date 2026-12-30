<?php

/**
 * Unit tests for the contract bindings: every contract is aliased to a class that implements it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\AppInfo\Registrar
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural composition, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo\Registrar;

use OCA\Learniq\AppInfo\Registrar\ContractBindingsRegistrar;
use OCA\Learniq\Grading\GradingContractBindings;
use OCA\Learniq\Lifecycle\LifecycleContractBindings;
use OCA\Learniq\Listener\ListenerContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The registrar aliases each contract to the class that implements it.
 */
class ContractBindingsRegistrarTest extends TestCase {

	/**
	 * The binding classes that carry a BINDINGS table.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function bindingClasses(): array {
		return [
			'grading' => [GradingContractBindings::class],
			'lifecycle' => [LifecycleContractBindings::class],
			'listener' => [ListenerContractBindings::class],
		];
	}

	/**
	 * Every alias registered by a binding class is a contract implemented by its target.
	 *
	 * @param class-string $class The binding class.
	 *
	 * @return void
	 */
	#[DataProvider('bindingClasses')]
	public function testEveryBindingAliasesAContractToItsImplementation(string $class): void {
		$table = (new ReflectionClass($class))->getReflectionConstant('BINDINGS')->getValue();
		$this->assertNotEmpty($table);

		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases) {
				$aliases[$alias] = $target;
			}
		);

		(new $class())->register($context);

		$this->assertSame($table, $aliases);
		foreach ($aliases as $contract => $implementation) {
			$this->assertTrue(interface_exists($contract), "$contract is not an interface");
			$this->assertTrue(class_exists($implementation), "$implementation does not exist");
			$this->assertTrue(is_subclass_of($implementation, $contract), "$implementation does not implement $contract");
		}
	}

	/**
	 * The registrar registers the grading, lifecycle and listener aliases among its own.
	 *
	 * @return void
	 */
	public function testRegistrarIncludesEveryBindingTable(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases) {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindingsRegistrar())->register($context);

		foreach (self::bindingClasses() as [$class]) {
			$table = (new ReflectionClass($class))->getReflectionConstant('BINDINGS')->getValue();
			foreach ($table as $contract => $implementation) {
				$this->assertSame($implementation, $aliases[$contract] ?? null, "$contract missing from the registrar");
			}
		}
	}
}//end class
