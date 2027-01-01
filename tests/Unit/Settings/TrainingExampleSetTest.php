<?php

/**
 * The training institute example set keeps its promises.
 *
 * ExampleSetDescriptorContractTest proves the file loads (shape, uuids,
 * references, schema validity). This test proves the story is consistent: a
 * mark sits on a session of an edition the participant is enrolled in and is
 * made by the trainer who taught it, no trainer or room is in two places at
 * once, a certificate only follows an edition attended in full and a passed
 * knowledge test, the evaluations add up to the quality scores, the waiting
 * list and the intake agree with the enrolments, and the removal list covers
 * every object once.
 *
 * Rows are found by name, slug or uuid, and counts are floors.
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

use DateTimeImmutable;
use OCA\Learniq\Service\ExamRegistration\ExamRegistrationDates;
use OCA\Learniq\Service\ExamRegistration\ExamRegistrationLines;
use OCA\Learniq\Service\ExampleSetPreparation;
use OCA\Learniq\Service\ExampleSetSources;
use OCA\Learniq\Service\DemoDataService;
use OCA\Learniq\Service\QtiChoiceOrderResolver;
use OCA\Learniq\Service\SeedProfileService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Content and consistency of lib/Settings/profiles/training.json.
 */
class TrainingExampleSetTest extends TestCase {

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
			$set = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/profiles/training.json'), true);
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
	 * One object of a schema, found by its name.
	 *
	 * @param string $schema The schema slug.
	 * @param string $name   The value of the `name` field.
	 *
	 * @return array<string, mixed>
	 */
	private static function named(string $schema, string $name): array {
		$found = array_values(array_filter(self::of($schema), static fn (array $row): bool => ($row['name'] ?? null) === $name));
		self::assertNotEmpty($found, $schema . ' "' . $name . '" is in the set');

		return $found[0];
	}//end named()

	/**
	 * The participants: every profile whose only role is learner.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function participants(): array {
		return array_values(array_filter(self::of('learner-profile'), static fn (array $p): bool => $p['roles'] === ['learner']));
	}//end participants()

	/**
	 * The first session start of each cohort, cancelled sessions excluded.
	 *
	 * @return array<string, string> Cohort uuid => ISO start.
	 */
	private static function cohortStarts(): array {
		$starts = [];
		foreach (self::of('session') as $session) {
			if ($session['lifecycle'] === 'cancelled') {
				continue;
			}

			$cohort = $session['cohortId'];
			if (isset($starts[$cohort]) === false || $session['startsAt'] < $starts[$cohort]) {
				$starts[$cohort] = $session['startsAt'];
			}
		}

		return $starts;
	}//end cohortStarts()

	/**
	 * One institute with one location, a published catalogue with prices,
	 * about 150 adult participants from several client companies, each
	 * enrolled in an edition of a course, and trainers on the staff.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-training-institute-set-is-one-consistent-institute
	 */
	public function testTheInstituteHasItsPromisedShape(): void {
		self::assertCount(1, self::of('school'));
		self::assertMatchesRegularExpression('/^[0-9]{2}[A-Za-z0-9][0-9]$/', self::of('school')[0]['brin'], 'the code ends in a digit, which DUO never assigns');
		self::assertCount(1, self::of('vestiging'));
		self::assertGreaterThanOrEqual(5, count(self::of('room')));

		$courses   = self::by(self::of('course'), 'uuid');
		$published = array_filter($courses, static fn (array $c): bool => $c['lifecycle'] === 'published');
		self::assertGreaterThanOrEqual(12, count($published));
		$priced = 0;
		foreach (self::of('fee-item') as $fee) {
			if (($fee['linkedCourseId'] ?? null) !== null) {
				self::assertSame('published', $courses[$fee['linkedCourseId']]['lifecycle'], $fee['slug'] . ' prices a published course');
				$priced++;
			}
		}

		self::assertGreaterThanOrEqual(12, $priced);

		$participants = self::participants();
		self::assertGreaterThanOrEqual(130, count($participants));
		self::assertLessThanOrEqual(170, count($participants));
		$enrolments = [];
		foreach (self::of('enrolment') as $enrolment) {
			self::assertNotEmpty($enrolment['cohortId'], $enrolment['slug'] . ' sits in an edition');
			self::assertArrayHasKey($enrolment['courseId'], $courses);
			$enrolments[$enrolment['learnerId']] = true;
		}

		$companies = [];
		foreach ($participants as $participant) {
			self::assertArrayHasKey($participant['ncUserId'], $enrolments, $participant['ncUserId'] . ' is enrolled');
			self::assertSame([], $participant['guardianRefs'], 'participants are adults without guardians');
			self::assertSame([], $participant['parentIds']);
			self::assertArrayNotHasKey('bsnEncrypted', $participant);
			self::assertArrayNotHasKey('eckId', $participant);
			if ($participant['department'] !== 'Particulier') {
				$companies[explode('/', $participant['department'])[0]] = true;
			}
		}

		self::assertGreaterThanOrEqual(5, count($companies), 'participants come from several client companies');
		self::assertSame([], array_filter(self::of('learner-profile'), static fn (array $p): bool => in_array('parent', $p['roles'], true)));

		$trainers = array_filter(self::of('staff'), static fn (array $s): bool => in_array('teacher', $s['roles'], true));
		self::assertGreaterThanOrEqual(6, count($trainers));
	}//end testTheInstituteHasItsPromisedShape()

