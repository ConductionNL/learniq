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
use OCA\Learniq\Service\Pupil\SchoolYearSoFar;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The figures of a pupil's page: homework, key figures and the attendance weeks.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilPageFiguresTest extends TestCase {

	/**
	 * Words that fill their placeholders.
	 *
	 * @return IL10N
	 */
	private function words(): IL10N {
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $other, int $count): string => str_replace('%n', (string)$count, ($count === 1 ? $one : $other))
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');

		return $l10n;
	}//end words()

	/**
	 * Without a school year the attendance grid is an empty shell.
	 *
	 * @return void
	 */
	public function testAttendanceWeeksWithoutASchoolYearIsEmpty(): void {
		$figures = new PupilPageFigures(
			reader: $this->createStub(type: PupilPageReader::class),
			work: $this->createStub(type: PupilWorkReader::class),
			l10n: $this->words()
		);

		self::assertSame(
			['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''],
			$figures->attendanceWeeksOf(learnerId: 'pupil', today: '2026-12-31', zone: new DateTimeZone('Europe/Amsterdam'))
		);
	}//end testAttendanceWeeksWithoutASchoolYearIsEmpty()

	/**
	 * A school year that cannot name its first day also leaves the grid empty.
	 *
	 * @return void
	 */
	public function testAttendanceWeeksWhenTodayIsNotADateIsEmpty(): void {
		$year = $this->createStub(type: SchoolYearSoFar::class);
		$year->method('firstDayOf')->willReturn(null);
		$figures = new PupilPageFigures(
			reader: $this->createStub(type: PupilPageReader::class),
			work: $this->createStub(type: PupilWorkReader::class),
			l10n: $this->words(),
			schoolYear: $year
		);

		self::assertSame([], $figures->attendanceWeeksOf(learnerId: 'pupil', today: 'soon', zone: new DateTimeZone('UTC'))['rows']);
	}//end testAttendanceWeeksWhenTodayIsNotADateIsEmpty()

	/**
	 * With a school year the grid is built from the pupil's attendance records.
	 *
	 * @return void
	 */
	public function testAttendanceWeeksReadsThePupilsAttendanceRecords(): void {
		$year = $this->createStub(type: SchoolYearSoFar::class);
		$year->method('firstDayOf')->willReturn('2026-08-31');
		$reader = $this->createMock(type: PupilPageReader::class);
		$reader->expects(self::once())->method('ofPupil')->with('attendance-record', 'pupil')->willReturn([]);
		$figures = new PupilPageFigures(
			reader: $reader,
			work: $this->createStub(type: PupilWorkReader::class),
			l10n: $this->words(),
			schoolYear: $year
		);

		$grid = $figures->attendanceWeeksOf(learnerId: 'pupil', today: '2026-12-31', zone: new DateTimeZone('Europe/Amsterdam'));

		self::assertArrayHasKey('columns', $grid);
		self::assertArrayHasKey('rows', $grid);
		self::assertNotSame([], $grid['columns']);
	}//end testAttendanceWeeksReadsThePupilsAttendanceRecords()

	/**
	 * Homework counts the published assignments the pupil has not handed in.
	 *
	 * @return void
	 */
	public function testHomeworkOfCountsOpenAssignments(): void {
		$work = $this->createMock(type: PupilWorkReader::class);
		$work->expects(self::once())->method('publishedAssignments')->willReturn([]);
		$work->expects(self::once())->method('handInsOf')->with('pupil', 'profile-1')->willReturn([]);
		$figures = new PupilPageFigures(reader: $this->createStub(type: PupilPageReader::class), work: $work, l10n: $this->words());

		$homework = $figures->homeworkOf(learnerId: 'pupil', profileId: 'profile-1', today: '2026-12-31', zone: new DateTimeZone('UTC'));

		self::assertSame(0, $homework['openHomework']);
		self::assertArrayHasKey('homeworkLine', $homework);
	}//end testHomeworkOfCountsOpenAssignments()

	/**
	 * The key figures take the attendance summary of the current school year, not an older one.
	 *
	 * @return void
	 */
	public function testFiguresOfUsesTheSummaryOfThisSchoolYear(): void {
		$year = $this->createStub(type: SchoolYearSoFar::class);
		$year->method('start')->willReturn('08-01');
		$year->method('schoolDaysUpTo')->willReturn(100);
		$reader = $this->createStub(type: PupilPageReader::class);
		$reader->method('ofPupil')->willReturnCallback(
			static fn (string $schema): array => $schema === 'attendance-summary' ? [
				['schoolYear' => '2025-2026', 'absentDays' => 40, 'lateCount' => 9],
				['schoolYear' => '2026-2027', 'absentDays' => 10, 'lateCount' => 2],
			] : []
		);
		$reader->method('nonNumericScaleIds')->willReturn([]);
		$work = $this->createStub(type: PupilWorkReader::class);
		$work->method('lateMarksOf')->willReturn([]);
		$figures = new PupilPageFigures(reader: $reader, work: $work, l10n: $this->words(), schoolYear: $year);

		$result = $figures->figuresOf(learnerId: 'pupil', today: '2026-12-31', zone: new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(2, $result['lateCount']);
		self::assertSame(90, $result['presentPercent']);
	}//end testFiguresOfUsesTheSummaryOfThisSchoolYear()

	/**
	 * Without a school year the last summary row is used and present-this-year is left out.
	 *
	 * @return void
	 */
	public function testFiguresOfWithoutASchoolYearTakesTheLastSummary(): void {
		$reader = $this->createStub(type: PupilPageReader::class);
		$reader->method('ofPupil')->willReturnCallback(
			static fn (string $schema): array => $schema === 'attendance-summary' ? [['absentDays' => 1, 'lateCount' => 1], ['absentDays' => 3, 'lateCount' => 4]] : []
		);
		$reader->method('nonNumericScaleIds')->willReturn([]);
		$work = $this->createStub(type: PupilWorkReader::class);
		$work->method('lateMarksOf')->willReturn([]);
		$figures = new PupilPageFigures(reader: $reader, work: $work, l10n: $this->words());

		$result = $figures->figuresOf(learnerId: 'pupil', today: '2026-12-31', zone: new DateTimeZone('UTC'));

		self::assertSame(4, $result['lateCount']);
		self::assertNull($result['presentPercent']);
	}//end testFiguresOfWithoutASchoolYearTakesTheLastSummary()

	/**
	 * Without the school year there are no weeks to draw and the reader is not asked.
	 *
	 * @return void
	 */
	public function testAttendanceWeeksWithoutASchoolYearDoNotAskTheReader(): void {
		$reader = $this->createMock(type: PupilPageReader::class);
		$reader->expects($this->never())->method('ofPupil');

		$figures = new PupilPageFigures(
			reader: $reader,
			work: $this->createStub(type: PupilWorkReader::class),
			l10n: $this->words()
		);

		self::assertSame(
			['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''],
			$figures->attendanceWeeksOf(learnerId: 'anna', today: '2026-12-29', zone: new DateTimeZone('Europe/Amsterdam'))
		);
	}//end testAttendanceWeeksWithoutASchoolYearDoNotAskTheReader()

	/**
	 * The late count is the pupil's late marks and the grades come from her own records.
	 *
	 * @return void
	 */
	public function testTheFiguresCountHerLateMarksAndReadHerGrades(): void {
		$reader = $this->createMock(type: PupilPageReader::class);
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

		$work = $this->createMock(type: PupilWorkReader::class);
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

		self::assertSame(2, $result['lateCount']);
		self::assertEquals(7.0, $result['average']);
	}//end testTheFiguresCountHerLateMarksAndReadHerGrades()
}//end class
