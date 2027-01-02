<?php

/**
 * ServiceRegistrar: the Service component registers its contract bindings with the container.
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
use OCA\Learniq\Service\ServiceRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Registering the Service component binds every Kernel contract to its implementation.
 */
#[CoversClass(ServiceRegistrar::class)]
#[UsesClass(ContractBindings::class)]
final class ServiceRegistrarTest extends TestCase {

	/**
	 * A registration context that records every alias it is given.
	 *
	 * @param array<string, string> $aliases Filled with contract => implementation.
	 *
	 * @return IRegistrationContext
	 */
	private function recordingContext(array &$aliases): IRegistrationContext {
		$context = $this->createMock(type: IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases, $context): IRegistrationContext {
				$aliases[$alias] = $target;

				return $context;
			}
		);

		return $context;
	}//end recordingContext()

	/**
	 * Registering binds exactly the contracts ContractBindings declares, to the classes it names.
	 *
	 * @return void
	 */
	public function testRegisterBindsEveryDeclaredContract(): void {
		$aliases = [];
		(new ServiceRegistrar())->register(context: $this->recordingContext(aliases: $aliases));

		$declared = (new ReflectionClass(ContractBindings::class))->getConstant('BINDINGS');

		$this->assertNotEmpty(actual: $declared);
		$this->assertSame(expected: $declared, actual: $aliases);
	}//end testRegisterBindsEveryDeclaredContract()

	/**
	 * Registering twice into one context repeats the same aliases and adds none.
	 *
	 * @return void
	 */
	public function testRegisteringTwiceAddsNothingNew(): void {
		$aliases = [];
		$context = $this->recordingContext(aliases: $aliases);

		(new ServiceRegistrar())->register(context: $context);
		$once = $aliases;
		(new ServiceRegistrar())->register(context: $context);

		$this->assertSame(expected: $once, actual: $aliases);
	}//end testRegisteringTwiceAddsNothingNew()
}//end class
