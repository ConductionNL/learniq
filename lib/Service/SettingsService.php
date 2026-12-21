<?php

/**
 * Learniq Settings Service
 *
 * Service for managing Learniq application configuration and settings.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-26
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Service\OpenMaterial\OpenMaterialSettings;
use OCA\Learniq\Service\Settings\AppealTerm;
use OCA\Learniq\Service\Settings\MenuStructure;
use OCA\Learniq\Service\Settings\SchoolPhone;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing Learniq application configuration and settings.
 */
class SettingsService {

	/**
	 * Configuration keys managed by this service.
	 *
	 * @var array<string>
	 */
	private const CONFIG_KEYS = [
		'register',
		// The integriq event subscription the LTI grade pull reads (content-lti-launch-through-integriq).
		'lti_ags_subscription_id',
		// Which structure the app shows (simple-structure-profile). A key that
		// is not on this list is dropped by updateSettings() while the write
		// still answers success.
		MenuStructure::KEY,
		// The first day of the school year, MM-DD (school-year-setting).
		SchoolYear::KEY,
		// The exam board's appeal term in days (exam-board, decision 333).
		AppealTerm::KEY,
		// Open learning material on or off, collections off, link-allowed collections (open-learning-material).
		OpenMaterialSettings::ENABLED_KEY,
		OpenMaterialSettings::COLLECTIONS_OFF_KEY,
		OpenMaterialSettings::LINK_COLLECTIONS_KEY,
		// The phone number the public certificate page shows (certificate-verification-and-key-rotation).
		SchoolPhone::KEY,
	];

	/**
	 * Constructor for the SettingsService.
	 *
	 * @param IAppConfig $appConfig The app config interface
	 * @param IAppManager $appManager The app manager
	 * @param ContainerInterface $container The container
	 * @param IGroupManager $groupManager The group manager
	 * @param IUserSession $userSession The user session
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IAppManager $appManager,
		private ContainerInterface $container,
		private IGroupManager $groupManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check whether OpenRegister is installed and available.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-26
	 */
	public function isOpenRegisterAvailable(): bool {
		return $this->appManager->isInstalled('openregister');
	}//end isOpenRegisterAvailable()

	/**
	 * Retrieve all current settings.
	 *
	 * Returns a flat array containing all app config values plus metadata
	 * fields (openregisters, isAdmin) consumed by the frontend.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-app-shell-settings/tasks.md#task-1
	 */
	public function getSettings(): array {
		$settings = [];
		foreach (self::CONFIG_KEYS as $key) {
			$settings[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		}

		$user = $this->userSession->getUser();
		$isAdmin = ($user !== null && $this->groupManager->isAdmin($user->getUID()));

		return array_merge(
			$settings,
			[
				'openregisters' => $this->isOpenRegisterAvailable(),
				'isAdmin' => $isAdmin,
			]
		);
	}//end getSettings()

	/**
	 * Update settings with the provided data.
	 *
	 * @param array<string,mixed> $data The data to update
	 *
	 * @return array<string,mixed> The updated settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-app-shell-settings/tasks.md#task-1
	 */
	public function updateSettings(array $data): array {
		foreach (self::CONFIG_KEYS as $key) {
			if (isset($data[$key]) === true) {
				$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)$data[$key]);
			}
		}

