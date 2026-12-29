<?php

/**
 * The rows of Signals in my class, worded for the reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\MentorSignalRows;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MentorSignalRows.
 */
class MentorSignalRowsTest extends TestCase {

	/**
	 * A translator double that fills in the parameters and picks the plural by count.
	 *
	 * @param string $language The language code it reports.
	 *
	 * @return IL10N
	 */
	private function l10n(string $language = 'en'): IL10N {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $parameters = []): string => vsprintf($text, (array)$parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count, array $parameters = []): string => vsprintf(
				str_replace('%n', (string)$count, ($count === 1) ? $singular : $plural),
				$parameters
			)
		);

		return $l10n;
	}//end l10n()

	/**
	 * Each kind of signal gets its pill and its line, and the pupil's name and initials come from the profile.
	 *
	 * @return void
	 */
	public function testEachKindIsWordedWithItsPill(): void {
		$signals = [
			['learnerId' => 'u1', 'kind' => 'attendance', 'hours' => 3],
			['learnerId' => 'u1', 'kind' => 'attendance', 'hours' => 0],
			['learnerId' => 'u1', 'kind' => 'grades', 'failing' => [['course' => 'Maths', 'value' => 4.25]], 'average' => 4.25],
			['learnerId' => 'u1', 'kind' => 'grades', 'failing' => [['course' => 'A'], ['course' => 'B']], 'average' => 4.5],
			['learnerId' => 'u1', 'kind' => 'illness', 'days' => 1],
			['learnerId' => 'u1', 'kind' => 'care', 'authorId' => 'z1'],
			['learnerId' => 'u1', 'kind' => 'care', 'domain' => 'housing'],
		];
		$profiles = ['u1' => ['givenName' => 'Lisa', 'familyName' => 'van Dijk']];
		$staff = ['z1' => ['name' => 'Anouk Visser', 'qualifications' => ['care coordinator']]];

		$rows = (new MentorSignalRows())->rows(signals: $signals, profiles: $profiles, staff: $staff, l10n: $this->l10n());

		$this->assertCount(expectedCount: 7, haystack: $rows);
		$this->assertSame(expected: 'Lisa van Dijk', actual: $rows[0]['name']);
		$this->assertSame(expected: 'LD', actual: $rows[0]['initials']);
		$this->assertSame(expected: 'Absence', actual: $rows[0]['kindLabel']);
		$this->assertSame(expected: '3 lesson hours absent without notice', actual: $rows[0]['what']);
		$this->assertSame(expected: 'An attendance flag is open', actual: $rows[1]['what']);
		$this->assertSame(expected: 'Maths stands at 4.3', actual: $rows[2]['what']);
		$this->assertSame(expected: 'Grades', actual: $rows[2]['kindLabel']);
		$this->assertSame(expected: '2 subjects below a pass, average 4.5', actual: $rows[3]['what']);
		$this->assertSame(expected: 'Ill today. 1 day ill since the summer', actual: $rows[4]['what']);
		$this->assertSame(expected: 'Illness', actual: $rows[4]['kindLabel']);
		$this->assertSame(expected: 'New note from Anouk Visser, care coordinator', actual: $rows[5]['what']);
		$this->assertSame(expected: 'Care', actual: $rows[5]['kindLabel']);
		$this->assertSame(expected: 'Support request: housing', actual: $rows[6]['what']);
	}//end testEachKindIsWordedWithItsPill()

	/**
	 * Outside English a grade is written with a comma.
	 *
	 * @return void
	 */
	public function testGradesUseACommaOutsideEnglish(): void {
		$signals = [['learnerId' => 'u1', 'kind' => 'grades', 'failing' => [['course' => 'Wiskunde', 'value' => 4.5]], 'average' => 4.5]];

		$rows = (new MentorSignalRows())->rows(signals: $signals, profiles: [], staff: [], l10n: $this->l10n(language: 'nl'));

		$this->assertSame(expected: 'Wiskunde stands at 4,5', actual: $rows[0]['what']);
	}//end testGradesUseACommaOutsideEnglish()

	/**
	 * Without a profile the pupil shows as her id and the initials come from it; an unknown author shows as the id.
	 *
	 * @return void
	 */
	public function testMissingProfileAndStaffFallBackToIds(): void {
		$signals = [['learnerId' => 'pupil-9', 'kind' => 'care', 'authorId' => 'ghost']];

		$rows = (new MentorSignalRows())->rows(signals: $signals, profiles: [], staff: ['ghost' => ['name' => ' ']], l10n: $this->l10n());

		$this->assertSame(expected: 'pupil-9', actual: $rows[0]['name']);
		$this->assertSame(expected: 'PU', actual: $rows[0]['initials']);
		$this->assertSame(expected: 'New note from ghost', actual: $rows[0]['what']);
	}//end testMissingProfileAndStaffFallBackToIds()

	/**
	 * No signals give no rows.
	 *
	 * @return void
	 */
	public function testNoSignalsGiveNoRows(): void {
		$this->assertSame(expected: [], actual: (new MentorSignalRows())->rows(signals: [], profiles: [], staff: [], l10n: $this->l10n()));
	}//end testNoSignalsGiveNoRows()
}//end class
