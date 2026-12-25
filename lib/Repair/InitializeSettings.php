<?php

/**
 * Learniq Initialize Settings Repair Step
 *
 * Repair step that initializes Learniq register and schemas on install/upgrade.
 *
 * @category Repair
 * @package  OCA\Learniq\Repair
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

namespace OCA\Learniq\Repair;

use OCA\Learniq\Service\SettingsService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Repair step that initializes Learniq configuration via SettingsService.
 */
class InitializeSettings implements IRepairStep {
	/**
	 * Constructor for InitializeSettings.
	 *
	 * @param SettingsService $settingsService The settings service
	 * @param LoggerInterface $logger The logger interface
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsService $settingsService,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 */
	#[\Override]
	public function getName(): string {
		return 'Initialize Learniq register and schemas via ConfigurationService';
	}//end getName()

	/**
	 * Run the repair step to initialize Learniq configuration.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-26
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$output->info('Initializing Learniq configuration...');

		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->warning(
				'OpenRegister is not installed or enabled. Skipping auto-configuration.'
			);
			$this->logger->warning(
				'Learniq: OpenRegister not available, skipping register initialization'
			);
			return;
		}

		try {
			// NOT forced. `force: true` bypasses OpenRegister's app-level import fast-skip
			// (gated on `$force === false`), so this step re-parsed learniq_register.json and
			// walked every register/schema on EVERY upgrade, even when nothing changed. Unlike
			// the fragmented apps, learniq's info.version is static, so loadConfiguration() now
			// content-addresses the version (`+def.<sha256>`) — a definition change bumps the
			// version and re-imports; an unchanged config fast-skips. OpenRegister#426's
			// content-aware gate is belt-and-suspenders on top of that.
			$result = $this->settingsService->loadConfiguration();

			if ($result['success'] === true) {
				$version = ($result['version'] ?? 'unknown');
				$output->info(
					'Learniq configuration imported successfully (version: ' . $version . ')'
				);
				return;
			}

			$message = ($result['message'] ?? 'unknown error');
			$output->warning(
				'Learniq configuration import issue: ' . $message
			);
		} catch (\Throwable $e) {
			$output->warning('Could not auto-configure Learniq: ' . $e->getMessage());
			$this->logger->error(
				'Learniq initialization failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end run()
}//end class
