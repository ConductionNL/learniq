<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Service\Pupil\PupilPageFigures;
use OCA\Learniq\Service\Pupil\PupilPageReader;
use OCA\Learniq\Service\Pupil\PupilWorkReader;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * PupilPageFigures reads a pupil's records and hands them to the figure builders.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
#[CoversClass(\OCA\Learniq\Service\Pupil\PupilPageFigures::class)]
class PupilPageFiguresTest extends TestCase {

	/**
	 * Words that fill their placeholders, in English.
	 *
	 * @return IL10N
	 */
	private function words(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $other, int $count): string => str_replace('%n', (string)$count, ($count === 1) ? $one : $other)
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		return $l10n;
	}//end words()

	/**
	 * Without the school year there are no weeks to draw and the reader is not asked.
	 *
	 * @return void
	 */
	public function testAttendanceWeeksAreEmptyWithoutTheSchoolYear(): void {
		$reader = $this->createMock(originalClassName: PupilPageReader::class);
		$reader->expects($this->never())->method('ofPupil');

		$figures = new PupilPageFigures(
			reader: $reader,
			work: $this->createMock(originalClassName: PupilWorkReader::class),
			l10n: $this->words(),
		);

		$this->assertSame(
			['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''],
			$figures->attendanceWeeksOf(learnerId: 'anna', today: '2026-12-29', zone: new DateTimeZone('Europe/Amsterdam'))
		);
	}//end testAttendanceWeeksAreEmptyWithoutTheSchoolYear()

	/**
	 * The late count is the pupil's late marks and the grades come from her own records.
	 *
	 * @return void
	 */
	public function testTheFiguresCountHerLateMarksAndReadHerGrades(): void {
		$reader = $this->createMock(originalClassName: PupilPageReader::class);
		$reader->method('ofPupil')->willReturnCallback(
			static fn (string $schema, string $learnerId): array => match ($schema) {
				'grade-entry' => [
					['courseName' => 'Maths', 'value' => 8.0, 'weight' => 1.0, 'lifecycle' => 'published'],
					['courseName' => 'Maths', 'value' => 6.0, 'weight' => 1.0, 'lifecycle' => 'published'],
				],
				default => [],
			}
		);
		$reader->method('nonNumericScaleIds')->willReturn([]);

		$work = $this->createMock(originalClassName: PupilWorkReader::class);
		$work->expects($this->once())->method('lateMarksOf')->with('anna')->willReturn(
			[
				['date' => '2026-12-01T08:30:00+01:00'],
				['date' => '2026-12-08T08:31:00+01:00'],
			]
		);

		$result = (new PupilPageFigures(reader: $reader, work: $work, l10n: $this->words()))->figuresOf(
			learnerId: 'anna',
			today: '2026-12-29',
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertSame(2, $result['lateCount']);
		$this->assertEquals(7.0, $result['average']);
	}//end testTheFiguresCountHerLateMarksAndReadHerGrades()
}
