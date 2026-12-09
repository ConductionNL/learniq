<?php

/**
 * The settings classes info.xml names resolve without OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\AppInfo
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo;

use OCA\Learniq\Sections\SettingsSection;
use OCA\Learniq\Settings\AdminSettings;
use OCP\Settings\IDelegatedSettings;
use OCP\Settings\IIconSection;
use PHPUnit\Framework\TestCase;

/**
 * With OpenRegister disabled Nextcloud builds these classes itself; a parent
 * from OpenRegister would be an uncaught \Error on every settings page.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
final class AppHostNamesResolveWithoutOpenRegisterTest extends TestCase {

	/**
	 * Neither class has an OpenRegister ancestor or interface.
	 *
	 * @return void
	 */
	public function testNoOpenRegisterTypeInTheHierarchy(): void {
		foreach ([AdminSettings::class, SettingsSection::class] as $class) {
			$names = array_merge(
				array_values(class_parents($class)),
				array_values(class_implements($class))
			);
			foreach ($names as $name) {
				$this->assertStringStartsNotWith(prefix: 'OCA\\OpenRegister\\', string: $name, message: $class.' depends on '.$name);
			}
		}

	}//end testNoOpenRegisterTypeInTheHierarchy()

	/**
	 * The inert form has no section, so Nextcloud lists nothing.
	 *
	 * @return void
	 */
	public function testInertAdminSettingsShowNothing(): void {
		$settings = new AdminSettings();

		$this->assertInstanceOf(expected: IDelegatedSettings::class, actual: $settings);
		$this->assertNull(actual: $settings->getSection());
		$this->assertSame(expected: [], actual: $settings->getAuthorizedAppConfig());

	}//end testInertAdminSettingsShowNothing()

	/**
	 * The inert section keeps the AppHost section's id.
	 *
	 * @return void
	 */
	public function testInertSectionKeepsTheId(): void {
		$section = new SettingsSection();

		$this->assertInstanceOf(expected: IIconSection::class, actual: $section);
		$this->assertSame(expected: 'learniq', actual: $section->getID());

	}//end testInertSectionKeepsTheId()

	/**
	 * The inert form is a blank learniq template at the AppHost's priority, with no name.
	 *
	 * @return void
	 */
	public function testInertAdminSettingsFormPriorityAndName(): void {
		$settings = new AdminSettings();
		$form = $settings->getForm();

		$this->assertSame(expected: 'learniq', actual: $form->getApp());
		$this->assertSame(expected: 'index', actual: $form->getTemplateName());
		$this->assertSame(expected: [], actual: $form->getParams());
		$this->assertSame(expected: \OCP\AppFramework\Http\TemplateResponse::RENDER_AS_BLANK, actual: $form->getRenderAs());
		$this->assertSame(expected: 10, actual: $settings->getPriority());
		$this->assertNull(actual: $settings->getName());

	}//end testInertAdminSettingsFormPriorityAndName()
}//end class