	/**
	 * Every mark sits on a held session of an edition the participant is
	 * enrolled in for that course, and is made by the trainer who taught it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-training-institute-set-is-one-consistent-institute
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-mark-belongs-to-an-enrolled-participant-and-the-trainer-on-duty
	 */
	public function testEveryMarkBelongsToAnEnrolledParticipantAndTheTrainerOnDuty(): void {
		$sessions = self::by(self::of('session'), 'uuid');
		$teacher  = [];
		foreach (self::of('subjectteacherassignment') as $assignment) {
			$teacher[$assignment['cohortId'] . '|' . $assignment['courseId']] = $assignment['teacherId'];
		}

		$enrolled = [];
		foreach (self::of('enrolment') as $enrolment) {
			$enrolled[$enrolment['learnerId'] . '|' . $enrolment['cohortId'] . '|' . $enrolment['courseId']] = true;
		}

		self::assertGreaterThan(1000, count(self::of('attendance-record')));
		foreach (self::of('attendance-record') as $mark) {
			$session = $sessions[$mark['sessionId']];
			self::assertSame('completed', $session['lifecycle'], $mark['slug'] . ' sits on a session that was held');
			self::assertSame($session['cohortId'], $mark['cohortId'], $mark['slug']);
			self::assertArrayHasKey($mark['learnerId'] . '|' . $session['cohortId'] . '|' . $session['courseId'], $enrolled, $mark['slug'] . ' is for an enrolled participant');
			$onDuty = ($session['substituteTeacherId'] ?? $teacher[$session['cohortId'] . '|' . $session['courseId']]);
			self::assertSame($onDuty, $mark['markedBy'], $mark['slug'] . ' is marked by the trainer on duty');
			if ($mark['status'] === 'absent-excused') {
				self::assertNotNull($mark['excuseRequestId'], $mark['slug'] . ' names the excuse it rests on');
			}
		}
	}//end testEveryMarkBelongsToAnEnrolledParticipantAndTheTrainerOnDuty()

	/**
	 * No trainer and no room is booked twice at the same time, every session
	 * falls on a weekday of the school year, and a cancelled session carries
	 * its reason and no marks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-training-institute-set-is-one-consistent-institute
	 * @spec openspec/specs/example-sets/spec.md#scenario-nobody-is-in-two-places-at-once
	 */
	public function testNoTrainerOrRoomIsInTwoPlacesAtOnce(): void {
		$teacher = [];
		foreach (self::of('subjectteacherassignment') as $assignment) {
			$teacher[$assignment['cohortId'] . '|' . $assignment['courseId']] = $assignment['teacherId'];
		}

		$cohorts   = self::by(self::of('cohort'), 'uuid');
		$booked    = [];
		$cancelled = [];
		foreach (self::of('session') as $session) {
			$start = new DateTimeImmutable($session['startsAt']);
			self::assertLessThan(6, (int)$start->format('N'), $session['title'] . ' is on a weekday');
			// The 2025-2026 year, and the autumn 2026 story of the portal designs on top of it.
			$story = ($cohorts[$session['cohortId']]['academicYear'] === '2026-2027');
			self::assertGreaterThanOrEqual($story === true ? '2026-09-01' : '2025-08-18', $start->format('Y-m-d'), $session['title']);
			self::assertLessThanOrEqual($story === true ? '2026-11-30' : '2026-07-10', $start->format('Y-m-d'), $session['title']);
			if ($session['lifecycle'] === 'cancelled') {
				self::assertNotEmpty($session['changeReasonKind'], $session['title'] . ' says why it was cancelled');
				$cancelled[$session['uuid']] = true;
				continue;
			}

			$trainer = ($session['substituteTeacherId'] ?? $teacher[$session['cohortId'] . '|' . $session['courseId']]);
			foreach (['trainer ' . $trainer, 'room ' . $session['roomId']] as $resource) {
				$key = $resource . '@' . $session['startsAt'];
				self::assertArrayNotHasKey($key, $booked, $session['title'] . ' double-books ' . $resource . ' with ' . ($booked[$key] ?? ''));
				$booked[$key] = $session['title'];
			}
		}

		self::assertNotEmpty($cancelled, 'the storm story cancels a session');
		foreach (self::of('attendance-record') as $mark) {
			self::assertArrayNotHasKey($mark['sessionId'], $cancelled, $mark['slug'] . ' is not on a cancelled session');
		}
	}//end testNoTrainerOrRoomIsInTwoPlacesAtOnce()

