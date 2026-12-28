<?php

/**
 * ServiceOverrideRegistrar tests.
 *
 * Each factory the registrar hands the registration context must build
 * Learniq's bespoke class from the container ids it names, so the bespoke one
 * wins over the AppHost's generic alias.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\AppInfo\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo\Registrar;

use OCA\Learniq\AppInfo\Registrar\ServiceOverrideRegistrar;
use OCA\Learniq\Controller\SettingsController;
use OCA\Learniq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCA\Learniq\Repair\InitializeSettings;
use OCA\Learniq\Service\ActionAuthService;
use OCA\Learniq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * Unit tests for the bespoke service overrides.
 */
#[CoversClass(\OCA\Learniq\AppInfo\Registrar\ServiceOverrideRegistrar::class)]
#[UsesClass(\OCA\Learniq\Controller\SettingsController::class)]
#[UsesClass(\OCA\Learniq\Repair\InitializeSettings::class)]
#[UsesClass(\OCA\Learniq\Service\SettingsService::class)]
final class ServiceOverrideRegistrarTest extends TestCase {

	/**
	 * The factories the registrar registered, keyed by service name.
	 *
	 * @var array<string, callable>
	 */
	private array $factories = [];

	/**
	 * The objects the fake container serves, keyed by id.
	 *
	 * @var array<string, object>
	 */
	private array $bindings = [];

	/**
	 * The ids the fake container was asked for, in order.
	 *
	 * @var list<string>
	 */
	private array $requested = [];

	/**
	 * Run the registrar against a recording context and build the container.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory): void {
				$this->factories[$name] = $factory;
			}
		);

		(new ServiceOverrideRegistrar())->register(context: $context, appId: 'learniq-test');

		$this->bindings = [
			'OCP\\IAppConfig'                        => $this->createMock(originalClassName: IAppConfig::class),
			'OCP\\App\\IAppManager'                  => $this->createMock(originalClassName: IAppManager::class),
			'OCP\\IGroupManager'                     => $this->createMock(originalClassName: IGroupManager::class),
			'OCP\\IUserSession'                      => $this->createMock(originalClassName: IUserSession::class),
			'Psr\\Log\\LoggerInterface'              => $this->createMock(originalClassName: LoggerInterface::class),
			'OCP\\IRequest'                          => $this->createMock(originalClassName: IRequest::class),
			SettingsService::class                   => $this->createMock(originalClassName: SettingsService::class),
			ConnectionReportServiceInterface::class  => $this->createMock(originalClassName: ConnectionReportServiceInterface::class),
		];
	}//end setUp()

	/**
	 * A container that serves the bindings and records every id asked for.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				$this->requested[] = $id;
				return $this->bindings[$id];
			}
		);
		return $container;
	}//end container()

	/**
	 * Read a private property of a built object.
	 *
	 * @param object $object   The built object.
	 * @param string $class    The class declaring the property.
	 * @param string $property The property name.
	 *
	 * @return mixed
	 */
	private function property(object $object, string $class, string $property): mixed {
		return (new ReflectionProperty($class, $property))->getValue($object);
	}//end property()

	/**
	 * Exactly the four bespoke services are overridden.
	 *
	 * @return void
	 */
	public function testRegistersTheFourOverrides(): void {
		$this->assertSame(
			expected: [
				SettingsService::class,
				SettingsController::class,
				ActionAuthService::class,
				InitializeSettings::class,
			],
			actual: array_keys($this->factories)
		);
	}//end testRegistersTheFourOverrides()

	/**
	 * The settings service is built from the container's Nextcloud services.
	 *
	 * @return void
	 */
	public function testSettingsServiceFactoryWiresTheContainerServices(): void {
		$container = $this->container();
		$service   = $this->factories[SettingsService::class]($container);

		$this->assertInstanceOf(expected: SettingsService::class, actual: $service);
		$expected = [
			'appConfig'    => 'OCP\\IAppConfig',
			'appManager'   => 'OCP\\App\\IAppManager',
			'groupManager' => 'OCP\\IGroupManager',
			'userSession'  => 'OCP\\IUserSession',
			'logger'       => 'Psr\\Log\\LoggerInterface',
		];
		foreach ($expected as $property => $id) {
			$this->assertSame(
				expected: $this->bindings[$id],
				actual: $this->property(object: $service, class: SettingsService::class, property: $property)
			);
		}

		$this->assertSame(
			expected: $container,
			actual: $this->property(object: $service, class: SettingsService::class, property: 'container')
		);
	}//end testSettingsServiceFactoryWiresTheContainerServices()

	/**
	 * The settings controller gets the bespoke settings service and the reporter.
	 *
	 * @return void
	 */
	public function testSettingsControllerFactoryWiresServiceAndReporter(): void {
		$controller = $this->factories[SettingsController::class]($this->container());

		$this->assertInstanceOf(expected: SettingsController::class, actual: $controller);
		$this->assertSame(
			expected: $this->bindings[SettingsService::class],
			actual: $this->property(object: $controller, class: SettingsController::class, property: 'settingsService')
		);
		$this->assertSame(
			expected: $this->bindings[ConnectionReportServiceInterface::class],
			actual: $this->property(object: $controller, class: SettingsController::class, property: 'connectionReports')
		);
		$this->assertSame(
			expected: ['OCP\\IRequest', SettingsService::class, ConnectionReportServiceInterface::class],
			actual: $this->requested
		);
	}//end testSettingsControllerFactoryWiresServiceAndReporter()

	/**
	 * The action-auth service is Learniq's subtype, built from app config and groups.
	 *
	 * @return void
	 */
	public function testActionAuthFactoryBuildsTheLearniqSubtype(): void {
		$service = $this->factories[ActionAuthService::class]($this->container());

		$this->assertInstanceOf(expected: ActionAuthService::class, actual: $service);
		$this->assertSame(expected: ['OCP\\IAppConfig', 'OCP\\IGroupManager'], actual: $this->requested);
	}//end testActionAuthFactoryBuildsTheLearniqSubtype()

	/**
	 * The repair step gets the bespoke settings service and the logger.
	 *
	 * @return void
	 */
	public function testInitializeSettingsFactoryWiresServiceAndLogger(): void {
		$step = $this->factories[InitializeSettings::class]($this->container());

		$this->assertInstanceOf(expected: InitializeSettings::class, actual: $step);
		$this->assertSame(
			expected: $this->bindings[SettingsService::class],
			actual: $this->property(object: $step, class: InitializeSettings::class, property: 'settingsService')
		);
		$this->assertSame(
			expected: $this->bindings['Psr\\Log\\LoggerInterface'],
			actual: $this->property(object: $step, class: InitializeSettings::class, property: 'logger')
		);
	}//end testInitializeSettingsFactoryWiresServiceAndLogger()
}//end class
