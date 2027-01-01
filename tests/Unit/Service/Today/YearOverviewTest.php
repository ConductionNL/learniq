<?php

/**
 * Unit tests for YearOverview: Absence and results per year on a head's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\YearOverview;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
 */
class YearOverviewTest extends TestCase {

	/**
	 * An IL10N that speaks Dutch.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				$text = str_replace(['%1$s of %2$s', 'Year %s'], ['%1$s van %2$s', 'Leerjaar %s'], $text);
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%'.($index + 1).'$s', (string)$value, $text);
				}

				return str_replace('%s', (string)($parameters[0] ?? ''), $text);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count): string {
				$forms = ['%n pupil' => ['%n leerling', '%n leerlingen'], '%n lesson hour' => ['%n lesuur', '%n lesuren']];
				$form  = $forms[$one][1];
				if ($count === 1) {
					$form = $forms[$one][0];
				}

				return str_replace('%n', (string)$count, $form);
			}
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		return $l10n;
	}//end l10n()

	/**
	 * A group of a year with its pupils, and today's lesson with marks.
	 *
	 * @param string               $id        The cohort id.
	 * @param int|null             $year      Its programmeYear.
	 * @param string               $programme Its programme.
	 * @param list<string>         $pupils    Its pupils.
	 * @param array<string, string> $marks    Today's marks by pupil.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(string $id, ?int $year, string $programme, array $pupils, array $marks=[]): array {
		$rows = [];
		foreach ($marks as $pupil => $status) {
			$rows[$pupil] = ['status' => $status];
		}

		return [
			'cohort'   => ['id' => $id, 'programmeYear' => $year, 'programmeId' => $programme, 'learnerIds' => $pupils],
			'sessions' => [['id' => 's-'.$id, 'lifecycle' => 'scheduled']],
			'marks'    => ['s-'.$id => $rows],
		];
	}//end group()

	/**
	 * Two years of havo and one of vwo, each row with its counts; a group without a year is left out.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-the-teamleider-reads-her-years
	 */
	public function testOneRowPerYearOfAProgramme(): void {
		$now        = new DateTimeImmutable('2026-10-05T10:00:00+02:00');
		$groups     = [
			self::group(id: '5h', year: 5, programme: 'havo', pupils: ['e']),
			self::group(id: '4h1', year: 4, programme: 'havo', pupils: ['a', 'b'], marks: ['a' => 'absent-unexcused']),
			self::group(id: '4h2', year: 4, programme: 'havo', pupils: ['c']),
			self::group(id: '4v', year: 4, programme: 'vwo', pupils: ['d'], marks: ['d' => 'present']),
			self::group(id: 'club', year: null, programme: 'havo', pupils: ['z']),
		];
		$programmes = ['havo' => ['name' => 'Havo'], 'vwo' => ['name' => 'Vwo']];
		$unexcused  = [
			['learnerId' => 'a', 'status' => 'absent-unexcused', 'markedAt' => '2026-10-05T08:30:00+02:00', 'lesuren' => 2],
			['learnerId' => 'b', 'status' => 'absent-unexcused', 'markedAt' => '2026-09-14T08:30:00+02:00'],
			['learnerId' => 'c', 'status' => 'absent-unexcused', 'markedAt' => '2026-08-31T08:30:00+02:00', 'lesuren' => 5],
		];
		$finalGrades = [
			['learnerId' => 'a', 'value' => 6.0],
			['learnerId' => 'b', 'value' => 7.0],
			['learnerId' => 'c', 'value' => 6.4],
			['learnerId' => 'd', 'value' => 8.0],
		];
		$fails       = [
			['learnerId' => 'a', 'passed' => false],
			['learnerId' => 'a', 'passed' => false],
			['learnerId' => 'a', 'passed' => false],
			['learnerId' => 'b', 'passed' => false],
			['learnerId' => 'c', 'passed' => true],
		];

		$rows = (new YearOverview(l10n: $this->l10n()))->rows(
			groups: $groups,
			programmes: $programmes,
			unexcused: $unexcused,
			finalGrades: $finalGrades,
			fails: $fails,
			now: $now
		)['rows'];

		self::assertSame(
			expected: [
				['4 havo', '3 leerlingen', '2 van 3', '3 lesuren', '6,5', '1 leerling'],
				['4 vwo', '1 leerling', '1 van 1', '0 lesuren', '8,0', '0 leerlingen'],
				['5 havo', '1 leerling', '1 van 1', '0 lesuren', '', '0 leerlingen'],
			],
			actual: array_map(
				static fn (array $row): array => [$row['year'], $row['pupilsLabel'], $row['present'], $row['unexcused'], $row['average'], $row['insufficient']],
				$rows
			)
		);
	}//end testOneRowPerYearOfAProgramme()

	/**
	 * A year whose programme is not known reads "Leerjaar 3"; no groups read no rows.
	 *
	 * @return void
	 */
	public function testUnknownProgrammeAndNoGroups(): void {
		$overview = new YearOverview(l10n: $this->l10n());
		$now      = new DateTimeImmutable('2026-10-05T10:00:00+02:00');
		$rows     = $overview->rows(
			groups: [self::group(id: 'x', year: 3, programme: 'gone', pupils: ['a'])],
			programmes: [],
			unexcused: [],
			finalGrades: [],
			fails: [],
			now: $now
		)['rows'];

		self::assertSame(expected: 'Leerjaar 3', actual: $rows[0]['year']);
		self::assertSame(
			expected: ['rows' => []],
			actual: $overview->rows(groups: [], programmes: [], unexcused: [], finalGrades: [], fails: [], now: $now)
		);
	}//end testUnknownProgrammeAndNoGroups()

	/**
	 * Only records of an absence without notice count: an excused absence
	 * and a row that is not a record add no hours.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-the-teamleider-reads-her-years
	 */
	public function testOnlyAbsencesWithoutNoticeCount(): void {
		$rows = (new YearOverview(l10n: $this->l10n()))->rows(
			groups: [self::group(id: '4h', year: 4, programme: 'havo', pupils: ['a'])],
			programmes: ['havo' => ['name' => 'Havo']],
			unexcused: [
				['learnerId' => 'a', 'status' => 'absent-excused', 'markedAt' => '2026-10-05T08:30:00+02:00', 'lesuren' => 4],
				'not a record',
				['learnerId' => 'a', 'status' => 'absent-unexcused', 'markedAt' => '2026-10-05T08:30:00+02:00'],
			],
			finalGrades: [],
			fails: [],
			now: new DateTimeImmutable('2026-10-05T10:00:00+02:00')
		)['rows'];

		self::assertSame(expected: '1 lesuur', actual: $rows[0]['unexcused']);
	}//end testOnlyAbsencesWithoutNoticeCount()
}//end class
