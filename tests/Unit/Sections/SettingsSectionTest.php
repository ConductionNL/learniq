<?php

/**
 * Tests for SettingsSection: the admin settings section Learniq registers.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Sections
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Sections;

use OCA\Learniq\Sections\SettingsSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SettingsSection.
 */
#[CoversClass(\OCA\Learniq\Sections\SettingsSection::class)]
class SettingsSectionTest extends TestCase {

	/**
	 * The section is learniq's, named Learniq, sorted at 75, with no icon.
	 *
	 * @return void
	 */
	public function testTheSectionDescribesItself(): void {
		$section = new SettingsSection();

		self::assertSame('learniq', $section->getID());
		self::assertSame('Learniq', $section->getName());
		self::assertSame(75, $section->getPriority());
		self::assertSame('', $section->getIcon());
	}//end testTheSectionDescribesItself()
}//end class
