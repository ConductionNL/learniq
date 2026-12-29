<?php

/**
 * SettingsService: the app config keys, the admin flag, and the register
 * import through OpenRegister's ConfigurationService.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retrofit-2026-05-25-app-shell-settings/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Service\OpenMaterial\OpenMaterialSettings;
use OCA\Learniq\Service\Settings\AppealTerm;
use OCA\Learniq\Service\Settings\MenuStructure;
use OCA\Learniq\Service\Settings\SchoolPhone;
use OCA\Learniq\Service\SettingsService;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Settings reads and writes, and every import outcome.
 */
#[CoversClass(\OCA\Learniq\Service\SettingsService::class)]
#[UsesClass(\OCA\Learniq\Service\OpenRegisterAppImport::class)]
class SettingsServiceTest extends TestCase {

	/**
	 * The keys the service manages, in order.
	 *
	 * @var list<string>
	 */
	private const KEYS = [
		'register',
		'lti_ags_subscription_id',
		MenuStructure::KEY,
		SchoolYear::KEY,
		AppealTerm::KEY,
		OpenMaterialSettings::ENABLED_KEY,
		OpenMaterialSettings::COLLECTIONS_OFF_KEY,
		OpenMaterialSettings::LINK_COLLECTIONS_KEY,
		SchoolPhone::KEY,
	];

	/**
	 * The stored app config values.
	 *
	 * @var array<string,string>
	 */
	private array $stored = [];

	/**
	 * Every setValueString call: [app, key, value].
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $writes = [];

	/**
	 * Every importFromApp call's named arguments.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $imports = [];

	/**
	 * The service logger.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logger;

	/**
	 * A service over an in-memory app config.
	 *
	 * @param bool        $orInstalled Whether OpenRegister is installed.
	 * @param string|null $uid         The signed-in user, or none.
	 * @param bool        $admin       Whether that user is an admin.
	 * @param mixed       $importAnswer What importFromApp returns, or a Throwable it raises.
	 *
	 * @return SettingsService
	 */
	private function service(bool $orInstalled=true, ?string $uid=null, bool $admin=false, mixed $importAnswer=null): SettingsService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				if ($app !== 'learniq') {
					return 'wrong-app';
				}

