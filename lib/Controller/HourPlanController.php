<?php

/**
 * Learniq Hour Plan Controller
 *
 * `GET /api/hour-plans/activities?academicYear=YYYY-YYYY`: the teaching
 * activities a school year needs, derived from the hour plans, for the
 * activities page and a timetabler's tools. `GET /api/hour-plans/activities.csv`
 * answers the same list as a CSV file for the timetabling system. Readable by
 * `instructors`, `team-leads` and `compliance-officers` (and admins); the
 * check is in the method body (gate 7).
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-learniq-lists-the-teaching-activities-a-school-year-needs
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\HourPlanActivityServiceInterface;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the teaching activities of a school year to staff.
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-learniq-lists-the-teaching-activities-a-school-year-needs
 */
class HourPlanController extends Controller {

	/**
	 * Groups that read the activity list.
	 */
	private const READER_GROUPS = ['instructors', 'team-leads', 'compliance-officers'];

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request      HTTP request.
	 * @param IUserSession            $userSession  The caller.
	 * @param IGroupManager           $groupManager Group checks.
	 * @param HourPlanActivityServiceInterface $activities   Derives the activities.
	 * @param SchoolYear              $schoolYear   The school's school year, which says the day it starts.
	 * @param ITimeFactory            $time         Today.
	 * @param IL10N                   $l10n         Translates the CSV's column headers.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly HourPlanActivityServiceInterface $activities,
		private readonly SchoolYear $schoolYear,
		private readonly ITimeFactory $time,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The teaching activities of a school year.
	 *
	 * Without a school year it answers the next one, the year being planned,
	 * counted from the day the school's year starts (`school_year_start`).
	 * `current` reads the year today falls in. Every answer names
	 * `currentAcademicYear`, the year today falls in.
	 *
	 * @param string $academicYear The school year, `YYYY-YYYY`; `current` for this one; empty for the next one.
	 *
	 * @return JSONResponse 200 with `academicYear`, `currentAcademicYear`, `activities` and `cohortsWithoutPlan`;
	 *                      400 for an unreadable year; 401 without a user; 403 outside the staff groups.
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-learniq-lists-the-teaching-activities-a-school-year-needs
	 * @spec openspec/specs/school-structure/spec.md#requirement-the-school-year-starts-on-the-day-the-school-sets
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function activities(string $academicYear = ''): JSONResponse {
		$answer = $this->readYear(academicYear: $academicYear);
		if ($answer instanceof JSONResponse) {
			return $answer;
		}

		return new JSONResponse(data: $answer, statusCode: Http::STATUS_OK);
	}//end activities()

	/**
	 * The teaching activities of a school year as a CSV file.
	 *
	 * The same list, year default and reader check as `activities()`, one
	 * row per activity, with translated column headers. A value holding a
	 * comma, semicolon, quote or line break is quoted, and a value a
	 * spreadsheet would read as a formula starts with an apostrophe.
	 *
	 * @param string $academicYear The school year, `YYYY-YYYY`; `current` for this one; empty for the next one.
	 *
	 * @return DataDownloadResponse|JSONResponse 200 with `teaching-activities-<year>.csv`;
	 *                                           400 for an unreadable year; 401 without a user; 403 outside the staff groups.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function activitiesCsv(string $academicYear = ''): DataDownloadResponse|JSONResponse {
		$answer = $this->readYear(academicYear: $academicYear);
		if ($answer instanceof JSONResponse) {
			return $answer;
		}

		return new DataDownloadResponse(
			data: $this->csvBody(activities: ($answer['activities'] ?? [])),
			filename: 'teaching-activities-'.$answer['academicYear'].'.csv',
			contentType: 'text/csv; charset=utf-8'
		);
	}//end activitiesCsv()

	/**
	 * The CSV file: a header line and one line per activity.
	 *
	 * @param array<int,array<string,mixed>> $activities The activities.
	 *
	 * @return string
	 */
	private function csvBody(array $activities): string {
		$columns = $this->csvColumns();
		$lines   = [$this->csvLine(values: array_values($columns))];
		foreach ($activities as $row) {
			$values = [];
			foreach (array_keys($columns) as $key) {
				$values[] = ($row[$key] ?? '');
			}

			$lines[] = $this->csvLine(values: $values);
		}

		return implode("\n", $lines)."\n";
	}//end csvBody()

