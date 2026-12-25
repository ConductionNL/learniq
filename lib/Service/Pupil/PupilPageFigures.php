<?php

/**
 * Learniq Pupil Page Figures
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The figures of a pupil's page: grades, attendance this school year,
 * homework and the attendance grid per week since the school year began.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Support\SchoolYear;
use OCP\IL10N;

/**
 * Reads and shapes the figures of a pupil's page.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilPageFigures {

	/**
	 * Constructor.
	 *
	 * @param PupilPageReader      $reader     The pupil's records.
	 * @param PupilWorkReader      $work       Her work and late marks.
	 * @param IL10N                $l10n       Messages.
	 * @param SchoolYearSoFar|null $schoolYear The school year's school days so far, for present this year; null leaves it out.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PupilPageReader $reader,
		private readonly PupilWorkReader $work,
		private readonly IL10N $l10n,
		private readonly ?SchoolYearSoFar $schoolYear=null,
	) {
	}//end __construct()

	/**
	 * The pupil's homework figures, from the published assignments and her hand-ins.
	 *
	 * @param string       $learnerId The pupil's Nextcloud user id.
	 * @param string       $profileId Her LearnerProfile uuid.
	 * @param string       $today     Today, Y-m-d in the school's zone.
	 * @param DateTimeZone $zone      The school's zone.
	 *
	 * @return array{openHomework: int, homeworkLine: string}
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function homeworkOf(string $learnerId, string $profileId, string $today, DateTimeZone $zone): array {
		return (new PupilFigures())->homework(
			assignments: $this->work->publishedAssignments(),
			submissions: $this->work->handInsOf(learnerId: $learnerId, profileId: $profileId),
			profileId: $profileId,
			today: $today,
			zone: $zone,
			l10n: $this->l10n
		);
	}//end homeworkOf()

	/**
	 * The page's key figures (board vaartveld/LqDetail): the average, present this year and late.
	 *
	 * @param string       $learnerId The pupil.
	 * @param string       $today     Today, Y-m-d in the school's zone.
	 * @param DateTimeZone $zone      The school's zone.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function figuresOf(string $learnerId, string $today, DateTimeZone $zone): array {
		$schoolYear = null;
		$schoolDays = null;
		if ($this->schoolYear !== null) {
			$schoolYear = (new SchoolYear())->yearOf(date: $today, start: $this->schoolYear->start());
			$schoolDays = $this->schoolYear->schoolDaysUpTo(today: $today);
		}

		$summary = null;
		foreach ($this->reader->ofPupil(schema: 'attendance-summary', learnerId: $learnerId) as $row) {
			if ($schoolYear === null || (string)($row['schoolYear'] ?? '') === $schoolYear) {
				$summary = $row;
			}
		}

		return (new PupilFigures())->figuresOf(
			grades: $this->reader->ofPupil(schema: 'grade-entry', learnerId: $learnerId),
			summary: $summary,
			schoolDays: $schoolDays,
			lateMarks: $this->work->lateMarksOf(learnerId: $learnerId),
			l10n: $this->l10n,
			zone: $zone,
			skipScales: $this->reader->nonNumericScaleIds()
		);
	}//end figuresOf()

	/**
	 * Her attendance this school year per week (board vaartveld/LqDetail
	 * "Aanwezigheid dit schooljaar"), for the page's `mark-grid` card; empty
	 * without the school year.
	 *
	 * @param string       $learnerId The pupil.
	 * @param string       $today     Today, Y-m-d in the school's zone.
	 * @param DateTimeZone $zone      The school's zone.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
	 */
	public function attendanceWeeksOf(string $learnerId, string $today, DateTimeZone $zone): array {
		$firstDay = $this->schoolYear?->firstDayOf(today: $today);
		if ($firstDay === null) {
			return ['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''];
		}

		$grid = new PupilAttendanceWeeks(l10n: $this->l10n, zone: $zone, firstDay: $firstDay, today: $today);

		return $grid->weeksOf(records: $this->reader->ofPupil(schema: 'attendance-record', learnerId: $learnerId));
	}//end attendanceWeeksOf()
}//end class
