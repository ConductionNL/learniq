<?php

/**
 * Learniq attendance flag kind tests.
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
 *
 * @spec openspec/specs/attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use PHPUnit\Framework\TestCase;

/**
 * The flagKind property of the AttendanceFlag schema.
 */
class AttendanceFlagKindTest extends TestCase {
	use RegisterSchemaPayloads;

	/**
	 * A flag payload with the given kind.
	 *
	 * @param string $kind The flagKind to write.
	 *
	 * @return array<string, mixed>
	 */
	private static function flag(string $kind): array {
		$schema = self::shippedSchema(slug: 'attendance-flag');
		$payload = [];
		foreach (($schema['required'] ?? []) as $field) {
			$property = $schema['properties'][$field];
			$payload[$field] = $property['default'] ?? (($property['enum'] ?? null) !== null ? $property['enum'][0] : 'x');
			if (($property['type'] ?? '') === 'number' || ($property['type'] ?? '') === 'integer') {
				$payload[$field] = 1;
			}

			if (($property['format'] ?? '') === 'date') {
				$payload[$field] = '2026-01-05';
			}

			if (($property['format'] ?? '') === 'date-time') {
				$payload[$field] = '2026-01-05T08:00:00+00:00';
			}

			if (($property['format'] ?? '') === 'uuid') {
				$payload[$field] = '11111111-1111-4111-8111-111111111111';
			}
		}

		$payload['flagKind'] = $kind;

		return $payload;
	}//end flag()

	/**
	 * A langdurig relatief verzuim flag is its own kind, told apart from a routine signal by flagKind alone.
	 *
	 * @return void
	 * @spec   openspec/specs/attendance/spec.md#scenario-a-langdurig-relatief-verzuim-flag-is-classified-distinctly-from-a-routine-signal
	 * @spec   openspec/specs/attendance/spec.md#scenario-an-existing-attendanceflag-without-a-declared-flagkind-defaults-to-signal-verzuim
	 */
	public function testALangdurigRelatiefVerzuimFlagIsItsOwnKind(): void {
		$property = self::shippedSchema(slug: 'attendance-flag')['properties']['flagKind'];

		self::assertContains('langdurig-relatief-verzuim', $property['enum']);
		self::assertContains('signal-verzuim', $property['enum']);
		self::assertSame('signal-verzuim', $property['default']);
		self::assertNull(self::schemaError(slug: 'attendance-flag', payload: self::flag(kind: 'langdurig-relatief-verzuim')));
		self::assertNull(self::schemaError(slug: 'attendance-flag', payload: self::flag(kind: 'signal-verzuim')));
		self::assertNotNull(self::schemaError(slug: 'attendance-flag', payload: self::flag(kind: 'unknown-kind')));
	}//end testALangdurigRelatiefVerzuimFlagIsItsOwnKind()
}//end class
