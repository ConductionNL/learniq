<?php

/**
 * Unit tests for the MomentOrNull trait.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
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

namespace OCA\Learniq\Tests\Unit\Support;

use DateTimeImmutable;
use OCA\Learniq\Support\MomentOrNull;
use PHPUnit\Framework\TestCase;

/**
 * moment() reads an ISO 8601 text or answers null; orNull() turns '' into null.
 */
class MomentOrNullTest extends TestCase {

	/**
	 * An object that exposes the trait's two readers.
	 *
	 * @return object
	 */
	private function reader(): object {
		return new class () {
			use MomentOrNull;

			/**
			 * The moment reader, made public for the test.
			 *
			 * @param string $value The value.
			 *
			 * @return DateTimeImmutable|null
			 */
			public function readMoment(string $value): ?DateTimeImmutable {
				return $this->moment(value: $value);
			}//end readMoment()

			/**
			 * The text reader, made public for the test.
			 *
			 * @param string $value The value.
			 *
			 * @return string|null
			 */
			public function readText(string $value): ?string {
				return $this->orNull(value: $value);
			}//end readText()
		};
	}//end reader()

	/**
	 * An ISO 8601 text reads as that moment.
	 *
	 * @return void
	 */
	public function testAnIsoTextReadsAsItsMoment(): void {
		$moment = $this->reader()->readMoment(value: '2026-12-29T09:30:00+01:00');

		self::assertInstanceOf(expected: DateTimeImmutable::class, actual: $moment);
		self::assertSame(expected: '2026-12-29T08:30:00+00:00', actual: $moment->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
	}//end testAnIsoTextReadsAsItsMoment()

	/**
	 * An empty or unreadable text is no moment.
	 *
	 * @return void
	 */
	public function testAnEmptyOrUnreadableTextIsNoMoment(): void {
		self::assertNull(actual: $this->reader()->readMoment(value: ''));
		self::assertNull(actual: $this->reader()->readMoment(value: 'not a date'));
	}//end testAnEmptyOrUnreadableTextIsNoMoment()

	/**
	 * An empty text is null; any other text is kept as it is.
	 *
	 * @return void
	 */
	public function testAnEmptyTextIsNullAndOtherTextIsKept(): void {
		self::assertNull(actual: $this->reader()->readText(value: ''));
		self::assertSame(expected: ' Room 4 ', actual: $this->reader()->readText(value: ' Room 4 '));
	}//end testAnEmptyTextIsNullAndOtherTextIsKept()
}//end class
