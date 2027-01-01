<?php

/**
 * The primary school example set keeps its promises.
 *
 * ExampleSetDescriptorContractTest proves the file loads (shape, uuids,
 * references, schema validity). This test proves the story is consistent: an
 * absence falls on a school day of the pupil's own class and is marked by the
 * teacher who works that weekday, a report card counts exactly those marks, and
 * the removal list covers every object once.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Service\DemoDataService;
use OCA\Learniq\Service\ExampleSetPreparation;
use OCA\Learniq\Service\ExampleSetSources;
use OCA\Learniq\Service\SeedProfileService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Content and consistency of lib/Settings/profiles/po.json.
 */
class PrimarySchoolExampleSetTest extends TestCase {

	/**
	 * The decoded set, per schema slug.
	 *
	 * @var array<string, array<int, array<string, mixed>>>|null
	 */
	private static ?array $objects = null;

	/**
	 * The set's objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function of(string $schema): array {
		if (self::$objects === null) {
			$set = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/profiles/po.json'), true);
			self::$objects = $set['x-openregister']['seedData']['objects'];
		}

		return (self::$objects[$schema] ?? []);
	}//end of()

	/**
	 * Index a list of objects by one field.
	 *
	 * @param array<int, array<string, mixed>> $rows  The objects.
	 * @param string                           $field The field.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function by(array $rows, string $field): array {
		$index = [];
		foreach ($rows as $row) {
			$index[(string)$row[$field]] = $row;
		}

		return $index;
	}//end by()

	/**
	 * One school, two locations, groups 1 to 8 in seven classes with a
	 * combined 5/6, about 200 pupils, each with a guardian and an enrolment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-primary-school-set-is-one-consistent-school
	 */
	public function testTheSchoolHasItsPromisedShape(): void {
		self::assertCount(1, self::of('school'));
		self::assertCount(2, self::of('vestiging'));
		self::assertSame(
			['Groep 1', 'Groep 2', 'Groep 3', 'Groep 4', 'Groep 5/6', 'Groep 7', 'Groep 8'],
			array_column(self::of('cohort'), 'name')
		);

		$profiles = self::of('learner-profile');
		$pupils   = array_values(array_filter($profiles, static fn (array $p): bool => $p['roles'] === ['learner']));
		$byUuid   = self::by($profiles, 'uuid');
		self::assertGreaterThanOrEqual(180, count($pupils));
		self::assertLessThanOrEqual(220, count($pupils));
		foreach ($pupils as $pupil) {
			self::assertNotEmpty($pupil['guardianRefs'], $pupil['ncUserId'] . ' has a guardian');
			foreach ($pupil['guardianRefs'] as $ref) {
				self::assertSame(['parent'], $byUuid[$ref]['roles']);
			}

			self::assertArrayNotHasKey('bsnEncrypted', $pupil);
		}

		$enrolled = array_column(self::of('enrolment'), 'learnerId');
		self::assertSame(count($pupils), count(array_unique($enrolled)));
		self::assertEqualsCanonicalizing(array_column($pupils, 'ncUserId'), $enrolled);

		self::assertCount(2, self::of('report-period'));
		self::assertNotEmpty(self::of('staff'));
		self::assertNotEmpty(self::of('subjectteacherassignment'));
		self::assertNotEmpty(self::of('lvs-result'));
		self::assertNotEmpty(self::of('dossier-note'));
		self::assertNotEmpty(self::of('support-request'));
	}//end testTheSchoolHasItsPromisedShape()

