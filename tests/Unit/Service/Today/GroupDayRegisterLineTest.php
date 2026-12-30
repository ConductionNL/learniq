<?php

/**
 * Unit tests for GroupDayRegisterLine: how a filled register reads as one line.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\GroupDayRegisterLine;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */
class GroupDayRegisterLineTest extends TestCase {

	/**
	 * An IL10N that fills placeholders.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%' . ($index + 1) . '$s', (string)$value, $text);
				}

				return $text;
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count, array $parameters=[]): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return vsprintf(str_replace('%n', (string)$count, $text), $parameters);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * A register without marks has no line.
	 *
	 * @return void
	 */
	public function testARegisterWithoutMarksHasNoLine(): void {
		$line = new GroupDayRegisterLine(l10n: $this->l10n());
		$this->assertSame(expected: '', actual: $line->line(marks: [], profiles: []));
	}//end testARegisterWithoutMarksHasNoLine()

	/**
	 * Up to three pupils are named by given name, sorted, and a pupil without a profile is named by user id.
	 *
	 * @return void
	 */
	public function testPupilsAreNamedSortedAndFallBackToTheUserId(): void {
		$line  = new GroupDayRegisterLine(l10n: $this->l10n());
		$marks = [
			'tim' => ['learnerId' => 'tim', 'status' => 'late', 'lateMinutes' => 12],
			'x7' => ['learnerId' => 'x7', 'status' => 'absent-unexcused'],
			'daan' => ['learnerId' => 'daan', 'status' => 'absent-excused', 'absenceReasonKind' => 'illness'],
			'lucas' => ['learnerId' => 'lucas', 'status' => 'present'],
			'eva' => ['learnerId' => 'eva', 'status' => 'left-early'],
		];
		$profiles = ['tim' => ['givenName' => 'Tim'], 'daan' => ['givenName' => 'Daan'], 'x7' => ['givenName' => ' ']];
		$this->assertSame(expected: '2 present, Daan ill, Tim 12 minutes late, x7 absent', actual: $line->line(marks: $marks, profiles: $profiles));
	}//end testPupilsAreNamedSortedAndFallBackToTheUserId()

	/**
	 * Above three pupils the line counts each kind and leaves out the kinds nobody has.
	 *
	 * @return void
	 */
	public function testMoreThanThreePupilsAreCountedByKind(): void {
		$line  = new GroupDayRegisterLine(l10n: $this->l10n());
		$marks = [
			'a' => ['learnerId' => 'a', 'status' => 'late'],
			'b' => ['learnerId' => 'b', 'status' => 'late'],
			'c' => ['learnerId' => 'c', 'status' => 'absent-excused', 'absenceReasonKind' => 'illness'],
			'd' => ['learnerId' => 'd', 'status' => 'absent-unexcused'],
			'e' => ['learnerId' => 'e', 'status' => 'present'],
		];
		$this->assertSame(expected: '1 present, 1 ill, 2 late, 1 absent', actual: $line->line(marks: $marks, profiles: []));
	}//end testMoreThanThreePupilsAreCountedByKind()
}//end class
