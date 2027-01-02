<?php

/**
 * Unit tests for MentorSignals: Signals in my class on a mentor's Today (board vaartveld/LqRoleB).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\MentorSignalRows;
use OCA\Learniq\Service\Today\MentorSignals;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MentorSignals.
 */
class MentorSignalsTest extends TestCase {

	/**
	 * The story Monday.
	 *
	 * @var string
	 */
	private const TODAY = '2026-10-05';

	/**
	 * An IL10N in Dutch that fills placeholders and %n.
	 *
	 * @param string $language The language code.
	 *
	 * @return IL10N
	 */
	private function l10n(string $language='nl'): IL10N {
		$fill = static function (string $text, array $parameters): string {
			foreach (array_values($parameters) as $index => $value) {
				$text = str_replace('%' . ($index + 1) . '$s', (string)$value, $text);
			}

			return $text;
		};
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => $fill($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count, array $parameters=[]) use ($fill): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return $fill(str_replace('%n', (string)$count, $text), $parameters);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * The pupils of 3HV-B in this test.
	 *
	 * @return array<string, true>
	 */
	private static function pupils(): array {
		return ['joep' => true, 'fenna' => true, 'daan' => true, 'lisa' => true, 'emma' => true, 'sem' => true];
	}//end pupils()

	/**
	 * The rows the signals are made of.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function sources(): array {
		return [
			'flags' => [
				['learnerId' => 'joep', 'lifecycle' => 'reported', 'breachingRecordIds' => ['r1', 'r2', 'r3', 'r4', 'r5']],
				['learnerId' => 'sem', 'lifecycle' => 'resolved', 'breachingRecordIds' => ['r6']],
			],
			'finalGrades' => [
				['learnerId' => 'fenna', 'courseName' => 'Wiskunde A', 'value' => 5.2, 'passed' => false],
				['learnerId' => 'fenna', 'courseName' => 'Engels', 'value' => 7.1, 'passed' => true],
				['learnerId' => 'lisa', 'courseName' => 'Wiskunde A', 'value' => 5.0, 'passed' => false],
				['learnerId' => 'lisa', 'courseName' => 'Frans', 'value' => 5.3, 'passed' => false],
				['learnerId' => 'lisa', 'courseName' => 'Biologie', 'value' => 5.4, 'passed' => false],
				['learnerId' => 'lisa', 'courseName' => 'Engels', 'value' => 5.9, 'passed' => true],
				['learnerId' => 'sem', 'courseName' => 'Engels', 'value' => 6.0, 'passed' => true],
			],
			'reports' => [
				['learnerId' => 'daan', 'reasonKind' => 'illness', 'lifecycle' => 'approved', 'dateFrom' => '2026-09-17', 'dateTo' => '2026-09-22'],
				['learnerId' => 'daan', 'reasonKind' => 'illness', 'lifecycle' => 'rejected', 'dateFrom' => '2026-09-28', 'dateTo' => '2026-09-28'],
				['learnerId' => 'daan', 'reasonKind' => 'illness', 'lifecycle' => 'approved', 'dateFrom' => '2026-06-01', 'dateTo' => '2026-06-05'],
				['learnerId' => 'daan', 'reasonKind' => 'illness', 'lifecycle' => 'approved', 'dateFrom' => self::TODAY, 'dateTo' => self::TODAY],
			],
			'notes' => [
				['learnerId' => 'emma', 'authorId' => 'anouk', 'date' => '2026-10-01'],
				['learnerId' => 'sem', 'authorId' => 'pieter', 'date' => '2026-10-02'],
				['learnerId' => 'sem', 'authorId' => 'anouk', 'date' => '2026-09-01'],
				['learnerId' => 'daan', 'authorId' => 'anouk', 'date' => '2026-10-03'],
			],
			'supportRequests' => [
				['learnerId' => 'joep', 'supportDomain' => 'Verzuim', 'lifecycle' => 'submitted'],
				['learnerId' => 'sem', 'supportDomain' => 'Taal', 'lifecycle' => 'decided'],
			],
		];
	}//end sources()

	/**
	 * Today's reports by pupil: Daan is reported ill.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function reportRows(): array {
		return ['daan' => ['learnerId' => 'daan', 'reasonKind' => 'illness', 'lifecycle' => 'approved']];
	}//end reportRows()

	/**
	 * One signal per pupil, its kind the first that applies, listed in the order of kinds.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-3hv-b-on-monday-mentors-today-lists-the-signals-in-her-class-one
	 */
	public function testOneSignalPerPupilInTheOrderOfKinds(): void {
		$signals = (new MentorSignals())->signals(
			pupils: self::pupils(),
			reportRows: self::reportRows(),
			sources: self::sources(),
			uid: 'pieter',
			today: self::TODAY
		);

		self::assertSame(
			expected: [['joep', 'attendance'], ['fenna', 'grades'], ['lisa', 'grades'], ['daan', 'illness'], ['emma', 'care']],
			actual: array_map(static fn (array $signal): array => [$signal['learnerId'], $signal['kind']], $signals)
		);
	}//end testOneSignalPerPupilInTheOrderOfKinds()

	/**
	 * The lines and pills as the board draws them.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-3hv-b-on-monday-mentors-today-lists-the-signals-in-her-class-one
	 * @spec openspec/specs/dashboard/spec.md#scenario-a-pupil-reported-ill-today
	 */
	public function testTheRowsReadAsTheBoard(): void {
		$service = new MentorSignals();
		$rows = (new MentorSignalRows())->rows(
			signals: $service->signals(pupils: self::pupils(), reportRows: self::reportRows(), sources: self::sources(), uid: 'pieter', today: self::TODAY),
			profiles: [
				'joep' => ['givenName' => 'Joep', 'familyName' => 'Boekweitrode'],
				'lisa' => ['givenName' => 'Lisa', 'familyName' => 'van Dijk'],
				'fenna' => ['givenName' => 'Fenna', 'familyName' => 'de Jong'],
			],
			staff: ['anouk' => ['name' => 'Anouk Visser', 'qualifications' => ['zorgcoördinator', 'orthopedagoog']]],
			l10n: $this->l10n()
		);

		self::assertSame(
			expected: [
				['Joep Boekweitrode', 'JB', 'Absence', '5 lesson hours absent without notice'],
				['Fenna de Jong', 'FJ', 'Grades', 'Wiskunde A stands at 5,2'],
				['Lisa van Dijk', 'LD', 'Grades', '3 subjects below a pass, average 5,4'],
				['daan', 'DA', 'Illness', 'Ill today. 5 days ill since the summer'],
				['emma', 'EM', 'Care', 'New note from Anouk Visser, zorgcoördinator'],
			],
			actual: array_map(static fn (array $row): array => [$row['name'], $row['initials'], $row['kindLabel'], $row['what']], $rows)
		);
	}//end testTheRowsReadAsTheBoard()

	/**
	 * Her own note is no news to the mentor, an old note is no signal, and an open support request is.
	 *
	 * @return void
	 */
	public function testCareIsANewNoteBySomebodyElseOrAnOpenSupportRequest(): void {
		$sources = self::sources();
		$sources['supportRequests'][] = ['learnerId' => 'sem', 'supportDomain' => 'Gedrag', 'lifecycle' => 'in-deliberation'];
		$service = new MentorSignals();
		$signals = $service->signals(pupils: ['sem' => true], reportRows: [], sources: $sources, uid: 'pieter', today: self::TODAY);
		$rows = (new MentorSignalRows())->rows(signals: $signals, profiles: [], staff: [], l10n: $this->l10n());

		self::assertSame(expected: 'Support request: Gedrag', actual: $rows[0]['what']);
		self::assertSame(
			expected: [],
			actual: $service->signals(pupils: ['sem' => true], reportRows: [], sources: self::sources(), uid: 'pieter', today: self::TODAY)
		);
	}//end testCareIsANewNoteBySomebodyElseOrAnOpenSupportRequest()

	/**
	 * English reads a decimal point; a flag without breaching records still reads as a flag.
	 *
	 * @return void
	 */
	public function testEnglishDecimalsAndAFlagWithoutHours(): void {
		$sources = [
			'flags' => [['learnerId' => 'joep', 'lifecycle' => 'open']],
			'finalGrades' => [['learnerId' => 'fenna', 'courseName' => 'Maths', 'value' => 4.94]],
		];
		$service = new MentorSignals();
		$rows = (new MentorSignalRows())->rows(
			signals: $service->signals(pupils: ['joep' => true, 'fenna' => true], reportRows: [], sources: $sources, uid: 'pieter', today: self::TODAY),
			profiles: [],
			staff: [],
			l10n: $this->l10n(language: 'en')
		);

		self::assertSame(expected: ['An attendance flag is open', 'Maths stands at 4.9'], actual: array_column($rows, 'what'));
	}//end testEnglishDecimalsAndAFlagWithoutHours()

	/**
	 * The school year starts on 1 August.
	 *
	 * @return void
	 */
	public function testTheSchoolYearStartsInAugust(): void {
		self::assertSame(expected: '2026-08-01', actual: MentorSignals::schoolYearStart(today: '2026-10-05'));
		self::assertSame(expected: '2025-08-01', actual: MentorSignals::schoolYearStart(today: '2026-03-02'));
		self::assertSame(expected: '2026-08-01', actual: MentorSignals::schoolYearStart(today: '2026-08-01'));
	}//end testTheSchoolYearStartsInAugust()

	/**
	 * A note's author without a name reads as her user id; one without a
	 * qualification reads as her name alone.
	 *
	 * @return void
	 */
	public function testANoteAuthorWithoutNameOrQualification(): void {
		$rows = (new MentorSignalRows())->rows(
			signals: [
				['learnerId' => 'sem', 'kind' => 'care', 'authorId' => 'k.devries'],
				['learnerId' => 'sem', 'kind' => 'care', 'authorId' => 'anouk'],
			],
			profiles: [],
			staff: ['k.devries' => ['name' => '  '], 'anouk' => ['name' => 'Anouk Visser', 'qualifications' => []]],
			l10n: $this->l10n()
		);

		self::assertSame(expected: ['New note from k.devries', 'New note from Anouk Visser'], actual: array_column($rows, 'what'));
	}//end testANoteAuthorWithoutNameOrQualification()

	/**
	 * A grade's own pass mark decides whether it fails; an illness report
	 * whose dates cannot be read adds no day beyond today.
	 *
	 * @return void
	 */
	public function testAnOwnPassMarkAndAnUnreadableIllnessReport(): void {
		$sources = [
			'finalGrades' => [
				['learnerId' => 'fenna', 'courseName' => 'Wiskunde B', 'value' => 6.0, 'passMark' => 6.5],
				['learnerId' => 'lisa', 'courseName' => 'Wiskunde B', 'value' => 5.0, 'passMark' => 4.5],
			],
			'reports' => [['learnerId' => 'daan', 'reasonKind' => 'illness', 'lifecycle' => 'approved', 'dateFrom' => 'last week']],
		];

		$signals = (new MentorSignals())->signals(
			pupils: ['fenna' => true, 'lisa' => true, 'daan' => true],
			reportRows: self::reportRows(),
			sources: $sources,
			uid: 'pieter',
			today: self::TODAY
		);

		self::assertSame(expected: [['fenna', 'grades'], ['daan', 'illness']], actual: array_map(static fn (array $signal): array => [$signal['learnerId'], $signal['kind']], $signals));
		self::assertSame(expected: 1, actual: $signals[1]['days']);
	}//end testAnOwnPassMarkAndAnUnreadableIllnessReport()

	/**
	 * A grade that is not current never counts, and a grade exactly at its pass mark passes.
	 *
	 * @return void
	 */
	public function testAReplacedGradeAndAGradeAtItsPassMarkGiveNoSignal(): void {
		$sources = [
			'finalGrades' => [
				['learnerId' => 'fenna', 'courseName' => 'Wiskunde B', 'value' => 3.0, 'current' => false],
				['learnerId' => 'lisa', 'courseName' => 'Wiskunde B', 'value' => 6.0, 'passMark' => 6.0],
			],
		];

		$signals = (new MentorSignals())->signals(
			pupils: ['fenna' => true, 'lisa' => true],
			reportRows: self::reportRows(),
			sources: $sources,
			uid: 'pieter',
			today: self::TODAY
		);

		self::assertSame(expected: [], actual: $signals);
	}//end testAReplacedGradeAndAGradeAtItsPassMarkGiveNoSignal()
}//end class