	/**
	 * Every mark sits on a session of the pupil's own class, on a school day,
	 * marked by the teacher who works that weekday.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-primary-school-set-is-one-consistent-school
	 * @spec   openspec/specs/example-sets/spec.md#scenario-an-absence-belongs-to-the-pupils-own-class-and-teacher
	 */
	public function testEveryMarkBelongsToThePupilsOwnClassAndTeacher(): void {
		$sessions  = self::by(self::of('session'), 'uuid');
		$cohorts   = self::by(self::of('cohort'), 'uuid');
		$enrolment = self::by(self::of('enrolment'), 'learnerId');
		$weekdays  = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

		self::assertGreaterThan(1000, count(self::of('attendance-record')));
		foreach (self::of('attendance-record') as $mark) {
			$session = $sessions[$mark['sessionId']];
			self::assertSame($enrolment[$mark['learnerId']]['cohortId'], $session['cohortId'], $mark['slug']);
			self::assertSame($session['cohortId'], $mark['cohortId'], $mark['slug']);

			$day = new \DateTimeImmutable($session['startsAt']);
			self::assertLessThan(6, (int)$day->format('N'), $mark['slug'] . ' is on a weekday');
			self::assertGreaterThanOrEqual($enrolment[$mark['learnerId']]['inschrijvingDate'], $day->format('Y-m-d'));

			$weekday = $weekdays[((int)$day->format('N')) - 1];
			$onDuty  = array_values(array_filter(
				$cohorts[$session['cohortId']]['teacherAssignments'],
				static fn (array $a): bool => in_array($weekday, $a['days'], true)
			));
			self::assertSame($onDuty[0]['teacherId'], $mark['markedBy'], $mark['slug'] . ' is marked by the teacher on duty');
		}
	}//end testEveryMarkBelongsToThePupilsOwnClassAndTeacher()

	/**
	 * No session falls in a holiday or on a study day of its report period.
	 *
	 * @return void
	 */
	public function testNoSessionFallsInAHolidayOrOnAStudyDay(): void {
		$closed = [];
		foreach (self::of('report-period') as $period) {
			foreach ($period['holidays'] as $holiday) {
				for ($d = new \DateTimeImmutable($holiday['startDate']); $d <= new \DateTimeImmutable($holiday['endDate']); $d = $d->modify('+1 day')) {
					$closed[$d->format('Y-m-d')] = $holiday['name'];
				}
			}

			foreach ($period['studyDays'] as $studyDay) {
				$closed[$studyDay['date']] = $studyDay['description'];
			}
		}

		self::assertNotEmpty($closed);
		foreach (self::of('session') as $session) {
			$day = substr($session['startsAt'], 0, 10);
			self::assertArrayNotHasKey($day, $closed, $session['title'] . ' falls on a day the school is closed');
		}
	}//end testNoSessionFallsInAHolidayOrOnAStudyDay()

	/**
	 * A report card's attendance summary counts exactly the marks in its
	 * period, so the card and the attendance list never disagree.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-primary-school-set-is-one-consistent-school
	 * @spec   openspec/specs/example-sets/spec.md#scenario-the-report-card-and-the-attendance-list-agree-primary-school-set-is-one-consistent-school
	 */
	public function testReportCardsCountTheMarksOfTheirPeriod(): void {
		$sessions = self::by(self::of('session'), 'uuid');
		$periods  = self::by(self::of('report-period'), 'uuid');
		$counted  = [];
		foreach (self::of('attendance-record') as $mark) {
			$day = substr($sessions[$mark['sessionId']]['startsAt'], 0, 10);
			foreach ($periods as $uuid => $period) {
				if ($day >= $period['startDate'] && $day <= $period['endDate']) {
					$counted[$mark['learnerId'] . '|' . $uuid][$mark['status']] = (($counted[$mark['learnerId'] . '|' . $uuid][$mark['status']] ?? 0) + 1);
				}
			}
		}

		self::assertGreaterThan(300, count(self::of('report-card')));
		foreach (self::of('report-card') as $card) {
			$tally   = ($counted[$card['learnerId'] . '|' . $card['reportPeriodId']] ?? []);
			$summary = $card['attendanceSummary'];
			self::assertSame(($tally['absent-excused'] ?? 0), $summary['absentExcusedCount'], $card['slug']);
			self::assertSame(($tally['absent-unexcused'] ?? 0), $summary['absentUnexcusedCount'], $card['slug']);
			self::assertSame(($tally['late'] ?? 0), $summary['lateCount'], $card['slug']);
			self::assertSame(($tally['left-early'] ?? 0), $summary['leftEarlyCount'], $card['slug']);
		}
	}//end testReportCardsCountTheMarksOfTheirPeriod()