	/**
	 * A certificate follows only a completed enrolment; a regulated course is
	 * completed only when every session was attended; a tested course only
	 * after a passed attempt; withdrawn and failed enrolments get nothing; a
	 * completed regulated course carries a signed attestation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-certificates-evaluations-and-waiting-lists-agree-with-what-happened
	 * @spec openspec/specs/example-sets/spec.md#scenario-no-certificate-without-the-full-edition-and-a-passed-test
	 */
	public function testCertificatesFollowAttendanceAndTests(): void {
		$enrolments = self::by(self::of('enrolment'), 'uuid');
		$courses    = self::by(self::of('course'), 'uuid');
		$awarded    = [];
		foreach (self::of('credential') as $credential) {
			if ($credential['source'] !== 'auto') {
				continue;
			}

			$enrolment = $enrolments[$credential['enrolmentId']];
			self::assertSame('completed', $enrolment['lifecycle'], $credential['slug'] . ' follows a completed enrolment');
			self::assertSame($enrolment['courseId'], $credential['courseId']);
			self::assertSame($enrolment['learnerRef'], $credential['learnerId']);
			$awarded[$enrolment['uuid']] = true;
		}

		$absent = [];
		foreach (self::of('attendance-record') as $mark) {
			if (str_starts_with($mark['status'], 'absent') === true) {
				$absent[$mark['learnerId'] . '|' . $mark['cohortId']] = true;
			}
		}

		$exams = [];
		foreach (self::of('exam') as $exam) {
			$exams[$exam['cohortId'] . '|' . $exam['courseId']] = $exam;
		}

		$scores = [];
		foreach (self::of('assessment-result') as $result) {
			$scores[$result['assessmentId'] . '|' . $result['learnerId']][] = array_sum(array_column($result['responses'], 'autoScore'));
		}

		$attested = [];
		foreach (self::of('attestation') as $attestation) {
			self::assertSame('signed', $attestation['lifecycle']);
			$attested[$attestation['learnerId'] . '|' . $attestation['courseId']] = true;
		}

		self::assertGreaterThan(300, count($awarded));
		foreach ($enrolments as $uuid => $enrolment) {
			$regulated = (($courses[$enrolment['courseId']]['regulationSlug'] ?? null) !== null);
			$exam      = ($exams[$enrolment['cohortId'] . '|' . $enrolment['courseId']] ?? null);
			$tried     = ($exam === null ? [] : ($scores[$exam['uuid'] . '|' . $enrolment['learnerId']] ?? []));
			if (in_array($enrolment['lifecycle'], ['pending', 'active'], true) === true) {
				// An enrolment of the autumn 2026 story that is still running has earned nothing yet.
				self::assertArrayNotHasKey($uuid, $awarded, $enrolment['slug'] . ' earned nothing yet');
				continue;
			}

			if ($enrolment['lifecycle'] !== 'completed') {
				self::assertArrayNotHasKey($uuid, $awarded, $enrolment['slug'] . ' earned no certificate');
				self::assertNotEmpty($enrolment['reason'], $enrolment['slug'] . ' says why');
				if ($enrolment['lifecycle'] === 'failed') {
					self::assertNotEmpty($tried);
					self::assertLessThan($exam['passMark'], max($tried), $enrolment['slug'] . ' failed every attempt');
				}

				continue;
			}

			self::assertArrayHasKey($uuid, $awarded, $enrolment['slug'] . ' earned its certificate or badge');
			if ($regulated === true) {
				self::assertArrayNotHasKey($enrolment['learnerId'] . '|' . $enrolment['cohortId'], $absent, $enrolment['slug'] . ' attended every session');
				self::assertArrayHasKey($enrolment['learnerId'] . '|' . $enrolment['courseId'], $attested, $enrolment['slug'] . ' is attested');
			}

			if ($exam !== null) {
				self::assertGreaterThanOrEqual($exam['passMark'], max($tried), $enrolment['slug'] . ' passed the knowledge test');
				self::assertLessThanOrEqual($exam['maxAttempts'], count($tried));
			}
		}//end foreach
	}//end testCertificatesFollowAttendanceAndTests()

	/**
	 * A participant who missed an edition is rebooked into a later edition
	 * of the same course, and last year's migrated certificates expired
	 * before the renewal edition they led to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-certificates-evaluations-and-waiting-lists-agree-with-what-happened
	 */
	public function testRebookingsAndRenewalsCloseTheLoop(): void {
		$starts     = self::cohortStarts();
		$enrolments = self::by(self::of('enrolment'), 'uuid');
		$rebooked   = 0;
		foreach ($enrolments as $enrolment) {
			if ($enrolment['lifecycle'] !== 'withdrawn' || str_contains((string)$enrolment['reason'], 'omgeboekt') === false) {
				continue;
			}

			$later = array_filter(
				$enrolments,
				static fn (array $e): bool => $e['learnerId'] === $enrolment['learnerId'] && $e['courseId'] === $enrolment['courseId']
					&& $starts[$e['cohortId']] > $starts[$enrolment['cohortId']]
			);
			self::assertNotEmpty($later, $enrolment['slug'] . ' has its later edition');
			$rebooked++;
		}

		self::assertGreaterThan(0, $rebooked, 'the set shows at least one rebooking');

		$renewals = 0;
		foreach (self::of('credential') as $credential) {
			if ($credential['source'] !== 'migrated') {
				continue;
			}

			self::assertSame('expired', $credential['lifecycle']);
			$renewal = $enrolments[$credential['renewalEnrolmentId']];
			self::assertSame('credential-renewal', $renewal['source']);
			self::assertSame($credential['learnerId'], $renewal['learnerRef']);
			self::assertLessThan(new DateTimeImmutable($starts[$renewal['cohortId']]), new DateTimeImmutable($credential['expiresAt']), $credential['slug'] . ' expired before its renewal edition');
			$renewals++;
		}

		self::assertGreaterThanOrEqual(30, $renewals);
	}//end testRebookingsAndRenewalsCloseTheLoop()

	/**
	 * The leadership programme fills each start up to its capacity from
	 * converted applications, keeps a waiting list, and every conversion
	 * points at the participant and the enrolments it created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-certificates-evaluations-and-waiting-lists-agree-with-what-happened
	 */
	public function testTheWaitingListAndTheIntakeAgreeWithTheEnrolments(): void {
		$profiles   = self::by(self::of('learner-profile'), 'uuid');
		$enrolments = self::by(self::of('enrolment'), 'uuid');
		$rounds     = self::by(self::of('admissions-round'), 'uuid');
		$placed     = [];
		$waiting    = 0;
		foreach (self::of('admission') as $application) {
			if ($application['lifecycle'] === 'waitlisted') {
				self::assertSame('waitlisted', $application['decisionType']);
				$waiting++;
			}

			if ($application['lifecycle'] !== 'converted') {
				continue;
			}

			$placed[$application['admissionsRoundId']] = (($placed[$application['admissionsRoundId']] ?? 0) + 1);
			$profile = $profiles[$application['convertedLearnerProfileId']];
			self::assertSame($profile['givenName'], $application['applicantGivenName']);
			self::assertNotEmpty($application['convertedEnrolmentIds']);
			foreach ($application['convertedEnrolmentIds'] as $uuid) {
				self::assertSame('admission', $enrolments[$uuid]['source']);
				self::assertSame($profile['uuid'], $enrolments[$uuid]['learnerRef']);
			}
		}

		self::assertGreaterThanOrEqual(3, $waiting, 'the programme keeps a waiting list');
		self::assertNotEmpty($placed);
		foreach ($placed as $round => $count) {
			self::assertLessThanOrEqual($rounds[$round]['capacity'], $count, $rounds[$round]['name'] . ' stays within capacity');
		}

		self::assertSame('open', self::named('admissions-round', 'Leergang Leidinggeven, start september 2026')['lifecycle']);
	}//end testTheWaitingListAndTheIntakeAgreeWithTheEnrolments()

