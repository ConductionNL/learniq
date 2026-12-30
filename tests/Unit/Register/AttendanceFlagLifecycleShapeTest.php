<?php

/**
 * The AttendanceFlag lifecycle: taking up an open flag, and a closed flag offering nothing.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped register and holds the flag's transitions to the attendance spec.
 *
 * @spec openspec/specs/attendance/spec.md
 */
class AttendanceFlagLifecycleShapeTest extends TestCase {

	/**
	 * The flag's lifecycle transitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function transitions(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);

		return $register['components']['schemas']['AttendanceFlag']['x-openregister-lifecycle']['transitions'];
	}//end transitions()

	/**
	 * Take up moves an open flag to in-handling.
	 *
	 * @return void
	 */
	public function testTakeUpMovesAnOpenFlagToInHandling(): void {
		$take = self::transitions()['startHandling'];

		self::assertSame(expected: 'open', actual: $take['from']);
		self::assertSame(expected: 'in-handling', actual: $take['to']);
		self::assertSame(expected: 'Take up', actual: $take['label']);
	}//end testTakeUpMovesAnOpenFlagToInHandling()

	/**
	 * No transition leaves resolved, so a closed flag shows no action.
	 *
	 * @return void
	 */
	public function testNoTransitionLeavesAResolvedFlag(): void {
		foreach (self::transitions() as $name => $transition) {
			$from = (array)$transition['from'];
			self::assertNotContains(needle: 'resolved', haystack: $from, message: "Transition $name must not start from resolved");
		}

		self::assertSame(expected: 'resolved', actual: self::transitions()['resolve']['to']);
	}//end testNoTransitionLeavesAResolvedFlag()
}//end class