		return $this->getSettings();
	}//end updateSettings()

	/**
	 * Load configuration from learniq_register.json via OpenRegister.
	 *
	 * Version-gated: OpenRegister skips the import when the content-addressed
	 * version is already installed. Use reloadConfiguration() to re-import
	 * unconditionally.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-26
	 */
	public function loadConfiguration(): array {
		return $this->importRegisterConfiguration(force: false);
	}//end loadConfiguration()

	/**
	 * Re-import the configuration from learniq_register.json unconditionally.
	 *
	 * Bypasses OpenRegister's version fast-skip so an operator-triggered
	 * re-import always rewrites the register and schema definitions.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-26
	 */
	public function reloadConfiguration(): array {
		return $this->importRegisterConfiguration(force: true);
	}//end reloadConfiguration()

	/**
	 * Shared implementation behind loadConfiguration() and reloadConfiguration().
	 *
	 * @param bool $force Whether to bypass OpenRegister's version fast-skip.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-26
	 */
	private function importRegisterConfiguration(bool $force): array {
		if ($this->isOpenRegisterAvailable() === false) {
			$this->logger->warning('Learniq: OpenRegister not available, skipping register initialization');
			return [
				'success' => false,
				'message' => 'OpenRegister is not installed or enabled.',
			];
		}

		try {
			[$configData, $failure] = $this->readRegisterDefinition();
			if ($failure !== null) {
				return $failure;
			}

			$configurationService = $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
			$importVersion = $this->registerVersion(configData: $configData);
			$result = (new OpenRegisterAppImport())->run(
				importer: $configurationService,
				import: ['appId' => AppIdentity::APP_ID, 'data' => $configData, 'version' => $importVersion, 'force' => $force]
			);

			return $this->importOutcome(result: $result);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Learniq: configuration import failed',
				['exception' => $e->getMessage()]
			);
			return [
				'success' => false,
				'message' => $e->getMessage(),
			];
		}//end try
	}//end importRegisterConfiguration()

	/**
	 * Read and decode lib/Settings/learniq_register.json.
	 *
	 * @return array{0: mixed, 1: array{success: false, message: string}|null} The decoded definition,
	 *                                                                        or the failure to answer with.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function readRegisterDefinition(): array {
		$configPath = __DIR__ . '/../Settings/learniq_register.json';
		if (file_exists($configPath) === false) {
			$this->logger->error('Learniq: learniq_register.json not found at ' . $configPath);
			return [null, ['success' => false, 'message' => 'Configuration file learniq_register.json not found.']];
		}

		$configContent = file_get_contents($configPath);
		if ($configContent === false) {
			$this->logger->error('Learniq: failed to read learniq_register.json');
			return [null, ['success' => false, 'message' => 'Failed to read configuration file.']];
		}

		$configData = json_decode($configContent, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->error('Learniq: failed to parse learniq_register.json: ' . json_last_error_msg());
			return [null, ['success' => false, 'message' => 'Failed to parse configuration file: ' . json_last_error_msg()]];
		}

		return [$configData, null];
	}//end readRegisterDefinition()

	/**
	 * The import version: info.version plus a hash of the definitional payload.
	 *
	 * Content-addressing the version makes the import re-run whenever the register
	 * definition changes, even if info.version was not bumped. Without it a schema
	 * change could silently no-op on an OpenRegister that predates the content-aware
	 * gate (#426): OR's app-level fast-skip would compare only info.version and skip.
	 * It matches the `+frag.<hash>` pattern the fragmented apps use.
	 *
	 * @param mixed $configData The decoded register definition.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function registerVersion(mixed $configData): string {
		$configVersion = ($configData['info']['version'] ?? '0.0.0');
		$encoded = json_encode(($configData['components'] ?? $configData));
		if ($encoded !== false) {
			$configVersion .= '+def.' . substr(hash('sha256', $encoded), 0, 12);
		}

		return $configVersion;
	}//end registerVersion()

	/**
	 * The answer for an import result.
	 *
	 * @param mixed $result What ConfigurationService::importFromApp() returned.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function importOutcome(mixed $result): array {
		if (empty($result) === false) {
			$this->logger->info('Learniq: register configuration imported successfully');
			return [
				'success' => true,
				'message' => 'Configuration imported successfully.',
				'version' => ($result['version'] ?? 'unknown'),
			];
		}

		return [
			'success' => false,
			'message' => 'Import returned an empty result.',
		];
	}//end importOutcome()
}//end class