	/**
	 * Responses match the invitations that say they responded, the quality
	 * scores count exactly those, and a course with an improvement action
	 * scores higher in the quarter the action targeted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-certificates-evaluations-and-waiting-lists-agree-with-what-happened
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-quality-score-counts-the-evaluations
	 * @spec   openspec/specs/example-sets/spec.md#scenario-an-improvement-action-shows-in-the-next-quarter
	 */
	public function testEvaluationsAddUpToTheQualityScores(): void {
		$responded = [];
		$invited   = [];
		foreach (self::of('evaluation-invitation') as $invitation) {
			$scope           = $invitation['courseId'] . '|' . $invitation['period'];
			$invited[$scope] = (($invited[$scope] ?? 0) + 1);
			if ($invitation['hasResponded'] === true) {
				$key             = $invitation['campaignId'] . '|' . $invitation['courseId'] . '|' . $invitation['cohortId'];
				$responded[$key] = (($responded[$key] ?? 0) + 1);
			}
		}

		$answered = [];
		$overall  = [];
		foreach (self::of('course-evaluation-response') as $response) {
			$key            = $response['campaignId'] . '|' . $response['courseId'] . '|' . $response['cohortId'];
			$answered[$key] = (($answered[$key] ?? 0) + 1);
			$overall[$response['courseId'] . '|' . $response['period']][] = $response['overallScore'];
			self::assertArrayNotHasKey('learnerId', $response, 'a response names nobody');
		}

		ksort($responded);
		ksort($answered);
		self::assertSame($responded, $answered);

		$quality = [];
		foreach (self::of('course-quality-score') as $score) {
			$scope = $score['courseId'] . '|' . $score['period'];
			self::assertSame($invited[$scope], $score['invitationCount'], $score['slug']);
			self::assertSame(count($overall[$scope] ?? []), $score['responseCount'], $score['slug']);
			if ($score['responseCount'] > 0) {
				self::assertEqualsWithDelta(array_sum($overall[$scope]) / count($overall[$scope]), $score['averageOverallScore'], 0.01, $score['slug']);
			}

			$quality[$scope] = $score;
		}

		$campaigns = self::by(self::of('evaluation-campaign'), 'uuid');
		self::assertGreaterThanOrEqual(2, count(self::of('improvement-action')));
		foreach (self::of('improvement-action') as $action) {
			$period = $campaigns[$action['campaignId']]['period'];
			self::assertArrayHasKey($action['courseId'] . '|' . $period, $quality, $action['slug'] . ' answers a measured score');
		}

		foreach (['Werken met spreadsheets, gevorderd', 'Heftruckchauffeur'] as $name) {
			$course = self::named('course', $name)['uuid'];
			self::assertGreaterThan(
				$quality[$course . '|Kwartaal 1']['averageOverallScore'],
				$quality[$course . '|Kwartaal 2']['averageOverallScore'],
				$name . ' scores higher after its improvement action'
			);
		}
	}//end testEvaluationsAddUpToTheQualityScores()

	/**
	 * The package imports and the export round trips report every resource,
	 * and their counts match their entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-certificates-evaluations-and-waiting-lists-agree-with-what-happened
	 */
	public function testPackageReportsAccountForEveryResource(): void {
		$courses   = self::by(self::of('course'), 'uuid');
		$lessons   = self::by(self::of('lesson'), 'uuid');
		$formats   = [];
		$roundTrip = 0;
		foreach (self::of('course-package-import-report') as $report) {
			$outcomes = array_count_values(array_column($report['entries'], 'outcome'));
			self::assertSame($report['resourcesTotal'], count($report['entries']), $report['slug']);
			self::assertSame($report['resourcesImported'], ($outcomes['imported'] ?? 0), $report['slug']);
			self::assertSame($report['resourcesDegraded'], ($outcomes['degraded'] ?? 0), $report['slug']);
			self::assertSame($report['resourcesDropped'], ($outcomes['dropped'] ?? 0), $report['slug']);
			self::assertSame(($report['resourcesDegraded'] + $report['resourcesDropped']) === 0 ? 'succeeded' : 'partial', $report['lifecycle']);
			foreach ($report['entries'] as $entry) {
				if ($entry['targetType'] === 'lesson') {
					self::assertSame($report['courseId'], $lessons[$entry['targetId']]['courseId'], $report['slug'] . ' points at lessons of its own course');
				}
			}

			$formats[$report['sourceFormat']] = true;
			if ($report['sourceFormat'] === 'scholiq-json') {
				self::assertSame('draft', $courses[$report['courseId']]['lifecycle'], 'an export read back in becomes next year\'s draft');
				$roundTrip++;
			}
		}

		self::assertArrayHasKey('common-cartridge-1.3', $formats);
		self::assertArrayHasKey('moodle-backup', $formats);
		self::assertGreaterThanOrEqual(1, $roundTrip);
	}//end testPackageReportsAccountForEveryResource()