	/**
	 * The CSV columns in the page's order: activity key to translated header.
	 *
	 * @return array<string,string>
	 */
	private function csvColumns(): array {
		return [
			'cohortName'    => $this->l10n->t('Group'),
			'programmeYear' => $this->l10n->t('Year of the programme'),
			'courseName'    => $this->l10n->t('Course'),
			'periodCode'    => $this->l10n->t('Period'),
			'contactHours'  => $this->l10n->t('Contact hours'),
			'otherHours'    => $this->l10n->t('Other hours'),
			'activityKind'  => $this->l10n->t('Kind of activity'),
			'teacherIds'    => $this->l10n->t('Teachers'),
		];
	}//end csvColumns()

	/**
	 * Check the caller and read the activities of a school year.
	 *
	 * @param string $academicYear The school year, `YYYY-YYYY`; `current` for this one; empty for the next one.
	 *
	 * @return array<string,mixed>|JSONResponse The answer, or the refusal to send.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	private function readYear(string $academicYear): array|JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$current      = $this->schoolYear->yearOf(date: $this->time->getDateTime()->format('Y-m-d'));
		$academicYear = $this->askedYear(academicYear: $academicYear, current: $current);
		if ($this->activities->intakeYearOf(academicYear: $academicYear, programmeYear: 1) === null) {
			return new JSONResponse(data: ['error' => 'The school year must read like 2026-2027.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return $this->withPeriodLabels(year: ($this->activities->forYear(academicYear: $academicYear) + ['currentAcademicYear' => $current]));
	}//end readYear()

	/**
	 * The activities of a year, each with the label its period column shows.
	 *
	 * @param array<string,mixed> $year The answer of the activities service.
	 *
	 * @return array<string,mixed> The same answer with a `periodLabel` on every activity.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	private function withPeriodLabels(array $year): array {
		foreach (($year['activities'] ?? []) as $index => $row) {
			$year['activities'][$index]['periodLabel'] = $this->periodLabel(periodCode: (string) ($row['periodCode'] ?? ''));
		}

		return $year;
	}//end withPeriodLabels()

	/**
	 * What the period column shows: the period code, or "Whole year" for a line with none.
	 *
	 * @param string $periodCode The period code, possibly empty.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	private function periodLabel(string $periodCode): string {
		if ($periodCode === '') {
			return $this->l10n->t('Whole year');
		}

		return $periodCode;
	}//end periodLabel()

	/**
	 * The school year a caller asked for: a year like 2026-2027, or a word relative to today.
	 *
	 * The words are `two-years-ago`, `previous`, `current`, `after-next` and, for no year at all, the next one.
	 *
	 * @param string $academicYear The asked year.
	 * @param string $current      The school year today falls in.
	 *
	 * @return string The year to read.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	private function askedYear(string $academicYear, string $current): string {
		$offsets = [
			'two-years-ago' => -2,
			'previous'      => -1,
			'current'       => 0,
			''              => 1,
			'after-next'    => 2,
		];
		if (isset($offsets[$academicYear]) === false) {
			return $academicYear;
		}

		$first = ((int) substr($current, 0, 4) + $offsets[$academicYear]);
		return sprintf('%04d-%04d', $first, $first + 1);
	}//end askedYear()

	/**
	 * The refusal for a caller who may not read the activities, or null.
	 *
	 * @return JSONResponse|null 401 without a user, 403 outside the staff groups.
	 */
	private function refusal(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if ($this->mayRead(uid: $user->getUID()) === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Only teachers, team leads and compliance officers can read the teaching activities.'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end refusal()

	/**
	 * One CSV line.
	 *
	 * @param array<int,mixed> $values The cells.
	 *
	 * @return string
	 */
	private function csvLine(array $values): string {
		return implode(',', array_map(fn (mixed $value): string => $this->csvCell(value: $value), $values));
	}//end csvLine()

	/**
	 * One CSV cell: a list is joined with spaces, a formula-like value gets a
	 * leading apostrophe, and a value with a separator, quote or line break is quoted.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function csvCell(mixed $value): string {
		$text = '';
		if (is_array($value) === true) {
			$text = implode(' ', $value);
		} else if ($value !== null) {
			$text = (string) $value;
		}

		if (preg_match('/^[=+\-@\t\r]/', $text) === 1) {
			$text = "'".$text;
		}

		if (preg_match('/[",\r\n;]/', $text) === 1) {
			$text = '"'.str_replace('"', '""', $text).'"';
		}

		return $text;
	}//end csvCell()

	/**
	 * Whether the caller is an admin or in a reader group.
	 *
	 * @param string $uid The caller.
	 *
	 * @return bool
	 */
	private function mayRead(string $uid): bool {
		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		foreach (self::READER_GROUPS as $group) {
			if ($this->groupManager->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;
	}//end mayRead()
}//end class
