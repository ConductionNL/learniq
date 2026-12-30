<?php

/**
 * Learniq OpenMaterialSettings unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\OpenMaterial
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
 * @spec openspec/specs/open-learning-material/spec.md#requirement-sources-are-connections-an-administrator-switches
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\OpenMaterialSettings;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the stored open-material settings.
 */
#[CoversClass(\OCA\Learniq\Service\OpenMaterial\OpenMaterialSettings::class)]
class OpenMaterialSettingsTest extends TestCase {

	/**
	 * Stored values are read trimmed, and win over the defaults.
	 *
	 * @return void
	 */
	public function testStoredValuesAreReadTrimmed(): void {
		$stored = [
			OpenMaterialSettings::ENABLED_KEY => ' 0 ',
			OpenMaterialSettings::COLLECTIONS_OFF_KEY => '',
		];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturnCallback(static fn (string $app, string $key): bool => $app === 'learniq' && array_key_exists($key, $stored));
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $stored[$key] ?? $default);

		$settings = new OpenMaterialSettings(appConfig: $appConfig);

		self::assertFalse($settings->isEnabled());
		self::assertSame([], $settings->collectionsOff());
		self::assertSame(['Schooltv'], $settings->linkCollections());
	}//end testStoredValuesAreReadTrimmed()

	/**
	 * Nothing stored means search is on, so a fresh install offers Zoek open lesmateriaal.
	 *
	 * @return void
	 */
	public function testSearchIsOnUntilAnAdministratorSwitchesItOff(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturn(false);

		$settings = new OpenMaterialSettings(appConfig: $appConfig);

		self::assertTrue($settings->isEnabled());
		self::assertTrue($settings->toArray()['enabled']);
	}//end testSearchIsOnUntilAnAdministratorSwitchesItOff()

	/**
	 * Switching Edurep off reaches the panel settings the lesson editor reads to hide the search button.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/open-learning-material/spec.md#scenario-edurep-is-switched-off
	 */
	public function testEdurepIsSwitchedOff(): void {
		$stored = [OpenMaterialSettings::ENABLED_KEY => '0'];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturnCallback(static fn (string $app, string $key): bool => array_key_exists($key, $stored));
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $stored[$key] ?? $default
		);

		$panel = (new OpenMaterialSettings(appConfig: $appConfig))->toArray();

		self::assertFalse($panel['enabled']);
		self::assertSame(['KlasCement'], $panel['collectionsOff']);
		self::assertSame(['Schooltv'], $panel['linkCollections']);
	}//end testEdurepIsSwitchedOff()
}//end class