	/**
	 * Loads and removes cleanly: the service offers the set with its true
	 * count, and its removal list is every object exactly once, children
	 * before parents.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-training-institute-set-loads-and-removes-cleanly
	 * @spec   openspec/specs/example-sets/spec.md#scenario-the-set-is-offered-with-its-true-size-training-institute-set-loads-and-removes-cleanly
	 * @spec   openspec/specs/example-sets/spec.md#scenario-removal-covers-every-object-once-training-institute-set-loads-and-removes-cleanly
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

		$offered = array_values(array_filter($service->listChoices(), static fn (array $c): bool => $c['id'] === 'training'))[0];
		self::assertSame('Training institute', $offered['label']);
		self::of('school');
		$all = [];
		foreach (array_keys((array)self::$objects) as $schema) {
			$all = array_merge($all, self::of($schema));
		}

		self::assertSame(count($all), $offered['objectCount']);

		$uuids = $service->uuidsFor('training');
		self::assertCount(count($all), array_unique($uuids));
		self::assertSame(end($all)['uuid'], $uuids[0], 'the last-loaded object is removed first');
		self::assertSame(self::of('school')[0]['uuid'], end($uuids), 'the institute is removed last');
	}//end testTheServiceOffersAndRemovesExactlyThisSet()

	/**
	 * The file is what the generator produces, so nobody edits the JSON by
	 * hand and the rules in scripts/example-sets/training.py stay the truth.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-training-institute-set-loads-and-removes-cleanly
	 * @spec   openspec/specs/example-sets/spec.md#scenario-the-file-is-reproducible-training-institute-set-loads-and-removes-cleanly
	 */
	public function testTheFileIsWhatTheGeneratorProduces(): void {
		$python = trim((string)shell_exec('command -v python3 2>/dev/null'));
		if ($python === '') {
			self::markTestSkipped('python3 is not available here; run python3 scripts/example-sets/training.py --check by hand.');
		}

		$script = dirname(__DIR__, 3) . '/scripts/example-sets/training.py';
		exec(escapeshellarg($python) . ' ' . escapeshellarg($script) . ' --check 2>&1', $output, $exitCode);

		self::assertSame(0, $exitCode, implode("\n", $output));
	}//end testTheFileIsWhatTheGeneratorProduces()

	/**
	 * Every regulation code the set uses is a Regulation row in the set, or
	 * AVG, which the register seeds (D29). The rows are published and oblige
	 * no participant: the institute trains people for their employers.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-every-training-regulation-reference-resolves
	 */
	public function testEveryRegulationReferenceResolves(): void {
		$rows    = self::of('regulation');
		$shipped = array_column($rows, 'slug');
		self::assertNotContains('AVG', $shipped, 'the register seeds AVG; a second row would duplicate it');

		$used = [];
		foreach ((array)self::$objects as $bucket) {
			foreach ($bucket as $row) {
				if (isset($row['regulationSlug']) === true) {
					$used[$row['regulationSlug']] = true;
				}
			}
		}

		self::assertGreaterThanOrEqual(6, count($used));
		foreach (array_keys($used) as $code) {
			self::assertTrue($code === 'AVG' || in_array($code, $shipped, true), $code . ' is used but has no Regulation row');
		}

		foreach ($rows as $row) {
			self::assertSame('published', $row['lifecycle'], $row['slug']);
			self::assertSame('role-specific', $row['audienceScope'], $row['slug']);
			self::assertSame([], $row['audienceRoles'], $row['slug'] . ' obliges no participant');
		}
	}//end testEveryRegulationReferenceResolves()

	/**
	 * Every item is QTI 2.1, the dialect the app reads: the app's own choice
	 * reader finds the three options of each item, the correct answer among
	 * them, and nothing in the QTI 3.0 namespace is left.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-training-set-writes-its-items-as-qti-21
	 * @spec   openspec/specs/example-sets/spec.md#scenario-reading-a-training-item
	 */
	public function testEveryItemIsQti21TheAppCanRead(): void {
		$reader = new QtiChoiceOrderResolver();
		$items  = self::of('item');
		self::assertGreaterThanOrEqual(40, count($items));
		foreach ($items as $item) {
			self::assertStringContainsString('xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1"', $item['qtiBody'], $item['slug']);
			self::assertStringNotContainsString('imsqtiasi_v3p0', $item['qtiBody'], $item['slug']);

			$order = $reader->resolveOrder($item);
			self::assertIsArray($order, $item['slug'] . ' has choices the app can read');
			self::assertCount(3, $order, $item['slug']);
			self::assertContains($item['correctResponse']['value'], $order, $item['slug']);
		}
	}//end testEveryItemIsQti21TheAppCanRead()

	/**
	 * A learner profile found by given and family name.
	 *
	 * @param string $given  The given name.
	 * @param string $family The family name.
	 *
	 * @return array<string, mixed>
	 */
	private static function person(string $given, string $family): array {
		$found = array_values(
			array_filter(
				self::of('learner-profile'),
				static fn (array $p): bool => ($p['givenName'] ?? null) === $given && ($p['familyName'] ?? null) === $family
			)
		);
		self::assertCount(1, $found, $given . ' ' . $family . ' is in the set once');

		return $found[0];
	}//end person()

