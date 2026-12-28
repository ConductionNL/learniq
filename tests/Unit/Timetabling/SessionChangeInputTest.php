<?php

/**
 * Tests for SessionChangeInput: which lessons a batch change may tick.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling;

use InvalidArgumentException;
use OCA\Learniq\Timetabling\SessionChangeInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SessionChangeInput.
 */
#[CoversClass(\OCA\Learniq\Timetabling\SessionChangeInput::class)]
class SessionChangeInputTest extends TestCase {

	/**
	 * Lesson lists that tick no lesson, or too many.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function badLessonLists(): array {
		return [
			'not a list' => ['s-1'],
			'only empty ids' => [['', '']],
			'too many' => [array_map(static fn (int $n): string => 's-'.$n, range(1, SessionChangeInput::MAX_LESSONS + 1))],
		];
	}//end badLessonLists()

	/**
	 * A change must tick between one and MAX_LESSONS lessons.
	 *
	 * @param mixed $sessionIds The posted lesson ids.
	 *
	 * @return void
	 */
	#[DataProvider('badLessonLists')]
	public function testAChangeTicksBetweenOneAndTheMaximumLessons(mixed $sessionIds): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Tick between 1 and '.SessionChangeInput::MAX_LESSONS.' lessons.');

		(new SessionChangeInput())->validated(['kind' => 'cancel', 'changeReasonKind' => 'other', 'sessionIds' => $sessionIds]);
	}//end testAChangeTicksBetweenOneAndTheMaximumLessons()

	/**
	 * Ticked ids are kept once each, without the empty ones.
	 *
	 * @return void
	 */
	public function testTickedIdsAreKeptOnceEach(): void {
		$valid = (new SessionChangeInput())->validated(['kind' => 'cancel', 'changeReasonKind' => 'other', 'sessionIds' => ['s-1', '', 's-1', 's-2']]);

		self::assertSame(['s-1', 's-2'], $valid['sessionIds']);
	}//end testTickedIdsAreKeptOnceEach()
}//end class
