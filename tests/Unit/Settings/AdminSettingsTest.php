<?php

/**
 * Admin settings tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Settings\AdminSettings;
use OCP\AppFramework\Http\TemplateResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The admin settings entry is inert: no section, no name, no delegated config,
 * so Nextcloud lists nothing and skips the form while OpenRegister is disabled.
 */
#[CoversClass(AdminSettings::class)]
#[UsesClass(AppIdentity::class)]
class AdminSettingsTest extends TestCase {

	/**
	 * A null section keeps the form off every settings page.
	 *
	 * @return void
	 */
	public function testHasNoSectionSoTheFormIsNeverListed(): void {
		$this->assertNull((new AdminSettings())->getSection());
	}//end testHasNoSectionSoTheFormIsNeverListed()

	/**
	 * No delegation name and no delegated app config while inert.
	 *
	 * @return void
	 */
	public function testDelegatesNothing(): void {
		$settings = new AdminSettings();

		$this->assertNull($settings->getName());
		$this->assertSame([], $settings->getAuthorizedAppConfig());
	}//end testDelegatesNothing()

	/**
	 * The priority matches the one the AppHost form uses.
	 *
	 * @return void
	 */
	public function testPriorityMatchesTheAppHostForm(): void {
		$this->assertSame(10, (new AdminSettings())->getPriority());
	}//end testPriorityMatchesTheAppHostForm()

	/**
	 * The form is a blank render of the app's own index template, never a page.
	 *
	 * @return void
	 */
	public function testFormIsABlankRenderOfTheAppIndexTemplate(): void {
		$response = (new AdminSettings())->getForm();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame(AppIdentity::APP_ID, $response->getApp());
		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame([], $response->getParams());
		$this->assertSame(TemplateResponse::RENDER_AS_BLANK, $response->getRenderAs());
	}//end testFormIsABlankRenderOfTheAppIndexTemplate()
}//end class