	/**
	 * The enrolments of one inschrijving of the story, by its number (volgnummer).
	 *
	 * @param int $number The NNNN of I-2026-NNNN.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function inschrijving(int $number): array {
		return array_values(array_filter(self::of('enrolment'), static fn (array $e): bool => ($e['volgnummer'] ?? null) === $number));
	}//end inschrijving()

	/**
	 * The institute is the Warmtepompacademie at Praktijkhal Zuiddrecht, and
	 * Jansen Installatietechniek BV is a client company: Linda Jansen as its
	 * contact person and four installers who report to her. Youssef's birth
	 * date is missing on purpose; Tom has a portal account.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md
	 */
	public function testTheWarmtepompacademieAndJansenInstallatietechniek(): void {
		self::assertSame('Warmtepompacademie', self::of('school')[0]['name']);
		$location = self::of('vestiging')[0];
		self::assertSame('Praktijkhal Zuiddrecht', $location['name']);
		self::assertSame('Energieweg 8', $location['street']);
		self::assertSame('Zuiddrecht', $location['city']);
		self::named('room', 'Praktijkhal');
		self::named('room', 'Lokaal 2');

		$linda = self::person(given: 'Linda', family: 'Jansen');
		self::assertSame(['manager'], $linda['roles']);
		self::assertSame('Jansen Installatietechniek BV', $linda['department']);

		$employees = array_filter(
			self::participants(),
			static fn (array $p): bool => str_starts_with((string)$p['department'], 'Jansen Installatietechniek BV/')
		);
		self::assertCount(4, $employees, 'Jansen Installatietechniek has four employees');
		foreach ([['Tom', 'Verbeek'], ['Youssef', 'El Amrani'], ['Sanne', 'Kok'], ['Daan', 'Visser']] as [$given, $family]) {
			$employee = self::person(given: $given, family: $family);
			self::assertSame($linda['ncUserId'], $employee['managerId'], $given . ' reports to Linda');
			self::assertContains($employee, $employees);
			if ($given === 'Youssef') {
				self::assertEmpty(($employee['birthDate'] ?? null), 'Youssef\'s birth date is missing on purpose');
			} else {
				self::assertNotEmpty($employee['birthDate'], $given . ' has a birth date');
			}
		}

		self::assertSame('training-deelnemer-151', self::person(given: 'Tom', family: 'Verbeek')['ncUserId'], 'Tom logs in to the participant portal');

		$staff = array_column(self::of('staff'), null, 'ncUserId');
		foreach (['training-trainer-10', 'training-trainer-11'] as $trainer) {
			self::assertContains('teacher', $staff[$trainer]['roles'], $trainer . ' is a trainer');
		}

		self::assertContains('coordinator', $staff['training-planner-01']['roles']);
		self::assertContains('administrator', $staff['training-administratie-01']['roles']);
	}//end testTheWarmtepompacademieAndJansenInstallatietechniek()

	/**
	 * The four inschrijvingen of week 41 of 2026: who, which course, which
	 * days, which state, and the trainer who teaches them, in a morning and
	 * an afternoon session per day from 08.30 to 16.30.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md
	 */
	public function testTheFourInschrijvingenOfWeek41(): void {
		$courses  = self::by(self::of('course'), 'uuid');
		$profiles = self::by(self::of('learner-profile'), 'ncUserId');
		$teacher  = [];
		foreach (self::of('subjectteacherassignment') as $assignment) {
			$teacher[$assignment['cohortId']] = $assignment['teacherId'];
		}

		$expected = [
			412 => ['F-gassen: herhaling en examen', ['Tom', 'Youssef', 'Sanne'], 'active', ['2026-10-08'], 'training-trainer-10'],
			425 => ['Warmtepompen installeren: basis', ['Daan'], 'active', ['2026-10-20', '2026-10-21'], 'training-trainer-11'],
			431 => ['Lucht-water warmtepomp: ontwerp en inbedrijfstelling', ['Tom', 'Sanne'], 'pending', ['2026-11-03', '2026-11-04', '2026-11-10'], 'training-trainer-10'],
			377 => ['Waterzijdig inregelen', ['Sanne'], 'completed', ['2026-10-01'], 'training-trainer-11'],
		];
		foreach ($expected as $number => [$course, $names, $state, $days, $trainer]) {
			$rows = self::inschrijving(number: $number);
			self::assertCount(count($names), $rows, 'I-2026-0' . $number . ' has ' . count($names) . ' participant(s)');
			$given = [];
			foreach ($rows as $row) {
				self::assertSame($course, $courses[$row['courseId']]['name'], 'I-2026-0' . $number);
				self::assertSame($state, $row['lifecycle'], 'I-2026-0' . $number);
				self::assertSame($rows[0]['cohortId'], $row['cohortId'], 'I-2026-0' . $number . ' is one edition');
				$given[] = $profiles[$row['learnerId']]['givenName'];
			}

			self::assertEqualsCanonicalizing($names, $given, 'I-2026-0' . $number);
			self::assertSame($trainer, $teacher[$rows[0]['cohortId']], 'I-2026-0' . $number . ' is taught by ' . $trainer);

			$sessions = array_values(array_filter(self::of('session'), static fn (array $s): bool => $s['cohortId'] === $rows[0]['cohortId']));
			self::assertCount(2 * count($days), $sessions, 'a morning and an afternoon per day');
			$dates = array_values(array_unique(array_map(static fn (array $s): string => substr($s['startsAt'], 0, 10), $sessions)));
			sort($dates);
			self::assertSame($days, $dates, 'I-2026-0' . $number . ' runs on its days');
			foreach ($sessions as $session) {
				self::assertSame($state === 'completed' ? 'completed' : 'scheduled', $session['lifecycle'], $session['title']);
			}
		}//end foreach

		$fgas = array_values(array_filter(self::of('session'), static fn (array $s): bool => $s['cohortId'] === self::inschrijving(number: 412)[0]['cohortId']));
		usort($fgas, static fn (array $a, array $b): int => strcmp($a['startsAt'], $b['startsAt']));
		self::assertSame('2026-10-08T08:30:00+02:00', $fgas[0]['startsAt'], 'the F-gassen day starts at 08.30');
		self::assertSame('2026-10-08T16:30:00+02:00', end($fgas)['endsAt'], 'and ends at 16.30');
	}//end testTheFourInschrijvingenOfWeek41()

