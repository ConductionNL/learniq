<?php

/**
 * Unit tests for TodayParts: the parts of a Today page, each in the reader's language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\AbsentToday;
use OCA\Learniq\Service\Today\LeaveToDecide;
use OCA\Learniq\Service\Today\LessonsToday;
use OCA\Learniq\Service\Today\ReviewToday;
use OCA\Learniq\Service\Today\TodayParts;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Tests for TodayParts.
 */
#[CoversClass(TodayParts::class)]
#[UsesClass(LessonsToday::class)]
#[UsesClass(ReviewToday::class)]
#[UsesClass(AbsentToday::class)]
#[UsesClass(LeaveToDecide::class)]
class TodayPartsTest extends TestCase {

	/**
	 * Each part and the class it is built as.
	 *
	 * @return array<string, array{string, class-string}>
	 */
	public static function parts(): array {
		return [
			'my lessons today'  => ['lessons', LessonsToday::class],
			'marking'           => ['review', ReviewToday::class],
			'absent in lessons' => ['absent', AbsentToday::class],
			'leave to decide'   => ['leave', LeaveToDecide::class],
		];
	}//end parts()

	/**
	 * The first argument of each case of parts(), for the tests that need no more.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function partsFirst1(): array {
		return array_map(static fn (array $case): array => array_slice($case, 0, 1), self::parts());
	}//end partsFirst1()

	/**
	 * Every part is its own class and speaks the reader's language.
	 *
	 * @param string       $method The TodayParts method.
	 * @param class-string $class  The class the part is built as.
	 *
	 * @return void
	 */
	#[DataProvider('parts')]
	public function testEachPartSpeaksTheReadersLanguage(string $method, string $class): void {
		$l10n  = $this->createMock(type: IL10N::class);
		$parts = new TodayParts(l10n: $l10n);

		$part = $parts->$method();

		$this->assertInstanceOf(expected: $class, actual: $part);
		$this->assertSame(expected: $l10n, actual: (new ReflectionProperty($class, 'l10n'))->getValue($part));
	}//end testEachPartSpeaksTheReadersLanguage()

	/**
	 * A part is built afresh on every call, so one Today's part never carries state into the next.
	 *
	 * @param string $method The TodayParts method.
	 *
	 * @return void
	 */
	#[DataProvider('partsFirst1')]
	public function testEachCallBuildsAFreshPart(string $method): void {
		$parts = new TodayParts(l10n: $this->createMock(type: IL10N::class));

		$this->assertNotSame(expected: $parts->$method(), actual: $parts->$method());
	}//end testEachCallBuildsAFreshPart()
}//end class
