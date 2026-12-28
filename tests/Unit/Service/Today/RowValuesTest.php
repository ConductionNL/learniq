<?php

/**
 * Tests for RowValues: a row's id and a stored moment.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\RowValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Host exposing the trait's private statics.
 */
final class RowValuesHost {

	use RowValues;

	/**
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	public static function id(array $row): string {
		return self::idOf($row);
	}//end id()

	/**
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	public static function at(mixed $value): ?DateTimeImmutable {
		return self::moment($value);
	}//end at()
}//end class

/**
 * Tests for RowValues.
 */
#[CoversClass(\OCA\Learniq\Service\Today\RowValues::class)]
class RowValuesTest extends TestCase {

	/**
	 * The id comes from id, else uuid, else @self.id, else empty.
	 *
	 * @return void
	 */
	public function testIdFallsBackThroughUuidAndSelf(): void {
		self::assertSame('a', RowValuesHost::id(['id' => 'a', 'uuid' => 'b', '@self' => ['id' => 'c']]));
		self::assertSame('b', RowValuesHost::id(['uuid' => 'b', '@self' => ['id' => 'c']]));
		self::assertSame('c', RowValuesHost::id(['@self' => ['id' => 'c']]));
		self::assertSame('', RowValuesHost::id([]));
	}//end testIdFallsBackThroughUuidAndSelf()

	/**
	 * A numeric id is returned as a string.
	 *
	 * @return void
	 */
	public function testNumericIdBecomesString(): void {
		self::assertSame('7', RowValuesHost::id(['id' => 7]));
	}//end testNumericIdBecomesString()

	/**
	 * A date string becomes a moment.
	 *
	 * @return void
	 */
	public function testMomentParsesADateString(): void {
		$moment = RowValuesHost::at('2026-12-15T10:30:00+00:00');

		self::assertInstanceOf(DateTimeImmutable::class, $moment);
		self::assertSame('2026-12-15', $moment->format('Y-m-d'));
	}//end testMomentParsesADateString()

	/**
	 * Empty, blank, non-string and unparseable values give null.
	 *
	 * @return void
	 */
	public function testMomentIsNullForEmptyOrInvalid(): void {
		self::assertNull(RowValuesHost::at(''));
		self::assertNull(RowValuesHost::at('   '));
		self::assertNull(RowValuesHost::at(null));
		self::assertNull(RowValuesHost::at(20261215));
		self::assertNull(RowValuesHost::at('not a date'));
	}//end testMomentIsNullForEmptyOrInvalid()
}//end class