	/**
	 * The certificates in the company: F-gassen categorie 1 for Tom, Youssef
	 * and Sanne until 30 November 2026, eight weeks after Monday 5 October,
	 * renewed by the herhaling on 8 October; BRL 6000-21 for Sanne until
	 * 12 March 2028; nothing for Daan. Sanne's day on 1 October earned her a
	 * proof of participation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md
	 */
	public function testTheCertificatesInTheCompany(): void {
		$courses    = self::by(self::of('course'), 'uuid');
		$enrolments = self::by(self::of('enrolment'), 'uuid');
		$held       = [];
		foreach (self::of('credential') as $credential) {
			$held[$credential['learnerUserId']][$courses[$credential['courseId']]['name'] ?? ''] = $credential;
		}

		$today = new DateTimeImmutable('2026-10-05T12:00:00+02:00');
		foreach (['Tom' => 'Verbeek', 'Youssef' => 'El Amrani', 'Sanne' => 'Kok'] as $given => $family) {
			$user = self::person(given: $given, family: $family)['ncUserId'];
			self::assertArrayHasKey('F-gassen categorie 1', ($held[$user] ?? []), $given . ' holds F-gassen categorie 1');
			$fgas = $held[$user]['F-gassen categorie 1'];
			self::assertSame('2026-11-30', substr($fgas['expiresAt'], 0, 10));
			self::assertSame('issued', $fgas['lifecycle']);
			$days = (int)$today->diff(new DateTimeImmutable($fgas['expiresAt']))->days;
			self::assertSame(8, intdiv($days, 7), $given . '\'s certificate expires in eight weeks');
			self::assertGreaterThan(30, $days, 'expiring, not yet within 30 days');
			$renewal = $enrolments[$fgas['renewalEnrolmentId']];
			self::assertSame(412, $renewal['volgnummer'], 'the herhaling of 8 October renews it');
			self::assertSame($user, $renewal['learnerId']);
		}

		$sanne = self::person(given: 'Sanne', family: 'Kok')['ncUserId'];
		self::assertSame('2028-03-12', substr($held[$sanne]['BRL 6000-21, bovengronds deel']['expiresAt'], 0, 10));
		$proof = $held[$sanne]['Waterzijdig inregelen'];
		self::assertSame('auto', $proof['source']);
		self::assertSame(377, $enrolments[$proof['enrolmentId']]['volgnummer']);

		$daan = self::person(given: 'Daan', family: 'Visser')['ncUserId'];
		self::assertArrayNotHasKey($daan, $held, 'Daan has no certificate yet');
	}//end testTheCertificatesInTheCompany()

	/**
	 * training-provider-course-days: Hybride warmtepomp on 22 October has 4 of
	 * minimum 6 and is decided by Thursday 8 October, 26 November has 9 places
	 * free, the 5 October practical day is held in a morning and an afternoon,
	 * and Tom's F-gassen day lists what to bring.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-four-of-six
	 */
	public function testTheCourseDaysOfThePlanner(): void {
		$courses = [];
		foreach (self::of('course') as $course) {
			$courses[$course['name']] = $course;
		}

		$days = [];
		foreach (self::of('cohort') as $cohort) {
			if (($cohort['minParticipants'] ?? null) !== null) {
				$days[$cohort['name']] = $cohort;
			}
		}

		$booked = [];
		foreach (self::of('course-booking') as $booking) {
			if ($booking['lifecycle'] !== 'cancelled') {
				$booked[$booking['cohortId']] = (($booked[$booking['cohortId']] ?? 0) + $booking['participantCount']);
			}
		}

		$hybride = $days['Hybride warmtepomp, 22 oktober 2026'];
		self::assertSame($courses['Hybride warmtepomp']['uuid'], $hybride['courseId']);
		self::assertSame([6, 12, '2026-10-08'], [$hybride['minParticipants'], $hybride['capacity'], $hybride['goDecisionBy']]);
		self::assertSame(4, $booked[$hybride['uuid']]);
		$next = $days['Hybride warmtepomp, 26 november 2026'];
		self::assertSame(9, ($next['capacity'] - $booked[$next['uuid']]), 'nine places free on 26 November');

		$practical = $days['Storingen zoeken aan warmtepompen, 5 oktober 2026'];
		$sessions  = array_values(array_filter(self::of('session'), static fn (array $row): bool => $row['cohortId'] === $practical['uuid']));
		self::assertCount(1, $sessions);
		self::assertSame(['morning', 'afternoon'], array_column($sessions[0]['parts'], 'key'));
		self::assertSame(9, $booked[$practical['uuid']]);

		self::assertSame(
			['Een geldig legitimatiebewijs', 'Uw huidige F-gassencertificaat', 'Werkschoenen en werkkleding'],
			$courses['F-gassen: herhaling en examen']['bringList']
		);
	}//end testTheCourseDaysOfThePlanner()

