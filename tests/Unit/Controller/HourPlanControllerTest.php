<?php

/**
 * Tests for HourPlanController.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/school-structure/spec.md#scenario-a-learner-cannot-read-the-activity-list
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use DateTime;
use OCA\Learniq\Controller\HourPlanController;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Service\HourPlanActivityService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Only staff groups read the activities; the year must be readable.
 */
class HourPlanControllerTest extends TestCase {

	/**
	 * Build the controller for a caller.
	 *
	 * @param string|null       $uid    The caller, or null for none.
	 * @param array<int,string> $groups The caller's groups.
	 * @param string            $today  Today, `Y-m-d`.
	 * @param string            $start  The school's `school_year_start`.
	 * @param string|null       $asked  The year forYear must be asked for, or null for any.
	 * @param string            $course The course name of the one activity.
	 *
	 * @return HourPlanController
	 */
	private function controller(
		?string $uid,
		array $groups = [],
		string $today = '2026-10-21',
		string $start = '08-01',
		?string $asked = null,
		string $course = 'Welding, basic'
	): HourPlanController {
		$session = $this->createMock(type: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(type: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $u): bool => in_array('admin', $groups, true));
		$groupManager->method('isInGroup')->willReturnCallback(static fn (string $u, string $g): bool => in_array($g, $groups, true));
		$service = $this->createMock(type: HourPlanActivityService::class);
		$service->method('intakeYearOf')->willReturnCallback(
			static function (string $y): ?string {
				if (preg_match('/^\d{4}-\d{4}$/', $y) === 1) {
					return $y;
				}

				return null;
			}
		);
		$forYear = $service->method('forYear');
		if ($asked !== null) {
			$forYear = $service->expects(self::once())->method('forYear')->with($asked);
		}

		$forYear->willReturn(
			[
				'academicYear'       => '2026-2027',
				'activities'         => [
					[
						'cohortId'      => 'c-mv2a',
						'cohortName'    => 'MV2A',
						'programmeYear' => 2,
						'courseName'    => $course,
						'periodCode'    => 'P1',
						'contactHours'  => 40,
						'otherHours'    => 0,
						'activityKind'  => 'lesson',
						'teacherIds'    => ['jan', 'piet'],
					],
				],
				'cohortsWithoutPlan' => [],
			]
		);

		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default) use ($start): string {
				if ($key === SchoolYear::KEY) {
					return $start;
				}

				return $default;
			}
		);
		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime($today));
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:'.$text);

		return new HourPlanController(
			request: $this->createMock(type: IRequest::class),
			userSession: $session,
			groupManager: $groupManager,
			activities: $service,
			schoolYear: new SchoolYear(appConfig: $config),
			time: $time,
			l10n: $l10n
		);
	}//end controller()

	/**
	 * A learner is refused.
	 *
	 * @return void
	 */
	public function testLearnerIsRefused(): void {
		self::assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->controller(uid: 'pupil', groups: ['learners'])->activities(academicYear: '2026-2027')->getStatus()
		);
		self::assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $this->controller(uid: null)->activities(academicYear: '2026-2027')->getStatus()
		);
	}//end testLearnerIsRefused()

	/**
	 * A teacher gets the activities; an unreadable year is a 400.
	 *
	 * @return void
	 */
	public function testStaffReadsTheActivities(): void {
		$response = $this->controller(uid: 'coord', groups: ['team-leads'])->activities(academicYear: '2026-2027');
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'c-mv2a', actual: $response->getData()['activities'][0]['cohortId']);

		self::assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $this->controller(uid: 'coord', groups: ['instructors'])->activities(academicYear: '2026')->getStatus()
		);
		self::assertSame(
			expected: Http::STATUS_OK,
			actual: $this->controller(uid: 'root', groups: ['admin'])->activities(academicYear: '2026-2027')->getStatus(),
			message: 'an admin reads them without a staff group'
		);
	}//end testStaffReadsTheActivities()

	/**
	 * Without a year, the next school year is read, counted from the school's own start.
	 *
	 * @return void
	 */
	public function testNoYearReadsTheNextSchoolYearFromTheSchoolsStart(): void {
		$response = $this->controller(uid: 'coord', groups: ['team-leads'], today: '2026-08-20', start: '09-01', asked: '2026-2027')->activities();
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: '2025-2026', actual: $response->getData()['currentAcademicYear']);

		$response = $this->controller(uid: 'coord', groups: ['team-leads'], today: '2026-08-20', asked: '2027-2028')->activities(academicYear: '');
		self::assertSame(expected: '2026-2027', actual: $response->getData()['currentAcademicYear']);
	}//end testNoYearReadsTheNextSchoolYearFromTheSchoolsStart()

	/**
	 * The word `current` reads the school year today falls in, for a page tab that cannot know the year.
	 *
	 * @return void
	 */
	public function testTheWordCurrentReadsTheSchoolYearTodayFallsIn(): void {
		$response = $this->controller(
			uid: 'coord',
			groups: ['team-leads'],
			today: '2026-08-20',
			start: '09-01',
			asked: '2025-2026'
		)->activities(academicYear: 'current');
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: '2025-2026', actual: $response->getData()['currentAcademicYear']);
	}//end testTheWordCurrentReadsTheSchoolYearTodayFallsIn()

	/**
	 * The relative words reach the years the old picker offered: two back, one back and two ahead.
	 *
	 * @return void
	 */
	public function testTheRelativeWordsReachTheOtherYearsOfThePicker(): void {
		foreach (['two-years-ago' => '2024-2025', 'previous' => '2025-2026', 'after-next' => '2028-2029'] as $word => $year) {
			$response = $this->controller(
				uid: 'coord',
				groups: ['team-leads'],
				today: '2026-10-20',
				start: '09-01',
				asked: $year
			)->activities(academicYear: $word);
			self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus(), message: $word);
		}
	}//end testTheRelativeWordsReachTheOtherYearsOfThePicker()

	/**
	 * Each activity carries the label its period column shows: the period code, or "Whole year" when it has none.
	 *
	 * @return void
	 */
	public function testEachActivityCarriesAPeriodLabel(): void {
		$response = $this->controller(uid: 'coord', groups: ['team-leads'], start: '09-01')->activities(academicYear: '2026-2027');
		self::assertSame(expected: 'P1', actual: $response->getData()['activities'][0]['periodLabel']);
	}//end testEachActivityCarriesAPeriodLabel()

	/**
	 * A year asked for is read as asked, whatever today is.
	 *
	 * @return void
	 */
	public function testAnAskedYearIsReadAsAsked(): void {
		$response = $this->controller(
			uid: 'coord',
			groups: ['instructors'],
			start: '09-01',
			asked: '2024-2025'
		)->activities(academicYear: '2024-2025');
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: '2026-2027', actual: $response->getData()['currentAcademicYear']);
	}//end testAnAskedYearIsReadAsAsked()

	/**
	 * The CSV holds translated headers and one row per activity, quoting a value with a comma.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	public function testStaffDownloadsTheActivitiesAsCsv(): void {
		$response = $this->controller(uid: 'coord', groups: ['instructors'])->activitiesCsv(academicYear: '2026-2027');
		self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		// The headers are read directly, because getHeaders() needs a running server.
		$headers = (new ReflectionProperty(class: Response::class, property: 'headers'))->getValue(object: $response);
		self::assertStringContainsString(needle: 'teaching-activities-2026-2027.csv', haystack: (string) $headers['Content-Disposition']);
		self::assertSame(expected: 'text/csv; charset=utf-8', actual: $headers['Content-Type']);
		self::assertSame(
			expected: "T:Group,T:Year of the programme,T:Course,T:Period,T:Contact hours,T:Other hours,T:Kind of activity,T:Teachers\n"
				."MV2A,2,\"Welding, basic\",P1,40,0,lesson,jan piet\n",
			actual: $response->render()
		);
	}//end testStaffDownloadsTheActivitiesAsCsv()

	/**
	 * A course name a spreadsheet would run as a formula is written as text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	public function testACellThatLeadsWithAFormulaCharacterIsNeutralised(): void {
		$cells = [
			'=1+1'   => "'=1+1",
			'+SUM(A)' => "'+SUM(A)",
			'-2+3'   => "'-2+3",
			'@cmd'   => "'@cmd",
			"\tx"    => "'\tx",
			"\rx"    => "\"'\rx\"",
		];
		foreach ($cells as $course => $written) {
			$response = $this->controller(uid: 'coord', groups: ['instructors'], course: $course)->activitiesCsv(academicYear: '2026-2027');
			$rows     = explode(separator: "\n", string: $response->render());
			self::assertStringContainsString(needle: ','.$written.',P1,', haystack: $rows[1]);
		}
	}//end testACellThatLeadsWithAFormulaCharacterIsNeutralised()

	/**
	 * The CSV is refused as the list is: a learner, no caller, an unreadable year.
	 *
	 * @return void
	 */
	public function testTheCsvRefusesAsTheListDoes(): void {
		self::assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->controller(uid: 'pupil', groups: ['learners'])->activitiesCsv(academicYear: '2026-2027')->getStatus()
		);
		self::assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $this->controller(uid: null)->activitiesCsv()->getStatus()
		);
		self::assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $this->controller(uid: 'coord', groups: ['team-leads'])->activitiesCsv(academicYear: '2026')->getStatus()
		);
	}//end testTheCsvRefusesAsTheListDoes()

	/**
	 * A cell a spreadsheet would read as a formula starts with an apostrophe, and a carriage return is quoted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
	 */
	public function testTheCsvGuardsFormulasAndQuotesCarriageReturns(): void {
		$controller = $this->controller(uid: 'coord', groups: ['instructors']);
		$cell       = new ReflectionMethod(objectOrMethod: $controller, method: 'csvCell');

		self::assertSame(expected: "'=SUM(A1)", actual: $cell->invoke($controller, '=SUM(A1)'));
		self::assertSame(expected: "'@cmd", actual: $cell->invoke($controller, '@cmd'));
		self::assertSame(expected: "\"'+1,2\"", actual: $cell->invoke($controller, '+1,2'));
		self::assertSame(expected: "\"line\rbreak\"", actual: $cell->invoke($controller, "line\rbreak"));
		self::assertSame(expected: '40', actual: $cell->invoke($controller, 40));
	}//end testTheCsvGuardsFormulasAndQuotesCarriageReturns()
}//end class