	/**
	 * The leerplicht story holds: a groep 7 pupil crosses 16 unexcused hours
	 * and the flag lists exactly those marks.
	 *
	 * @return void
	 */
	public function testTheLeerplichtFlagListsItsUnexcusedMarks(): void {
		$flag  = self::of('attendance-flag')[0];
		$marks = self::by(self::of('attendance-record'), 'uuid');

		self::assertGreaterThan(16, $flag['metricValue']);
		foreach ($flag['breachingRecordIds'] as $uuid) {
			self::assertSame('absent-unexcused', $marks[$uuid]['status']);
			self::assertSame($flag['learnerId'], $marks[$uuid]['learnerId']);
		}
	}//end testTheLeerplichtFlagListsItsUnexcusedMarks()

	/**
	 * Loads and removes cleanly: the service offers the set with its true
	 * count, and its removal list is every object exactly once, children
	 * before parents.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-primary-school-set-loads-and-removes-cleanly
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-set-is-offered-with-its-true-size-primary-school-set-loads-and-removes-cleanly
	 * @spec   openspec/specs/example-sets/spec.md#scenario-removal-covers-every-object-once-primary-school-set-loads-and-removes-cleanly
	 */
	public function testTheServiceOffersAndRemovesExactlyThisSet(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$demo = $this->createMock(DemoDataService::class);
		$demo->method('listChoices')->willReturn([]);
		$service = new SeedProfileService(
			sources: new ExampleSetSources(
				appManager: $appManager,
				demoData: $demo,
				loadedSets: $this->createMock(type: \OCA\Learniq\Service\LoadedExampleSets::class),
				files: $this->createMock(type: \OCA\Learniq\Service\ExampleSetFiles::class)
			),
			preparation: new ExampleSetPreparation(
				sharedCodes: $this->createMock(\OCA\Learniq\Service\SharedCodeFilter::class),
				dates: $this->createMock(\OCA\Learniq\Service\ExampleSetDates::class),
				organisation: $this->createMock(\OCA\Learniq\Service\ExampleSetOrganisation::class),
				examplePortals: $this->createMock(\OCA\Learniq\Portal\ExamplePortalProvisioner::class)
			),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$offered = array_values(array_filter($service->listChoices(), static fn (array $c): bool => $c['id'] === 'po'))[0];
		self::of('school');
		$all = [];
		foreach (array_keys((array)self::$objects) as $schema) {
			$all = array_merge($all, self::of($schema));
		}

		self::assertSame(count($all), $offered['objectCount']);

		$uuids = $service->uuidsFor('po');
		self::assertCount(count($all), array_unique($uuids));
		self::assertSame(end($all)['uuid'], $uuids[0], 'the last-loaded object is removed first');
		self::assertSame(self::of('school')[0]['uuid'], end($uuids), 'the school is removed last');
	}//end testTheServiceOffersAndRemovesExactlyThisSet()

	/**
	 * The file is what the generator produces, so nobody edits the JSON by
	 * hand and the rules in scripts/example-sets/po.py stay the truth.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-file-is-reproducible
	 * @spec   openspec/specs/example-sets/spec.md#scenario-the-file-is-reproducible-primary-school-set-loads-and-removes-cleanly
	 */
	public function testTheFileIsWhatTheGeneratorProduces(): void {
		$python = trim((string)shell_exec('command -v python3 2>/dev/null'));
		if ($python === '') {
			self::markTestSkipped('python3 is not available here; run python3 scripts/example-sets/po.py --check by hand.');
		}

		$script = dirname(__DIR__, 3) . '/scripts/example-sets/po.py';
		exec(escapeshellarg($python) . ' ' . escapeshellarg($script) . ' --check 2>&1', $output, $exitCode);

		self::assertSame(0, $exitCode, implode("\n", $output));
	}//end testTheFileIsWhatTheGeneratorProduces()

	/**
	 * The promoted seed rows live in the set, found by name, and the register
	 * no longer carries them: OpenRegister never read `x-openregister-seed`,
	 * so the rows only ever became reachable by moving.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-register-no-longer-carries-dark-primary-school-seeds
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-curated-seed-lives-on-in-the-set
	 */
	public function testThePromotedSeedMovedOutOfTheRegister(): void {
		self::assertContains('Basisschool De Wilgenboom', array_column(self::of('school'), 'name'));
		self::assertContains('Dependance Noorderpark', array_column(self::of('vestiging'), 'name'));
		self::assertContains('technisch lezen', array_column(self::of('group-plan'), 'subject'));

		// Scenario "The curated seed lives on in the set": Groep 5/6 with its
		// duo split, Groep 7 with its notes, and Herfstvakantie.
		$cohorts = array_column(self::of('cohort'), null, 'name');
		self::assertSame(['primary', 'duo-partner'], array_column($cohorts['Groep 5/6']['teacherAssignments'], 'role'));
		self::assertNotEmpty($cohorts['Groep 7']['notes']);
		$holidays = array_merge(...array_map(static fn (array $period): array => ($period['holidays'] ?? []), self::of('report-period')));
		self::assertContains('Herfstvakantie', array_column($holidays, 'name'));

		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json'), true);
		$promoted = [
			'School', 'Vestiging', 'Cohort', 'Enrolment', 'ReportPeriod',
			'GroupPlan', 'GroupPlanSubgroup', 'GroupPlanEvaluation', 'Staff', 'SubjectTeacherAssignment',
		];
		foreach ($promoted as $schema) {
			self::assertSame([], ($register['components']['schemas'][$schema]['x-openregister-seed'] ?? []), $schema . ' still carries seed rows');
		}
	}//end testThePromotedSeedMovedOutOfTheRegister()

	/**
	 * The designed portal's story is in the data: the Hulstkamp family on
	 * Monday 5 October 2026, with the numbers the boards show.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md#requirement-each-example-set-is-the-school-its-portal-was-designed-for
	 * @spec   openspec/specs/example-sets/spec.md#scenario-the-po-set-holds-the-hulstkamp-familys-autumn
	 */
	public function testTheWilgenboomStoryIsInTheData(): void {
		self::assertSame('Basisschool De Wilgenboom', self::of('school')[0]['name']);
		self::assertSame(['Zuiddrecht'], array_values(array_unique(array_column(self::of('vestiging'), 'city'))));

		$profiles = self::of('learner-profile');
		$find     = static function (string $given) use ($profiles): array {
			$hits = array_values(array_filter($profiles, static fn (array $p): bool => $p['givenName'] === $given && $p['familyName'] === 'Hulstkamp'));
			self::assertCount(1, $hits, $given . ' Hulstkamp exists once');
			return $hits[0];
		};
		$fatima  = $find('Fatima');
		$vera    = $find('Vera');
		$sami    = $find('Sami');
		$cohorts = self::by(self::of('cohort'), 'uuid');
		$groupOf = [];
		foreach (self::of('enrolment') as $enrolment) {
			$groupOf[$enrolment['learnerRef']] = $cohorts[$enrolment['cohortId']];
		}

		self::assertSame('Groep 7', $groupOf[$vera['uuid']]['name']);
		self::assertSame(['po-leerkracht-09'], $groupOf[$vera['uuid']]['teacherIds']);
		self::assertSame('Groep 4', $groupOf[$sami['uuid']]['name']);
		self::assertSame(['po-leerkracht-07'], $groupOf[$sami['uuid']]['teacherIds']);
		self::assertContains($fatima['uuid'], $sami['guardianRefs']);

		// Today's report: Sami, buikgriep, not decided yet; the teacher marked him at 8.12.
		$today = array_values(array_filter(self::of('excuse-request'), static fn (array $e): bool => $e['learnerRef'] === $sami['uuid'] && $e['dateFrom'] === '2026-10-05'));
		self::assertCount(1, $today);
		self::assertSame('Sami heeft buikgriep', $today[0]['reason']);
		self::assertSame('submitted', $today[0]['lifecycle']);
		self::assertSame($fatima['uuid'], $today[0]['submittedByRef']);
		// Seen by juf Esra at 8.12, before anyone decided (absence-reports-seen-and-ended T6).
		self::assertSame('po-leerkracht-07', $today[0]['seenBy']);
		self::assertSame('2026-10-05T08:12:00+02:00', $today[0]['seenAt']);
		$marks = array_values(array_filter(self::of('attendance-record'), static fn (array $m): bool => $m['excuseRequestId'] === $today[0]['uuid']));
		self::assertCount(1, $marks);
		self::assertSame('2026-10-05T08:12:00+02:00', $marks[0]['markedAt']);

		// The figures for 2026-2027 on the board: Vera 1 day and late once for 10 minutes, Sami 2 days.
		$summaries = [];
		foreach (self::of('attendance-summary') as $summary) {
			if ($summary['schoolYear'] === '2026-2027') {
				$summaries[$summary['learnerRef']] = $summary;
			}
		}

		self::assertSame([1, 1, 10], [$summaries[$vera['uuid']]['absentDays'], $summaries[$vera['uuid']]['lateCount'], $summaries[$vera['uuid']]['lateMinutes']]);
		self::assertSame([2, 0], [$summaries[$sami['uuid']]['absentDays'], $summaries[$sami['uuid']]['lateCount']]);

		// Vera's parent-evening time: Thursday 29 October, 18.00 to 18.10, confirmed by the teacher.
		$booked = array_values(array_filter(self::of('conference-slot'), static fn (array $s): bool => ($s['learnerRef'] ?? null) === $vera['uuid']));
		self::assertCount(1, $booked);
		self::assertSame('2026-10-29T18:00:00+01:00', $booked[0]['startsAt']);
		self::assertSame('2026-10-29T18:10:00+01:00', $booked[0]['endsAt']);
		self::assertSame('acknowledged', $booked[0]['lifecycle']);

		// Groep 4's round closes on Friday 16 October; Sami is invited and has no time yet.
		$round4 = array_values(array_filter(self::of('conference-round'), static fn (array $r): bool => $r['name'] === 'Oudergesprekken groep 4, oktober 2026'));
		self::assertCount(1, $round4);
		self::assertSame('2026-10-16T17:00:00+02:00', $round4[0]['bookingClosesAt']);
		self::assertContains($sami['uuid'], $round4[0]['invitedLearnerRefs']);

		// The calendar of October 2026.
		$events = [];
		foreach (self::of('school-event') as $event) {
			$events[$event['title']] = substr($event['startsAt'], 0, 10);
		}

		self::assertSame('2026-10-07', $events['Schoolfotograaf']);
		self::assertSame('2026-10-07', $events['Naar de kinderboerderij']);
		self::assertSame('2026-10-09', $events['Studiedag']);
		self::assertSame('2026-10-29', $events['Ouderavond']);

		// Vera's last report, June 2026, with the grades on the board.
		$cards = array_values(array_filter(self::of('report-card'), static fn (array $c): bool => $c['learnerRef'] === $vera['uuid'] && $c['periodName'] === 'Rapport 2'));
		self::assertCount(1, $cards);
		self::assertSame([7.9, 8.3, 7.9, 7.7, 7.7, 8.2], array_column($cards[0]['subjectGrades'], 'periodAverage'));
	}//end testTheWilgenboomStoryIsInTheData()

	/**
	 * Groep 7's permission slips: the trip to the Openluchtmuseum open with
	 * nobody answered, so Vera's guardian can answer, and the sports day
	 * closed with every pupil but four answered by a guardian of their own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-permission-slips/tasks.md
	 */
	public function testGroupSevenHasAnOpenAndAClosedPermissionSlip(): void {
		$cohorts  = self::by(self::of('cohort'), 'uuid');
		$requests = self::by(self::of('permission-request'), 'title');
		self::assertSame(['Schoolreisje naar het Openluchtmuseum', 'Sportdag op het sportpark'], array_keys($requests));

		$trip   = $requests['Schoolreisje naar het Openluchtmuseum'];
		$sports = $requests['Sportdag op het sportpark'];
		self::assertSame('Groep 7', $cohorts[$trip['cohortId']]['name']);
		self::assertSame(['open', '2026-10-22', '2026-10-16T17:00:00+02:00', true], [$trip['lifecycle'], $trip['happensOn'], $trip['respondBy'], $trip['treatSilenceAsRefusal']]);
		self::assertSame('closed', $sports['lifecycle']);
		self::assertSame($trip['learnerRefs'], $sports['learnerRefs']);

		$profiles = self::by(self::of('learner-profile'), 'uuid');
		$vera     = array_values(array_filter($profiles, static fn (array $p): bool => $p['givenName'] === 'Vera' && $p['familyName'] === 'Hulstkamp'))[0];
		self::assertContains($vera['uuid'], $trip['learnerRefs']);

		$byRequest = [];
		foreach (self::of('permission-response') as $response) {
			$byRequest[$response['permissionRequestId']][] = $response;
			self::assertContains($response['learnerRef'], $sports['learnerRefs']);
			self::assertContains($response['answeredByRef'], $profiles[$response['learnerRef']]['guardianRefs']);
		}

		self::assertArrayNotHasKey($trip['uuid'], $byRequest);
		self::assertCount(count($sports['learnerRefs']) - 4, $byRequest[$sports['uuid']]);
		self::assertCount(count(array_unique(array_column($byRequest[$sports['uuid']], 'learnerRef'))), $byRequest[$sports['uuid']]);
		self::assertContains('no', array_column($byRequest[$sports['uuid']], 'answer'));
	}//end testGroupSevenHasAnOpenAndAClosedPermissionSlip()

	/**
	 * De Wilgenboom's school guide and year calendar are published for guardians
	 * and carry a PDF, as do Vera's and Sami's published report cards; the draft
	 * newsletter carries none (guardian-reports-and-documents T6).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-load-attaches-the-report-pdfs-and-the-school-guide
	 */
	public function testThePapersAndReportsCarryTheirFiles(): void {
		$path  = dirname(path: __DIR__, levels: 3) . '/lib/Settings/profiles/po.json';
		$set   = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
		$files = self::by(rows: $set['x-example-files'], field: 'uuid');

		$school = self::of(schema: 'school')[0];
		$papers = self::by(rows: self::of(schema: 'school-document'), field: 'title');
		foreach (['Schoolgids 2026-2027', 'Jaarkalender 2026-2027'] as $title) {
			self::assertSame(expected: $school['uuid'], actual: $papers[$title]['schoolId']);
			self::assertSame(expected: ['guardians', 'published'], actual: [$papers[$title]['audience'], $papers[$title]['lifecycle']]);
			self::assertSame(expected: $title . '.pdf', actual: $files[$papers[$title]['uuid']]['fileName']);
			self::assertSame(expected: 'school-document', actual: $files[$papers[$title]['uuid']]['schema']);
		}

		self::assertSame(expected: 'draft', actual: $papers['Nieuwsbrief oktober (concept)']['lifecycle']);
		self::assertArrayNotHasKey(key: $papers['Nieuwsbrief oktober (concept)']['uuid'], array: $files);

		$profiles = self::by(rows: self::of(schema: 'learner-profile'), field: 'uuid');
		$filed    = [];
		foreach (self::of(schema: 'report-card') as $card) {
			if (isset($files[$card['uuid']]) === false) {
				continue;
			}

			$child = $profiles[$card['learnerRef']];
			self::assertSame(expected: 'published-to-parents', actual: $card['lifecycle']);
			self::assertSame(expected: 'report-card', actual: $files[$card['uuid']]['schema']);
			self::assertContains(needle: $card['mentorComment'], haystack: $files[$card['uuid']]['lines']);
			$filed[] = $child['givenName'] . ': ' . $files[$card['uuid']]['fileName'];
		}

		sort(array: $filed);
		self::assertSame(
			expected: [
				'Sami: Rapport 1, februari 2026.pdf',
				'Sami: Rapport 2, juli 2026.pdf',
				'Vera: Rapport 1, februari 2026.pdf',
				'Vera: Rapport 2, juli 2026.pdf',
			],
			actual: $filed
		);
	}//end testThePapersAndReportsCarryTheirFiles()
}//end class
