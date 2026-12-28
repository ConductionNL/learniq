<?php

/**
 * Learniq ListenerSlugContract tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ListenerSlugContract;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The corrected slug comparison is on only when the instance switched it on.
 */
#[CoversClass(\OCA\Learniq\Service\ListenerSlugContract::class)]
class ListenerSlugContractTest extends TestCase {

	/**
	 * The setting is read from learniq's app config, off by default.
	 *
	 * @return void
	 */
	public function testTheContractFollowsTheAppSetting(): void {
		foreach ([true, false] as $setting) {
			$config = $this->createMock(IAppConfig::class);
			$config->expects($this->once())->method('getValueBool')->with('learniq', 'listener_slug_contract', false)->willReturn($setting);

			self::assertSame($setting, (new ListenerSlugContract(appConfig: $config))->isEnabled());
		}
	}//end testTheContractFollowsTheAppSetting()
}//end class
