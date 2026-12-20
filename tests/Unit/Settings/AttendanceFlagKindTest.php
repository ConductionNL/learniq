<?php

/**
 * The AttendanceFlag `flagKind` declaration of the shipped register.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the `flagKind` property of the AttendanceFlag schema.
 *
 * @coversNothing
 */
class AttendanceFlagKindTest extends TestCase {

	/**
	 * The `flagKind` property definition.
	 *
	 * @return array<string, mixed>
	 */
	private static function flagKind(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas']['AttendanceFlag']['properties']['flagKind'];
	}//end flagKind()

	/**
	 * A langdurig-relatief-verzuim flag carries its own enum value, separate
	 * from the routine signal-verzuim value that every flag defaults to, so
	 * the field alone tells the two apart.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-a-langdurig-relatief-verzuim-flag-is-classified-distinctly-from-a-routine-signal
	 */
	public function testALangdurigRelatiefVerzuimFlagIsDistinctFromARoutineSignal(): void {
		$kind = self::flagKind();

		self::assertContains('langdurig-relatief-verzuim', $kind['enum']);
		self::assertContains('signal-verzuim', $kind['enum']);
		self::assertSame('signal-verzuim', $kind['default']);
		self::assertSame(count($kind['enum']), count(array_unique($kind['enum'])));
		self::assertArrayHasKey('langdurig-relatief-verzuim', $kind['x-enum-labels']);
		self::assertNotSame(
			$kind['x-enum-labels']['signal-verzuim'],
			$kind['x-enum-labels']['langdurig-relatief-verzuim']
		);
	}//end testALangdurigRelatiefVerzuimFlagIsDistinctFromARoutineSignal()
}//end class
