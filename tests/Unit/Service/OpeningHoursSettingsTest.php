<?php

/**
 * Tests for OpeningHoursSettings: what a stored opening-hours value may hold.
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
 * @spec openspec/specs/school-structure/spec.md#requirement-a-planner-sees-how-well-rooms-are-used
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\OpeningHoursSettings;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\OpeningHoursSettings::class)]
class OpeningHoursSettingsTest extends TestCase {

	/**
	 * A value without weekdays, or with a day that is no weekday, is refused
	 * with the reason; a stored value like that reads as the default.
	 *
	 * @return void
	 */
	public function testAValueWithoutWeekdaysOrWithAnUnknownDayIsRefused(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('{"weekdays":{"funday":null}}');
		$settings = new OpeningHoursSettings(appConfig: $config);

		self::assertSame('The opening hours need a value per weekday.', $settings->validate(value: 'always'));
		self::assertSame('The opening hours need a value per weekday.', $settings->validate(value: ['weekdays' => 'all']));
		self::assertSame('Unknown weekday: funday.', $settings->validate(value: ['weekdays' => ['funday' => null]]));
		self::assertSame($settings->defaults(), $settings->get());
	}//end testAValueWithoutWeekdaysOrWithAnUnknownDayIsRefused()

	/**
	 * A closed day (null) is stored, equal or reversed times are refused.
	 *
	 * @return void
	 */
	public function testAClosedDayPassesAndEqualTimesAreRefused(): void {
		$config   = $this->createMock(IAppConfig::class);
		$settings = new OpeningHoursSettings(appConfig: $config);
		$refusal  = 'Opening hours read like 08:00 to 17:00, and closing comes after opening.';

		self::assertNull($settings->validate(value: ['weekdays' => ['monday' => null, 'tuesday' => ['opens' => '08:00', 'closes' => '17:00']]]));
		self::assertSame($refusal, $settings->validate(value: ['weekdays' => ['monday' => ['opens' => '08:00', 'closes' => '08:00']]]));
		self::assertSame($refusal, $settings->validate(value: ['weekdays' => ['monday' => ['opens' => '17:00', 'closes' => '08:00']]]));
		self::assertSame($refusal, $settings->validate(value: ['weekdays' => ['monday' => []]]));
	}//end testAClosedDayPassesAndEqualTimesAreRefused()
}//end class