	/**
	 * The registration of the 8 October F-gassen exam reads as the administration's Today: closing on
	 * Wednesday at 12.00, two of three complete, Youssef's birth date missing and Linda told this
	 * morning. Every line is what ExamRegistrationLines writes for the seeded enrolment and profile,
	 * and the list carries no birth date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-youssefs-birth-date
	 */
	public function testTheExamRegistrationOfTheFGassenDay(): void {
		$lists = self::of(schema: 'exam-registration');
		self::assertCount(expectedCount: 1, haystack: $lists);
		$list = $lists[0];

		$profiles = array_column(self::of(schema: 'learner-profile'), null, 'uuid');
		$enrolments = array_column(self::of(schema: 'enrolment'), null, 'uuid');
		$companies = array_column(self::of(schema: 'client-organisation'), null, 'uuid');
		foreach ($list['lines'] as $line) {
			$enrolment = $enrolments[$line['enrolmentId']];
			self::assertSame(expected: $list['cohortId'], actual: $enrolment['cohortId']);
			$expected = (new ExamRegistrationLines())->line(
				enrolment: array_merge($enrolment, ['id' => $enrolment['uuid']]),
				profile: array_merge($profiles[$line['learnerRef']], ['id' => $line['learnerRef']]),
				organisation: array_merge($companies[$line['organisationRef']], ['id' => $line['organisationRef']]),
				state: [
					'required' => (new ExamRegistrationLines())->required(required: $list['requiredFields']),
					'previous' => $line,
					'now' => '2026-10-05T07:45:00+02:00'
				]
			);
			self::assertSame(expected: $expected, actual: $line, message: $line['learnerName']);
		}

		self::assertSame(
			expected: 'De aanmelding voor het examen van donderdag sluit woensdag om 12.00 uur.',
			actual: (new ExamRegistrationDates())->closingSentence(examDate: $list['examDate'], closesAt: $list['closesAt'])
		);
		self::assertSame(expected: '2 van de 3 deelnemers zijn compleet.', actual: (new ExamRegistrationLines())->summary(lines: $list['lines']));
		self::assertSame(expected: [2, 3], actual: [$list['completeCount'], $list['participantCount']]);
		$youssef = array_values(array_filter($list['lines'], static fn (array $line): bool => $line['complete'] === false));
		self::assertCount(expectedCount: 1, haystack: $youssef);
		self::assertSame(
			expected: 'Van Youssef El Amrani (Jansen Installatietechniek BV) ontbreekt de geboortedatum.',
			actual: (new ExamRegistrationLines())->missingSentence(line: $youssef[0])
		);
		self::assertSame(
			expected: 'De werkgever kreeg vanochtend bericht.',
			actual: (new ExamRegistrationDates())->notice(notifiedAt: $youssef[0]['employerNotifiedAt'], now: '2026-10-05T09:00:00+02:00')
		);
		self::assertStringNotContainsString(needle: '1988-06-12', haystack: json_encode($list), message: 'the list carries no birth date');
	}//end testTheExamRegistrationOfTheFGassenDay()
	/**
	 * The company's four valid certificates carry their PDF, so Linda's
	 * "Alle geldige certificaten downloaden" bundles four files: the load
	 * attaches each one under the name the ZIP gives it and writes its id
	 * onto the certificate's pdfDocumentRef. Sanne's proof of participation
	 * is a badge and carries none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	public function testTheCompanysCertificatesCarryTheirFiles(): void {
		$set         = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/profiles/training.json'), true);
		$credentials = self::by(rows: self::of(schema: 'credential'), field: 'uuid');
		$names       = [];
		foreach ($set['x-example-files'] as $file) {
			$certificate = $credentials[$file['uuid']];
			self::assertSame(expected: 'credential', actual: $file['schema']);
			self::assertSame(expected: 'pdfDocumentRef', actual: $file['fileIdField']);
			self::assertSame(expected: 'certificate', actual: $certificate['kind']);
			self::assertSame(expected: 'issued', actual: $certificate['lifecycle']);
			self::assertSame(expected: 'rendered', actual: $certificate['pdfRenderStatus']);
			self::assertContains(needle: 'Controleer dit certificaat op ' . $certificate['verificationUrl'], haystack: $file['lines']);
			$names[] = $file['fileName'];
		}

		self::assertSame(
			expected: [
				'Tom Verbeek - F-gassen categorie 1.pdf',
				'Youssef El Amrani - F-gassen categorie 1.pdf',
				'Sanne Kok - F-gassen categorie 1.pdf',
				'Sanne Kok - BRL 6000-21, bovengronds deel.pdf',
			],
			actual: $names
		);
	}//end testTheCompanysCertificatesCarryTheirFiles()

	/**
	 * The board's two invoices (warmtepompacademie/Documenten): F-gassen, 3
	 * places at 450 excluding 21% VAT, open; Waterzijdig inregelen paid. A
	 * confirmed booking without an invoice is on the administration's list,
	 * the two invoiced ones are not (academy-invoices-on-the-portal T4).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-administration-sees-the-invoices-that-need-attention
	 */
	public function testTheTwoInvoicesOfTheBoard(): void {
		$bookings = self::by(rows: self::of(schema: 'course-booking'), field: 'bookingNumber');
		$courses = self::by(rows: self::of(schema: 'course'), field: 'uuid');

		$fgas = $bookings['I-2026-0412'];
		$this->assertSame(expected: 3, actual: $fgas['participantCount']);
		$this->assertSame(expected: 'open', actual: $fgas['invoiceStatus']);
		$this->assertSame(expected: 'a0c40000-0000-4000-8000-000000001184', actual: $fgas['invoiceRef']);
		$this->assertEquals(expected: ['amount' => 450, 'currency' => 'EUR'], actual: $courses[$fgas['courseId']]['price']);
		$this->assertSame(expected: 21, actual: $courses[$fgas['courseId']]['vatRate']);

		$wzi = $bookings['I-2026-0377'];
		$this->assertSame(expected: 'paid', actual: $wzi['invoiceStatus']);
		$this->assertSame(expected: 'a0c40000-0000-4000-8000-000000001122', actual: $wzi['invoiceRef']);

		$this->assertFalse(condition: $fgas['invoiceAttention']);
		$this->assertFalse(condition: $wzi['invoiceAttention']);
		$this->assertTrue(condition: $bookings['I-2026-0425']['invoiceAttention']);
		$this->assertFalse(condition: $bookings['I-2026-0431']['invoiceAttention']);
	}//end testTheTwoInvoicesOfTheBoard()
}//end class
