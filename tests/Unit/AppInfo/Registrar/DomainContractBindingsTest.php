<?php

/**
 * Learniq domain contract bindings tests
 *
 * The portal, proctoring and timetabling binding classes alias each contract to
 * its implementation, and the service registrar hands its context to the
 * contract bindings.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\AppInfo\Registrar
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo\Registrar;

use OCA\Learniq\Portal\PortalContractBindings;
use OCA\Learniq\Proctoring\ProctoringContractBindings;
use OCA\Learniq\Service\ContractBindings;
use OCA\Learniq\Service\ServiceRegistrar;
use OCA\Learniq\Timetabling\TimetablingContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each binding class registers exactly its table, and every entry is a real contract.
 */
class DomainContractBindingsTest extends TestCase {

	/**
	 * The binding classes covered here.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function bindingClasses(): array {
		return [
			'portal' => [PortalContractBindings::class],
			'proctoring' => [ProctoringContractBindings::class],
			'timetabling' => [TimetablingContractBindings::class],
		];
	}//end bindingClasses()

	/**
	 * Collect the aliases a callable registers on a mocked context.
	 *
	 * @param callable $register Receives the context.
	 *
	 * @return array<string, string> Contract to implementation.
	 */
	private function aliasesRegisteredBy(callable $register): array {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		$register($context);

		return $aliases;
	}//end aliasesRegisteredBy()

	/**
	 * Every alias is a contract interface whose target implements it, and the whole table is registered.
	 *
	 * @param class-string $class The binding class.
	 *
	 * @return void
	 */
	#[DataProvider('bindingClasses')]
	public function testEveryBindingAliasesAContractToItsImplementation(string $class): void {
		$table = (new ReflectionClass($class))->getReflectionConstant('BINDINGS')->getValue();
		$this->assertNotEmpty($table);

		$aliases = $this->aliasesRegisteredBy(static fn (IRegistrationContext $context) => (new $class())->register($context));

		$this->assertSame($table, $aliases);
		foreach ($aliases as $contract => $implementation) {
			$this->assertTrue(interface_exists($contract), "$contract is not an interface");
			$this->assertTrue(class_exists($implementation), "$implementation does not exist");
			$this->assertTrue(is_subclass_of($implementation, $contract), "$implementation does not implement $contract");
		}
	}//end testEveryBindingAliasesAContractToItsImplementation()

	/**
	 * A contract is bound to one implementation only, so no two bindings fight.
	 *
	 * @return void
	 */
	public function testNoContractIsBoundByTwoClasses(): void {
		$seen = [];
		foreach (self::bindingClasses() as [$class]) {
			foreach (array_keys((new ReflectionClass($class))->getReflectionConstant('BINDINGS')->getValue()) as $contract) {
				$this->assertArrayNotHasKey($contract, $seen, $contract . ' is bound by ' . $class . ' and ' . ($seen[$contract] ?? 'nobody'));
				$seen[$contract] = $class;
			}
		}
	}//end testNoContractIsBoundByTwoClasses()

	/**
	 * The service registrar registers what the contract bindings register, nothing less.
	 *
	 * @return void
	 */
	public function testServiceRegistrarRegistersTheContractBindings(): void {
		$expected = $this->aliasesRegisteredBy(static fn (IRegistrationContext $context) => (new ContractBindings())->register(context: $context));
		$actual   = $this->aliasesRegisteredBy(static fn (IRegistrationContext $context) => (new ServiceRegistrar())->register($context));

		$this->assertNotEmpty($expected);
		$this->assertSame($expected, $actual);
	}//end testServiceRegistrarRegistersTheContractBindings()
}//end class