				return ($this->stored[$key] ?? $default);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->writes[] = [$app, $key, $value];
				$this->stored[$key] = $value;
				return true;
			}
		);

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'openregister' && $orInstalled);

		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $who): bool => $admin && $who === $uid);

		$importer = new class($this->imports, $importAnswer) {
			/**
			 * Constructor.
			 *
			 * @param array<int,mixed> $calls  Where calls are recorded.
			 * @param mixed            $answer The answer, or a Throwable to raise.
			 */
			public function __construct(private array &$calls, private mixed $answer) {
			}//end __construct()

			/**
			 * Record the import and answer.
			 *
			 * @param string $appId   The app.
			 * @param mixed  $data    The definition.
			 * @param string $version The version.
			 * @param bool   $force   Whether to bypass the version skip.
			 *
			 * @return mixed
			 */
			public function importFromApp(string $appId, mixed $data, string $version, bool $force): mixed {
				$this->calls[] = ['appId' => $appId, 'data' => $data, 'version' => $version, 'force' => $force];
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}//end importFromApp()
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ConfigurationService')->willReturn($importer);

		$this->logger = new CapturingLogger();

		return new SettingsService(
			appConfig: $appConfig,
			appManager: $appManager,
			container: $container,
			groupManager: $groups,
			userSession: $session,
			logger: $this->logger
		);
	}//end service()

	/**
	 * The register definition the service imports, decoded.
	 *
	 * @return array<string,mixed>
	 */
	private static function definition(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
	}//end definition()

	/**
	 * OpenRegister availability is the app manager's answer.
	 *
	 * @return void
	 */
	public function testOpenRegisterAvailabilityIsTheAppManagersAnswer(): void {
		self::assertTrue(condition: $this->service(orInstalled: true)->isOpenRegisterAvailable());
		self::assertFalse(condition: $this->service(orInstalled: false)->isOpenRegisterAvailable());
	}//end testOpenRegisterAvailabilityIsTheAppManagersAnswer()

	/**
	 * Every managed key is read from learniq's config, plus the metadata.
	 *
	 * @spec openspec/specs/nextcloud-app/spec.md#scenario-reading-current-settings
	 *
	 * @return void
	 */
	public function testGetSettingsReadsEveryKeyAndTheMetadata(): void {
		$this->stored = ['register' => 'learniq', SchoolPhone::KEY => '010-1234567', 'unmanaged' => 'x'];

		$settings = $this->service(orInstalled: false, uid: 'alice', admin: true)->getSettings();

		self::assertSame(expected: array_merge(self::KEYS, ['openregisters', 'isAdmin']), actual: array_keys($settings));
		self::assertSame(expected: 'learniq', actual: $settings['register']);
		self::assertSame(expected: '010-1234567', actual: $settings[SchoolPhone::KEY]);
		self::assertSame(expected: '', actual: $settings[MenuStructure::KEY]);
		self::assertFalse(condition: $settings['openregisters']);
		self::assertTrue(condition: $settings['isAdmin']);
	}//end testGetSettingsReadsEveryKeyAndTheMetadata()

	/**
	 * A non-admin and an anonymous caller are not admin.
	 *
	 * @spec openspec/specs/nextcloud-app/spec.md#scenario-reading-current-settings
	 *
	 * @return void
	 */
	public function testNonAdminsAndAnonymousAreNotAdmin(): void {
		self::assertFalse(condition: $this->service(uid: 'bob', admin: false)->getSettings()['isAdmin']);
		self::assertFalse(condition: $this->service(uid: null, admin: true)->getSettings()['isAdmin']);
		self::assertTrue(condition: $this->service(uid: null)->getSettings()['openregisters']);
	}//end testNonAdminsAndAnonymousAreNotAdmin()

	/**
	 * Only managed keys that were sent are written, as strings; the answer is
	 * the settings as they now stand.
	 *
	 * @spec openspec/specs/nextcloud-app/spec.md#scenario-persisting-a-changed-setting
	 *
	 * @return void
	 */
	public function testUpdateWritesOnlyTheManagedKeysSent(): void {
		$result = $this->service()->updateSettings(
			data: [AppealTerm::KEY => 42, SchoolYear::KEY => '09-01', 'unknown' => 'x', 'register' => null]
		);

		self::assertSame(
			expected: [['learniq', SchoolYear::KEY, '09-01'], ['learniq', AppealTerm::KEY, '42']],
			actual: $this->writes
		);
		self::assertSame(expected: '42', actual: $result[AppealTerm::KEY]);
		self::assertSame(expected: '09-01', actual: $result[SchoolYear::KEY]);
		self::assertArrayNotHasKey(key: 'unknown', array: $result);
	}//end testUpdateWritesOnlyTheManagedKeysSent()

	/**
	 * Without OpenRegister nothing is imported.
	 *
	 * @return void
	 */
	public function testNoImportWithoutOpenRegister(): void {
		$result = $this->service(orInstalled: false, importAnswer: ['version' => '1'])->loadConfiguration();

		self::assertSame(expected: ['success' => false, 'message' => 'OpenRegister is not installed or enabled.'], actual: $result);
		self::assertSame(expected: [], actual: $this->imports);
		self::assertSame(expected: 'warning', actual: $this->logger->records[0]['level']);
	}//end testNoImportWithoutOpenRegister()

	/**
	 * Load imports the definition under a content-addressed version, without force.
	 *
	 * @return void
	 */
	public function testLoadImportsTheDefinitionWithAContentVersion(): void {
		$result = $this->service(importAnswer: ['version' => '0.109.0+def.x'])->loadConfiguration();

		self::assertSame(
			expected: ['success' => true, 'message' => 'Configuration imported successfully.', 'version' => '0.109.0+def.x'],
			actual: $result
		);
		self::assertCount(expectedCount: 1, haystack: $this->imports);
		$definition = self::definition();
		$version = $definition['info']['version'] . '+def.' . substr(hash('sha256', (string)json_encode($definition['components'])), 0, 12);
		self::assertSame(expected: 'learniq', actual: $this->imports[0]['appId']);
		self::assertSame(expected: $definition, actual: $this->imports[0]['data']);
		self::assertSame(expected: $version, actual: $this->imports[0]['version']);
		self::assertFalse(condition: $this->imports[0]['force']);
	}//end testLoadImportsTheDefinitionWithAContentVersion()

	/**
	 * Reload forces the import; a result without version reads `unknown`.
	 *
	 * @return void
	 */
	public function testReloadForcesTheImport(): void {
		$result = $this->service(importAnswer: ['schemas' => 3])->reloadConfiguration();

		self::assertTrue(condition: $result['success']);
		self::assertSame(expected: 'unknown', actual: $result['version']);
		self::assertTrue(condition: $this->imports[0]['force']);
	}//end testReloadForcesTheImport()

	/**
	 * An empty import result is a failure.
	 *
	 * @return void
	 */
	public function testAnEmptyImportResultIsAFailure(): void {
		$result = $this->service(importAnswer: [])->loadConfiguration();

		self::assertSame(expected: ['success' => false, 'message' => 'Import returned an empty result.'], actual: $result);
	}//end testAnEmptyImportResultIsAFailure()

	/**
	 * A raising import is a failure carrying its message, logged as an error.
	 *
	 * @return void
	 */
	public function testARaisingImportIsAFailure(): void {
		$result = $this->service(importAnswer: new RuntimeException('schema conflict'))->reloadConfiguration();

		self::assertSame(expected: ['success' => false, 'message' => 'schema conflict'], actual: $result);
		self::assertSame(expected: 'error', actual: $this->logger->records[0]['level']);
		self::assertSame(expected: ['exception' => 'schema conflict'], actual: $this->logger->records[0]['context']);
	}//end testARaisingImportIsAFailure()
}//end class
