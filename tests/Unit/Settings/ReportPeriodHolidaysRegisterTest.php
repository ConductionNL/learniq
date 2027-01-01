<?php

/**
 * Register test for ReportPeriod.holidays and ReportPeriod.studyDays.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/report-card/spec.md#scenario-a-school-year-period-records-its-holidays-and-study-days
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the additive holiday and study day properties of ReportPeriod.
 */
class ReportPeriodHolidaysRegisterTest extends TestCase {

	/**
	 * The ReportPeriod schema as declared in the register.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$file = (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json');
		$config = json_decode(json: $file, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);

		return $config['components']['schemas']['ReportPeriod'];
	}//end schema()

	/**
	 * A holiday is a named date range and a study day is a single date.
	 *
	 * @return void
	 */
	public function testHolidaysAndStudyDaysHaveTheirShape(): void {
		$properties = $this->schema()['properties'];

		self::assertSame(expected: 'array', actual: $properties['holidays']['type']);
		self::assertSame(expected: ['name', 'startDate', 'endDate'], actual: $properties['holidays']['items']['required']);
		self::assertSame(expected: 'date', actual: $properties['holidays']['items']['properties']['startDate']['format']);
		self::assertSame(expected: 'date', actual: $properties['holidays']['items']['properties']['endDate']['format']);

		self::assertSame(expected: 'array', actual: $properties['studyDays']['type']);
		self::assertSame(expected: ['date'], actual: $properties['studyDays']['items']['required']);
		self::assertSame(expected: 'date', actual: $properties['studyDays']['items']['properties']['date']['format']);
	}//end testHolidaysAndStudyDaysHaveTheirShape()

	/**
	 * Both default to empty arrays and neither is required, so an older row reads as empty.
	 *
	 * @return void
	 * @spec   openspec/specs/report-card/spec.md#scenario-a-pre-existing-reportperiod-without-holidays-or-study-days-is-unaffected
	 */
	public function testAPeriodWithoutThemReadsAsEmpty(): void {
		$schema = $this->schema();

		self::assertSame(expected: [], actual: $schema['properties']['holidays']['default']);
		self::assertSame(expected: [], actual: $schema['properties']['studyDays']['default']);
		self::assertNotContains(needle: 'holidays', haystack: $schema['required']);
		self::assertNotContains(needle: 'studyDays', haystack: $schema['required']);
		self::assertContains(needle: 'startDate', haystack: $schema['required']);
		self::assertContains(needle: 'periodCode', haystack: $schema['required']);
	}//end testAPeriodWithoutThemReadsAsEmpty()
}//end class
