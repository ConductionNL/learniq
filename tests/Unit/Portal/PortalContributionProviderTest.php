<?php

/**
 * Unit tests for the Learniq PortalContributionProvider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pins the ADR-046 contribution contract v2: the dual v2/v1 audience
 * declaration, the fail-closed null for unserved audiences, and the exact
 * declarative manifest shape for the `student` and `parent` audiences
 * (UUID-domain-ref-scoped collections + inbox + strict create whitelists). The
 * provider is constructed directly — it is a plain dependency-free class by
 * contract (amendment A1), so no mocks and no container are involved.
 *
 * A register-drift pin (testManifestMatchesRegisterSchemas) loads the shipped
 * `learniq_register.json` and asserts every schema slug, scope field,
 * whitelisted field AND parent `via` scope field the manifest references
 * actually exists — so a rename in the register (or a missing `portal-identity`
 * ref) fails this test instead of silently breaking the portal at runtime. The
 * `parent` reverse-join collections are covered now that portaliq ships the
 * reverse / scope-value `via` join (`match: 'scopeField'`).
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalContributionProvider;
use OCA\Learniq\Service\HourReturnSubject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PortalContributionProvider.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class PortalContributionProviderTest extends TestCase {

	/**
	 * The collections the parent record page adds (portal-parent-child-record),
	 * asserted in ParentRecordPageTest.
	 */
	private const RECORD_PAGE_COLLECTIONS = ['parentAttendanceSummary', 'parentHomework', 'parentLessons', 'parentSubmissions', 'parentSchoolEvents', 'parentSchoolCalendar'];

	/**
	 * The provider under test.
	 *
	 * @var PortalContributionProvider
	 */
	private PortalContributionProvider $provider;

	/**
	 * A fully server-derived student subject, as portaliq's auth edge builds it.
	 *
	 * @var array<string, mixed>
	 */
	private const STUDENT_SUBJECT = [
		'subjectRef' => '11111111-1111-1111-1111-111111111111',
		'audience' => 'student',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'low',
	];

	/**
	 * A fully server-derived parent (guardian) subject.
	 *
	 * @var array<string, mixed>
	 */
	private const PARENT_SUBJECT = [
		'subjectRef' => '22222222-2222-2222-2222-222222222222',
		'audience' => 'parent',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'substantial',
	];

	/**
	 * A fully server-derived praktijkopleider (workplace supervisor) subject.
	 *
	 * @var array<string, mixed>
	 */
	private const PRAKTIJKOPLEIDER_SUBJECT = [
		'subjectRef' => '33333333-3333-3333-3333-333333333333',
		'audience' => 'praktijkopleider',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'substantial',
	];

	/**
	 * A fully server-derived external-assessor (eportfolio) subject.
	 *
	 * @var array<string, mixed>
	 */
	private const EXTERNAL_ASSESSOR_SUBJECT = [
		'subjectRef' => '44444444-4444-4444-4444-444444444444',
		'audience' => 'external-assessor',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'low',
	];

	/**
	 * Set up the provider — direct construction, no dependencies by contract.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->provider = new PortalContributionProvider();

	}//end setUp()

	/**
	 * The class is plain: no interfaces, no parent, and no required
	 * constructor deps. Its optional dependencies are Nextcloud's own l10n
	 * factory and learniq's own booking steps (employer-portal-audience),
	 * never a portaliq class, so `new` with no arguments still builds an
	 * inert, English provider.
	 *
	 * @return void
	 */
	public function testClassIsPlainAndDependencyFree(): void {
		$reflection = new \ReflectionClass(PortalContributionProvider::class);

		$this->assertSame([], $reflection->getInterfaceNames());
		$this->assertFalse($reflection->getParentClass());
		$this->assertSame(0, $reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0);
		$constructor = $reflection->getConstructor();
		$this->assertNotNull($constructor);
		$this->assertSame(0, $constructor->getNumberOfRequiredParameters());
		foreach ($constructor->getParameters() as $parameter) {
			$this->assertTrue($parameter->allowsNull());
			$this->assertMatchesRegularExpression('/^(OCP|OCA\\\\Learniq)\\\\/', (string) $parameter->getType()?->getName());
		}

	}//end testClassIsPlainAndDependencyFree()

	/**
	 * The provider builds on its own and its source imports nothing from portaliq.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-provider-constructs-standalone
	 */
	public function testProviderConstructsStandaloneWithoutPortaliqSymbols(): void {
		$provider = new PortalContributionProvider();
		$this->assertInstanceOf(PortalContributionProvider::class, $provider);

		$reflection = new \ReflectionClass(PortalContributionProvider::class);
		$this->assertSame([], $reflection->getInterfaceNames());
		$this->assertFalse($reflection->getParentClass());

		$source = (string)file_get_contents((string)$reflection->getFileName());
		$this->assertSame(0, preg_match('/^use\s+OCA\\\\?Portaliq\\\\/mi', $source));
		$this->assertStringNotContainsString('OCA\\Portaliq', $source);
	}//end testProviderConstructsStandaloneWithoutPortaliqSymbols()

	/**
	 * getAudiences() (v2) returns exactly ['student','parent','praktijkopleider',
	 * 'external-assessor','employer','participant'] and getAudience() (v1 fallback) is one of them. The `parent`
	 * audience is re-enabled now that portaliq ships the reverse / scope-value `via` join
	 * (match: 'scopeField'); `praktijkopleider` is the bpv-praktijkovereenkomst change's third
	 * audience; `external-assessor` is the eportfolio change's fourth audience; `employer`
	 * (a client company of a training institute) is employer-portal-audience's fifth.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-audience-methods-agree-and-unserved-audiences-get-null
	 */
	public function testAudienceContract(): void {
		$this->assertSame(
			['student', 'parent', 'praktijkopleider', 'external-assessor', 'employer', 'participant'],
			$this->provider->getAudiences()
		);
		$this->assertSame('student', $this->provider->getAudience());
		$this->assertContains($this->provider->getAudience(), $this->provider->getAudiences());

	}//end testAudienceContract()

	/**
	 * Unserved / absent audiences get null — fail-closed audience filtering.
	 * `student`, `parent`, `praktijkopleider` and `external-assessor` are served; everything
	 * else (and an empty subject) is null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-audience-methods-agree-and-unserved-audiences-get-null
	 */
	public function testGetContributionReturnsNullForUnservedSubjects(): void {
		$teacher = self::STUDENT_SUBJECT;
		$teacher['audience'] = 'teacher';

		$this->assertNull($this->provider->getContribution($teacher));
		$this->assertNull($this->provider->getContribution([]));

		// `parent`, `praktijkopleider` and `external-assessor` are served audiences — they
		// return a manifest, not null.
		$this->assertIsArray($this->provider->getContribution(self::PARENT_SUBJECT));
		$this->assertIsArray($this->provider->getContribution(self::PRAKTIJKOPLEIDER_SUBJECT));
		$this->assertIsArray($this->provider->getContribution(self::EXTERNAL_ASSESSOR_SUBJECT));

	}//end testGetContributionReturnsNullForUnservedSubjects()

	/**
	 * The student manifest is labelled and carries all four sections, with the
	 * ten learner-scoped read collections plus the inbox.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-submissions-are-scoped-by-one-learnerref
	 */
	public function testStudentManifestShape(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertSame('Learniq', $manifest['label']);
		// The pupil hears when her mentor reminds her to choose a time (conference.reminder).
		$this->assertSame(['conference.reminder'], array_column($manifest['notifications'], 'ruleKey'));

		$collections = $manifest['collections'];
		$this->assertCount(expectedCount: 29, haystack: $collections);
		$this->assertSame(
			[
				'studentGrades',
				'studentFinalGrades',
				'studentAttendance',
				'studentEnrolments',
				'studentSubmissions',
				// internship-hours: her own placement, and one row per week of
				// hours with both numbers on it.
				'studentBpvPlacements',
				'studentHourWeeks',
				// board-data-the-schemas-lacked: her own record per work process.
				'studentWorkProcesses',
				// Her supervisors: the trainer at the company and her coach at school.
				'studentTrainers',
				'studentSchoolCoaches',
				'studentExcuseRequests',
				'studentInbox',
				// Her own new grades as messages, with her mark and average (vaartveld/Berichten).
				'studentGradeNotices',
				// Her test week's schedule is ready, as a message (vaartveld/Berichten).
				'studentTestWeekNotices',
				// The changes to a day of her timetable, as one message (vaartveld/Berichten).
				'studentTimetableChangeNotices',
				// bpv-hours-per-day: the weeks her trainer sent back, as messages.
				'studentReturnedHours',
				'studentTests',
				'studentHomework',
				// site-pupil-portal-design: the absence strip of her overview.
				'studentAttendanceSummary',
				// site-pupil-portal-design T1: her timetable (its page still follows the overview).
				'studentSessions',
				// Her own school, for the events that reach her (example-set-declares-its-events).
				'studentOwnSchool',
				// Her current final grade per subject, for one subject's page (vaartveld/Detail).
				'studentSubjects',
				// Pupil-books-support-lessons-and-mentor-talks: the support lessons of her groups and her sign-ups.
				'studentElectiveOffers',
				// One row per coming lesson: she signs up for the date she chooses (vaartveld/Detail).
				'studentElectiveLessons',
				'studentElectiveSignUps',
				// Her invitation to a talk she books herself, its free times, and her talks.
				'studentConferenceInvitations',
				'studentConferenceNotices',
				'studentConferenceTimes',
				'studentConferenceSignups',
			],
			array_column($collections, 'id')
		);

		foreach ($collections as $collection) {
			$this->assertSame('learniq', $collection['register']);
			$this->assertSame('learnerRef', $collection['scopeClaim']);
			$this->assertNotEmpty($collection['fields']);
			if ($collection['id'] === 'studentHomework') {
				// The pupil's uuid is one of the group's pupils on the
				// assignment; portaliq matches list membership (portaliq#750).
				// The list itself is never projected.
				$this->assertSame('learnerRefs', $collection['scopeField']);
				$this->assertNotContains('learnerRefs', $collection['fields']);
				$this->assertSame(['lifecycle' => 'published'], $collection['filter']);
				continue;
			}

			if ($collection['id'] === 'studentSessions') {
				// A lesson belongs to her group: reached through her own live
				// enrolments, never by a field on the lesson (StudentTimetableTest).
				$this->assertSame('cohortId', $collection['scopeField']);
				$this->assertSame('learnerRef', $collection['via']['scopeField']);
				continue;
			}

			if ($collection['id'] === 'studentConferenceTimes') {
				// A free time names the pupils who may book it; she reads only
				// those of a round that lets pupils book.
				$this->assertSame(expected: 'eligibleLearnerRefs', actual: $collection['scopeField']);
				$this->assertSame(expected: ['lifecycle' => 'free', 'pupilMayBook' => true], actual: $collection['filter']);
				continue;
			}

			if (in_array($collection['id'], ['studentElectiveOffers', 'studentElectiveLessons'], true) === true) {
				// An offer belongs to groups: reached through her own live
				// enrolments, as her lessons are, and only while it is open.
				$this->assertSame(expected: 'eligibleCohortIds', actual: $collection['scopeField']);
				$this->assertSame(
					expected: ['enrolment', 'learnerRef', 'cohortId'],
					actual: [$collection['via']['schema'], $collection['via']['scopeField'], $collection['via']['targetField']]
				);
				// The lesson rows are written for open offers only, and list a full lesson too.
				$this->assertSame(
					expected: ($collection['id'] === 'studentElectiveOffers' ? ['lifecycle' => 'open'] : null),
					actual: ($collection['filter'] ?? null)
				);
				continue;
			}

			if (in_array($collection['id'], ['studentTrainers', 'studentSchoolCoaches'], true) === true) {
				// Her supervisors: reached through her own placements, never by a field on the person.
				$this->assertSame(['bpv-placement', 'learnerRef'], [$collection['via']['schema'], $collection['via']['scopeField']]);
				continue;
			}

			if ($collection['id'] === 'studentOwnSchool') {
				// Her own profile, reached through her own enrolments (forward join on the row's own id).
				$via = $collection['via'];
				$this->assertSame(expected: ['enrolment', 'learnerRef', 'learnerRef'], actual: [$via['schema'], $via['scopeField'], $via['targetField']]);
				$this->assertArrayNotHasKey(key: 'match', array: $via);
				continue;
			}

			if ($collection['id'] === 'studentTimetableChangeNotices') {
				// Lessons belong to groups: reached through her live enrolments' groups, as her timetable.
				$via = $collection['via'];
				$this->assertSame('cohortId', $collection['scopeField']);
				$this->assertSame(['enrolment', 'learnerRef', 'cohortId'], [$via['schema'], $via['scopeField'], $via['targetField']]);
				$this->assertNotContains('affectedLearnerIds', $collection['fields']);
				$this->assertNotContains('substituteTeacherId', $collection['fields']);
				continue;
			}

			if ($collection['id'] === 'studentTestWeekNotices') {
				// A test week belongs to classes: reached through her live enrolments' groups, as her timetable.
				$via = $collection['via'];
				$this->assertSame('cohortIds', $collection['scopeField']);
				$this->assertSame(
					expected: ['enrolment', 'learnerRef', 'cohortId', 'scopeField'],
					actual: [$via['schema'], $via['scopeField'], $via['targetField'], $via['match']]
				);
				$this->assertSame(['lifecycle' => 'published', 'pupilNotice' => true], $collection['filter']);
				continue;
			}

			// Every other collection, Submission included, is scoped by the
			// scalar learnerRef (assignment-portal-wiring).
			$this->assertSame('learnerRef', $collection['scopeField']);
		}

	}//end testStudentManifestShape()

	/**
	 * A guardian is told of a talk her child booked herself: an inbox over
	 * the child's own bookings only, through the guardian's children.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-may-book-her-own-mentor-talk-when-the-round-allows-it
	 */
	public function testTheGuardianReadsTheTalksHerChildBooked(): void {
		$byId = array_column($this->provider->getContribution(self::PARENT_SUBJECT)['collections'], null, 'id');
		$inbox = $byId['parentPupilBookingInbox'];

		$this->assertSame(
			expected: ['inbox', 'conference-signup', 'learnerRef', 'guardianRef'],
			actual: [$inbox['kind'], $inbox['schema'], $inbox['scopeField'], $inbox['scopeClaim']]
		);
		$this->assertSame(expected: ['bookedBy' => 'pupil'], actual: $inbox['filter']);
		$this->assertSame(expected: $byId['parentConferenceSignups']['via'], actual: $inbox['via']);
		$this->assertSame(expected: ['subject' => 'slotLabel', 'receivedAt' => 'bookedAt'], actual: $inbox['messageFields']);
		$this->assertSame(expected: 'substantial', actual: $inbox['minTrust']);
	}//end testTheGuardianReadsTheTalksHerChildBooked()

	/**
	 * The student inbox is a `kind: inbox` collection scoped by learnerRef.
	 *
	 * @return void
	 */
	public function testStudentInboxIsScopedInbox(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$inbox = array_values(
			array_filter(
				$manifest['collections'],
				static fn (array $c): bool => ($c['id'] ?? '') === 'studentInbox'
			)
		)[0];

		$this->assertSame('inbox', $inbox['kind']);
		$this->assertSame('grade-notification', $inbox['schema']);
		$this->assertSame('learnerRef', $inbox['scopeField']);

	}//end testStudentInboxIsScopedInbox()

	/**
	 * Her own document is a create on `learner-document` scoped to her own
	 * learnerRef, taking only a title, a note and one file, and her
	 * Documents page offers it beside the proof of enrolment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-learner-adds-a-document-to-her-own-dossier
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-milan-adds-his-first-aid-diploma
	 */
	public function testTheLearnerAddsADocumentToHerOwnDossier(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$action   = array_column($manifest['actions'], null, 'id')['uploadStudentDocument'];

		$this->assertSame(
			expected: ['create', 'learniq', 'learner-document', 'learnerRef', 'learnerRef', 'low'],
			actual: [$action['type'], $action['register'], $action['schema'], $action['scopeField'], $action['scopeClaim'], $action['minTrust']]
		);
		$this->assertSame(expected: ['title', 'note', 'attachmentRef'], actual: $action['fields']);
		$this->assertSame(expected: 'file', actual: $action['fieldConfigs']['attachmentRef']['type']);
		$this->assertFalse(condition: $action['fieldConfigs']['attachmentRef']['multiple']);
		$this->assertTrue(condition: $action['fieldConfigs']['title']['required']);

		$page   = array_column($manifest['pages'], null, 'id')['studentDocuments'];
		$offers = array_column(array_filter($page['blocks'], static fn (array $block): bool => $block['type'] === 'action'), 'action');
		$this->assertSame(expected: ['requestProofOfEnrolment', 'requestResultsOverview', 'uploadStudentDocument'], actual: $offers);

		// Within each enrolment the rows read under their kind (Rapporten, Keuzes en verklaringen, ...).
		$documents = array_values(array_filter($page['blocks'], static fn (array $block): bool => $block['type'] === 'documents'));
		$this->assertSame(expected: 'group', actual: $documents[0]['groupBy']);

		// The shipped schema holds every field the action asks and the learner it stamps.
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/learniq_register.json'), true);
		$schemas  = array_column($register['components']['schemas'], null, 'slug');
		$this->assertContains(needle: 'learner-document', haystack: $register['components']['registers']['learniq']['schemas']);
		$schema = $schemas['learner-document'];
		foreach (array_merge($action['fields'], [$action['scopeField']]) as $field) {
			$this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $field);
		}

		$this->assertSame(expected: ['learnerRef', 'title'], actual: $schema['required']);
		$this->assertSame(expected: ['learnerRef'], actual: $schema['x-openregister-processing']['dataCategories']);
	}//end testTheLearnerAddsADocumentToHerOwnDossier()

	/**
	 * Student create-actions whitelist intake fields only — no grade, status,
	 * lifecycle or staff field is exposed.
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-submissions-are-scoped-by-one-learnerref
	 */
	public function testStudentCreateActionsWhitelistIntakeFields(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$actions = $manifest['actions'];

		$this->assertSame(
			[
				'createSubmission',
				'submitHourWeek',
				'writeHourDay',
				'fillInSelfAssessment',
				'createExcuseRequest',
				'reportRecovered',
				'listTests',
				'startTest',
				'saveTestAnswer',
				'submitTest',
				'readTestResult',
				'handIn',
				'listCatalogue',
				'signUpForCourse',
				'withdrawSignUp',
				'listWorkGroups',
				'joinWorkGroup',
				'leaveWorkGroup',
				'checkIn',
				'requestProofOfEnrolment',
				'requestResultsOverview',
				'uploadStudentDocument',
				'signUpForElective',
				'signUpForElectiveLesson',
				'bookConferenceSlotAsPupil'
			],
			array_column($actions, 'id')
		);
		$byId = array_column($actions, null, 'id');

		// School-documents-on-the-portal T4: she fills in nothing; who she is
		// comes from the claim, never from the form.
		$proof = $byId['requestProofOfEnrolment'];
		$this->assertSame(expected: 'endpoint-forward', actual: $proof['type']);
		$this->assertSame(expected: '/apps/learniq/api/portal/proof-of-enrolment', actual: $proof['endpoint']);
		$this->assertSame(expected: [], actual: $proof['fields']);
		$this->assertSame(expected: 'learnerRef', actual: $proof['scopeClaim']);
		// The PDF is kept on her enrolment: the site reads her enrolments again after it.
		$this->assertSame(expected: ['learniq', 'enrolment'], actual: [$proof['register'], $proof['schema']]);

		// T3: the overview of her results is asked the same way.
		$results = $byId['requestResultsOverview'];
		$this->assertSame(expected: 'endpoint-forward', actual: $results['type']);
		$this->assertSame(expected: '/apps/learniq/api/portal/results-overview', actual: $results['endpoint']);
		$this->assertSame(expected: [], actual: $results['fields']);
		$this->assertSame(expected: 'learnerRef', actual: $results['scopeClaim']);
		$this->assertSame(expected: ['learniq', 'enrolment'], actual: [$results['register'], $results['schema']]);

		$submission = $byId['createSubmission'];
		$this->assertSame('create', $submission['type']);
		$this->assertSame('submission', $submission['schema']);
		$this->assertSame('learnerRef', $submission['scopeField']);
		$this->assertSame(['assignmentId', 'attachmentRefs', 'learnerNote'], $submission['fields']);

		// internship-hours: she enters a week of her own placement's hours and
		// nothing else. Who she is, when she sent it, the hours her trainer
		// approved and the state are all server-written.
		$hours = $byId['submitHourWeek'];
		$this->assertSame('create', $hours['type']);
		$this->assertSame('bpv-hour-week', $hours['schema']);
		$this->assertSame('learnerRef', $hours['scopeField']);
		$this->assertSame('low', $hours['minTrust']);
		$this->assertSame(['bpvPlacementId', 'isoWeek', 'hoursSubmitted'], $hours['fields']);
		foreach (['learnerRef', 'submittedBy', 'submittedAt', 'hoursApproved', 'approvedBy', 'approvedByName', 'assuranceLevel', 'lifecycle', 'tenant_id'] as $server) {
			$this->assertNotContains($server, $hours['fields'], $server);
		}

		$excuse = $byId['createExcuseRequest'];
		$this->assertSame('create', $excuse['type']);
		$this->assertSame('excuse-request', $excuse['schema']);
		$this->assertSame('learnerRef', $excuse['scopeField']);
		$this->assertSame('low', $excuse['minTrust']);
		$this->assertSame(
			['dateFrom', 'dateTo', 'fromLessonHour', 'toLessonHour', 'reason', 'reasonKind', 'attachmentRef'],
			$excuse['fields']
		);
		// A student create never lets the client set grade/status/staff fields.
		foreach (['value', 'passed', 'lifecycle', 'submittedBy', 'submittedAuthLevel', 'decidedBy'] as $forbidden) {
			$this->assertNotContains($forbidden, $excuse['fields']);
			$this->assertNotContains($forbidden, $submission['fields']);
		}

	}//end testStudentCreateActionsWhitelistIntakeFields()

	/**
	 * The hand-in of a draft (portal-assignment-hand-in-endpoint): an
	 * instance-local POST that stamps `learnerRef`, offered as a row action on
	 * `studentSubmissions` for drafts only, with the row id stamped under
	 * `submissionId`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-hands-in-a-draft-submission-from-the-portal-req-pcon-009
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-student-manifest-offers-the-hand-in-on-draft-submissions
	 */
	public function testStudentSubmissionsOffersTheHandInOnDrafts(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$handIn = array_values(array_filter($manifest['actions'], static fn (array $a): bool => ($a['id'] ?? '') === 'handIn'))[0];
		$submissions = array_values(array_filter($manifest['collections'], static fn (array $c): bool => ($c['id'] ?? '') === 'studentSubmissions'))[0];

		$this->assertSame('endpoint-forward', $handIn['type']);
		$this->assertSame('/apps/learniq/api/portal/submissions/hand-in', $handIn['endpoint']);
		$this->assertSame('POST', $handIn['method']);
		$this->assertSame('low', $handIn['minTrust']);
		$this->assertSame(['submissionId'], $handIn['fields']);
		$this->assertSame('learnerRef', $handIn['subjectField']);
		$this->assertSame('learnerRef', $handIn['scopeClaim']);
		$this->assertSame('submissionId', $handIn['rowField']);
		$this->assertSame(['field' => 'lifecycle', 'in' => ['draft']], $handIn['rowWhen']);
		$this->assertSame(['handIn'], $submissions['rowActions']);
		// The row carries the field rowWhen reads, or portaliq would never offer it.
		$this->assertContains('lifecycle', $submissions['fields']);
	}//end testStudentSubmissionsOffersTheHandInOnDrafts()

	/**
	 * The hand-in declares portaliq's file field on attachmentRefs, inside the
	 * limits ConductionNL/portaliq#745's FileFieldConfigNormaliser keeps: a
	 * create action, the field in `fields`, `type: file`, a boolean `multiple`,
	 * at most 20 `accept` entries and `maxSizeMb` from 1 to 50. Anything outside
	 * those limits portaliq drops fail-closed, and the pupil gets a text box.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-hands-in-work-through-the-portal-with-a-real-file-req-pcon-007
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-hand-in-action-carries-a-file-field
	 */
	public function testSubmissionHandInDeclaresAFileField(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$submission = array_values(
			array_filter(
				$manifest['actions'],
				static fn (array $a): bool => ($a['id'] ?? '') === 'createSubmission'
			)
		)[0];

		$this->assertSame('create', $submission['type']);
		$this->assertSame('low', $submission['minTrust']);
		$this->assertSame('learnerRef', $submission['scopeClaim']);
		$this->assertArrayHasKey('fieldConfigs', $submission);
		// Every field she is asked for carries a label, the file field included
		// (pupil-flows.spec.ts found the form drawn with its field names).
		$this->assertSame(['assignmentId', 'attachmentRefs', 'learnerNote'], array_keys($submission['fieldConfigs']));

		$file = $submission['fieldConfigs']['attachmentRefs'];
		$this->assertContains('attachmentRefs', $submission['fields']);
		$this->assertSame('file', $file['type']);
		$this->assertTrue($file['multiple']);
		$this->assertSame(20, $file['maxSizeMb']);
		$this->assertGreaterThanOrEqual(1, $file['maxSizeMb']);
		$this->assertLessThanOrEqual(50, $file['maxSizeMb']);
		$this->assertNotEmpty($file['accept']);
		$this->assertLessThanOrEqual(20, count($file['accept']));
		foreach ($file['accept'] as $accepted) {
			$this->assertMatchesRegularExpression('/^\.[a-z0-9]+$/', $accepted);
		}

		$this->assertNotSame('', trim((string)$file['label']));

	}//end testSubmissionHandInDeclaresAFileField()

	/**
	 * Both absence reports declare their attachment as portaliq's file field.
	 * Without `type: file` portaliq renders `attachmentRef` as a text box and
	 * the guardian can only type a name. The property is a string, so the
	 * field takes one file, inside FileFieldConfigNormaliser's limits.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-can-report-a-childs-absence-validated-against-the-callers-own-children-req-pcon-007
	 */
	public function testAbsenceReportAttachmentIsAFileField(): void {
		$byAudience = [
			'parent'  => $this->provider->getContribution(self::PARENT_SUBJECT),
			'student' => $this->provider->getContribution(self::STUDENT_SUBJECT),
		];

		foreach ($byAudience as $audience => $manifest) {
			$excuse = array_values(
				array_filter(
					$manifest['actions'],
					static fn (array $a): bool => ($a['id'] ?? '') === 'createExcuseRequest'
				)
			)[0];

			$this->assertContains('attachmentRef', $excuse['fields'], $audience);
			$file = $excuse['fieldConfigs']['attachmentRef'];
			$this->assertSame('file', $file['type'], $audience.': attachmentRef must be a file field, not a text box');
			$this->assertFalse($file['multiple'], $audience.': attachmentRef is a string property, one file');
			$this->assertSame('Attachment', $file['label'], $audience);
			$this->assertGreaterThanOrEqual(1, $file['maxSizeMb']);
			$this->assertLessThanOrEqual(50, $file['maxSizeMb']);
			$this->assertContains('.pdf', $file['accept']);
			$this->assertLessThanOrEqual(20, count($file['accept']));
			foreach ($file['accept'] as $accepted) {
				$this->assertMatchesRegularExpression('/^\.[a-z0-9]+$/', $accepted);
			}
		}

		// The parent form keeps its other field configs next to the file field.
		$parent = $byAudience['parent']['actions'][0];
		$this->assertTrue($parent['fieldConfigs']['learnerRef']['required']);

	}//end testAbsenceReportAttachmentIsAFileField()

	/**
	 * studentTests is a timed task over the learner's own attempts: it names
	 * five instance-local POST actions, each stamping learnerRef from the
	 * server, and exposes no response or score.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-takes-a-timed-test-through-the-portal-req-pcon-008
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-student-manifest-carries-the-timed-task
	 */
	public function testStudentTestsIsATimedTask(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$tests = array_values(array_filter($manifest['collections'], static fn (array $c): bool => ($c['id'] ?? '') === 'studentTests'))[0];
		$actions = array_column($manifest['actions'], null, 'id');

		$this->assertSame('timedTask', $tests['kind']);
		$this->assertSame('assessment-result', $tests['schema']);
		$this->assertSame('learnerRef', $tests['scopeField']);
		foreach (['responses', 'autoScore', 'manualScore', 'drawnItemRefs', 'accessCode', 'teacherIds', 'managerId'] as $hidden) {
			$this->assertNotContains($hidden, $tests['fields']);
		}

		$this->assertSame(['available', 'start', 'answer', 'submit', 'result'], array_keys($tests['timedTask']));
		foreach ($tests['timedTask'] as $step => $actionId) {
			$this->assertArrayHasKey($actionId, $actions, $step);
			$action = $actions[$actionId];
			$this->assertSame('POST', $action['method']);
			$this->assertStringStartsWith('/apps/learniq/api/portal/assessments', $action['endpoint']);
			$this->assertStringNotContainsString('://', $action['endpoint']);
			$this->assertSame('learnerRef', $action['subjectField']);
			$this->assertSame('learnerRef', $action['scopeClaim']);
			$this->assertSame('low', $action['minTrust']);
			$this->assertNotContains('learnerRef', $action['fields']);
			$this->assertNotContains('learnerId', $action['fields']);
		}

		$this->assertSame(['attemptId', 'itemId', 'response'], $actions['saveTestAnswer']['fields']);
		$this->assertSame(['taskId', 'accessCode'], $actions['startTest']['fields']);

	}//end testStudentTestsIsATimedTask()

	/**
	 * The parent manifest is labelled and carries exactly the three
	 * reverse-joined read collections (grades, attendance, excuse-requests),
	 * each guardian-claimed, learnerRef-scoped and substantial-trust,
	 * field-projected identically to the student surface.
	 *
	 * @return void
	 */
	public function testParentManifestShape(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertSame('School', $manifest['label']);
		$this->assertSame(['conference.answered'], array_column($manifest['notifications'], 'ruleKey'), 'one rule: the teacher answered a booking');

		$collections = $manifest['collections'];
		$this->assertCount(expectedCount: 26, haystack: $collections);
		$this->assertSame(
			[
				'parentChildren',
				'parentGrades',
				'parentAttendance',
				'parentReportCardGrades',
				'parentExcuseRequests',
				'parentReportCards',
				'parentConferenceRounds',
				'parentConferenceInvitations',
				'parentConferenceFreeSlots',
				'parentConferenceSignups',
				'parentConferenceSlots',
				'parentGroupMemberships',
				'parentReportSubjectGrades',
				'parentInbox',
				'parentGradeInbox',
				'parentPupilBookingInbox',
				'parentAttendanceSummary',
				'parentHomework',
				'parentLessons',
				'parentSubmissions',
				'parentSchoolEvents',
				'parentSchoolCalendar',
				'parentSchools',
				'parentPermissionRequests',
				'parentLeaveRequests',
				'parentOpenLeaveRequests'
			],
			array_column($collections, 'id')
		);

		$byId = array_column($collections, null, 'id');

		// parentChildren is a direct match (no via — see
		// testParentChildrenCollectionMatchesDirectly), so it is excluded from
		// this reverse-join-shaped assertion loop.
		// parentConferenceRounds matches a round on its list of invited
		// children and is asserted in
		// testParentBooksAConferenceForTheirOwnChildOnly; parentConferenceFreeSlots
		// matches a free time on the pupils who may book it
		// (ParentConferenceDirectBookingTest).
		$reverseJoinedCollections = array_filter($collections, static fn ($c) => in_array($c['id'], ['parentChildren', 'parentConferenceRounds', 'parentConferenceFreeSlots', 'parentSchools', 'parentPermissionRequests', ...self::RECORD_PAGE_COLLECTIONS], true) === false);
		foreach ($reverseJoinedCollections as $collection) {
			$this->assertSame('learniq', $collection['register']);
			// Parent scope key is the guardian claim; the outer record scope
			// field is the child's learnerRef (matched by the reverse via).
			$this->assertSame('guardianRef', $collection['scopeClaim']);
			$this->assertSame('learnerRef', $collection['scopeField']);
			// A guardian reading a MINOR's data needs substantial assurance.
			$this->assertSame('substantial', $collection['minTrust']);
			$this->assertNotEmpty($collection['fields']);
			// Portal-contribution-guardian-audiences: a portal groups these
			// per child without a schema change.
			$this->assertSame('learnerRef', $collection['groupByField']);
			// Parent reads never expose staff-only columns (same drop as student).
			// Who decided an absence report is read only as a name
			// (ParentTeacherNamesTest), never as a user id.
			// A leave request's decision note is written for the guardian (leave-requests-decided-by-the-school:
			// "the state in words and the decision note"); who decided stays out as a user id.
			$forbidden = ['grader', 'comment', 'markedBy', 'submittedBy', 'submittedByRef', 'decisionNote'];
			if ($collection['schema'] === 'leave-request') {
				$forbidden = ['decidedBy', 'requestedByRef', 'teacherIds', 'tenant_id'];
				$this->assertContains('decisionNote', $collection['fields']);
			}

			foreach ($forbidden as $field) {
				$this->assertNotContains($field, $collection['fields']);
			}
		}

		// Parent grade/attendance/excuse projections mirror the student ones.
		// site-guardian-portal-design: a grade names its subject, its test and its weight.
		$gradeFields = ['learnerRef', 'courseId', 'courseName', 'componentLabel', 'methodName', 'methodBlock', 'weight', 'curriculumPlanId', 'componentId', 'value', 'gradeScaleId', 'period', 'gradedAt'];
		$this->assertSame($gradeFields, $byId['parentGrades']['fields']);
		$student = [];
		foreach ((new PortalContributionProvider())->getContribution(['audience' => 'student'])['collections'] as $collection) {
			$student[$collection['id']] = $collection;
		}

		$this->assertSame($gradeFields, $student['studentGrades']['fields']);
		// Every projected grade field is declared by the shipped GradeEntry schema.
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$declared = array_keys($register['components']['schemas']['GradeEntry']['properties']);
		$this->assertSame([], array_values(array_diff($gradeFields, $declared)));
		$this->assertSame(
			['learnerRef', 'sessionId', 'cohortId', 'status', 'lateMinutes', 'markedAt'],
			$byId['parentAttendance']['fields']
		);
		$this->assertSame(
			['learnerRef', 'dateFrom', 'dateTo', 'reason', 'reasonKind', 'attachmentRef', 'lifecycle', 'decidedAt', 'decidedBy', 'seenBy', 'seenAt', 'fromLessonHour', 'toLessonHour'],
			$byId['parentExcuseRequests']['fields']
		);
		// The newest absence first, on a field the collection projects (the
		// portal drops a sort on a field it does not hand out).
		$this->assertSame(['field' => 'dateFrom', 'direction' => 'desc'], $byId['parentExcuseRequests']['defaultSort']);
		$this->assertContains('dateFrom', $byId['parentExcuseRequests']['fields']);
		$this->assertSame(
			['learnerRef', 'reportPeriodId', 'periodName', 'gradeLines', 'attendanceSummary', 'mentorComment', 'docudeskDocumentRef'],
			$byId['parentReportCards']['fields']
		);
		// The report cards show the readable period and grade lines, never the
		// nested subjectGrades with its uuids.
		$this->assertSame(
			[
				['field' => 'periodName', 'label' => 'Period'],
				['field' => 'mentorComment', 'label' => "Teacher's comment"],
				['field' => 'gradeLines', 'label' => 'Grades'],
			],
			$byId['parentReportCards']['columns']
		);

		// parentReportCards is server-side narrowed to published-to-parents only
		// (report-card-composer's own "never draft/rapportvergadering-review/
		// finalised" requirement) — the reader's singular `filter` key, applied
		// BEFORE the scope filter (ContributionController::collection()).
		$this->assertSame(['lifecycle' => 'published-to-parents'], $byId['parentReportCards']['filter']);

		// The published card's PDF is downloadable (report-card-pdf-to-guardians), and
		// only there: no other guardian collection opts in to files.
		$this->assertTrue($byId['parentReportCards']['filesDownload']);
		$downloading = array_keys(array_filter($byId, static fn (array $c): bool => ($c['filesDownload'] ?? false) === true));
		$this->assertSame(['parentReportCards'], $downloading);

	}//end testParentManifestShape()

	/**
	 * A primary school records no grade entries, only report cards. The
	 * guardian reads the grades on the child's report cards through the same
	 * reverse join and behind the same lifecycle filter as parentReportCards,
	 * so a draft or a card in review never reaches her. The columns are the
	 * readable copies (period name, one line per subject), never the nested
	 * subjectGrades with its uuids, and no pupil tracking (Cito) result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-parent-report-card-grades/specs/portal-contribution/spec.md#requirement-the-parent-audience-reads-the-grades-on-the-childs-published-report-cards
	 */
	public function testParentReadsTheGradesOnPublishedReportCards(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);
		$byId = array_column($manifest['collections'], null, 'id');
		$grades = $byId['parentReportCardGrades'] ?? null;

		$this->assertIsArray($grades, 'parentReportCardGrades collection MUST exist');
		$this->assertSame('report-card', $grades['schema']);
		$this->assertSame(['lifecycle' => 'published-to-parents'], $grades['filter']);
		$this->assertSame($byId['parentReportCards']['filter'], $grades['filter'], 'the same lifecycle filter as parentReportCards');
		$this->assertSame($byId['parentReportCards']['via'], $grades['via'], 'the same reverse join as every parent read');
		$this->assertSame('substantial', $grades['minTrust']);
		$this->assertTrue($grades['listable']);
		$this->assertSame(['learnerRef', 'periodName', 'gradeLines'], $grades['fields']);
		$this->assertSame(
			[
				['field' => 'periodName', 'label' => 'Period'],
				['field' => 'gradeLines', 'label' => 'Grades'],
			],
			$grades['columns']
		);
		$this->assertNotContains('subjectGrades', $grades['fields'], 'the nested grades read as uuids and bare numbers in the portal');

		// Pupil tracking results are not report card grades: no parent
		// collection reads lvs-result.
		$this->assertNotContains('lvs-result', array_column($manifest['collections'], 'schema'));

	}//end testParentReadsTheGradesOnPublishedReportCards()

	/**
	 * parentChildren matches `learner-profile` DIRECTLY — `guardianRefs`
	 * (array, on the schema being read) containing the guardian's own
	 * subjectRef. It carries NO `via` (no cross-object hop is
	 * needed), and exposes the full co-guardian group plus current
	 * beeldmateriaal consent state.
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-exposes-per-child-and-per-guardian-group-directory-data-req-pcon-006
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-guardian-with-two-children-sees-a-directory-naming-both
	 */
	public function testParentChildrenCollectionMatchesDirectly(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);
		$byId = array_column($manifest['collections'], null, 'id');
		$children = $byId['parentChildren'] ?? null;

		$this->assertIsArray($children, 'parentChildren collection MUST exist');
		$this->assertArrayNotHasKey('via', $children, 'parentChildren MUST NOT declare a via join — no cross-object hop is needed');
		$this->assertSame('learniq', $children['register']);
		$this->assertSame('learner-profile', $children['schema']);
		$this->assertSame('guardianRefs', $children['scopeField']);
		$this->assertSame('guardianRef', $children['scopeClaim']);
		$this->assertSame('substantial', $children['minTrust']);
		$this->assertSame(
			['givenName', 'familyName', 'groupLabel', 'teacherName', 'teacherRef', 'guardianRefs', 'schoolId', 'beeldmateriaalConsent', 'beeldmateriaalConsentReviewDueAt'],
			$children['fields']
		);

	}//end testParentChildrenCollectionMatchesDirectly()

	/**
	 * Every parent read collection carries the reverse / scope-value `via` join
	 * with EXACTLY the reader's contract keys — `{register, schema, scopeField,
	 * targetField, match}` — and `match: 'scopeField'`. The join resolves the
	 * guardian's children through `learner-profile.guardianRefs` and collects
	 * each child profile's own OR object UUID (`id`), which the outer records
	 * match on their own `learnerRef`. Invented keys (`matchField`/`selectField`)
	 * would fail portaliq's `isValidVia()` fail-closed — so pin the exact set.
	 *
	 * @return void
	 */
	public function testParentCollectionsUseReverseScopeValueVia(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);

		// parentChildren is deliberately excluded — it matches learner-profile
		// directly (see testParentChildrenCollectionMatchesDirectly), the one
		// parent collection with no cross-object hop and therefore no via.
		// parentSchools is the one forward join: the schools whose OWN id a
		// child names in schoolId (guardian-reports-and-documents).
		$reverseJoinedCollections = array_filter(
			$manifest['collections'],
			static fn ($c) => in_array($c['id'], ['parentChildren', 'parentSchools'], true) === false
		);
		$schools = array_column($manifest['collections'], null, 'id')['parentSchools'];
		$this->assertSame(['guardianRefs', 'schoolId', 'id'], [$schools['via']['scopeField'], $schools['via']['targetField'], $schools['via']['match']]);

		foreach ($reverseJoinedCollections as $collection) {
			$via = $collection['via'] ?? null;
			$this->assertIsArray($via, "parent collection '{$collection['id']}' must declare a via join");

			// The reader (PortalObjectReader::isValidVia) recognises EXACTLY these
			// keys; anything else (matchField/selectField) is ignored/fails closed.
			$this->assertSame(
				['register', 'schema', 'scopeField', 'targetField', 'match'],
				array_keys($via),
				"via keys must be exactly the reader's contract for '{$collection['id']}'"
			);

			$this->assertSame('learniq', $via['register']);
			$this->assertSame('learner-profile', $via['schema']);
			// The join row's field matched against the guardian scope value.
			$this->assertSame('guardianRefs', $via['scopeField']);
			// The child LearnerProfile's own object UUID — a normalised OR row
			// exposes it at top-level `id` (ObjectEntity::jsonSerialize sets
			// $object['id'] = $this->uuid), which is what learnerRef points at.
			// The school calendar joins on the child's school instead
			// (portal-parent-child-record).
			$school = in_array($collection['id'], ['parentSchoolEvents', 'parentSchoolCalendar'], true);
			$this->assertSame($school === true ? 'schoolId' : 'id', $via['targetField']);
			// Reverse mode: keep outer rows whose OWN scopeField is in the set.
			$this->assertSame('scopeField', $via['match']);

			// The outer collection's own scope field the reverse match reads:
			// the child's learnerRef, or for a conference round the list of
			// invited children (portal-parent-conference-booking).
			$expected = [
				'parentConferenceRounds' => 'invitedLearnerRefs',
				'parentHomework' => 'learnerRefs',
				// The lessons of her children's groups (wilgenboom/Detail "Om 13:15 uur heeft ze gym.").
				'parentLessons' => 'learnerRefs',
				'parentPermissionRequests' => 'learnerRefs',
				'parentSchoolEvents' => 'schoolId',
				'parentSchoolCalendar' => 'schoolId',
			][$collection['id']] ?? 'learnerRef';

			// A free conference time: the pupils who may book it (direct-conference-booking).
			if ($collection['id'] === 'parentConferenceFreeSlots') {
				$expected = 'eligibleLearnerRefs';
			}

			$this->assertSame($expected, $collection['scopeField']);
		}

	}//end testParentCollectionsUseReverseScopeValueVia()

	/**
	 * portal-contribution-guardian-audiences: the parent audience now ships
	 * `createExcuseRequest`, now that portaliq's writer cross-reference guard
	 * (portaliq#607, merged 2026-09-18) validates a client-supplied
	 * cross-reference against the subject's own `via`-derived scope. The
	 * load-bearing assertion is `scopeField`: it MUST be `submittedByRef`
	 * (who filed it), never `learnerRef` (which child it concerns) — stamping
	 * `learnerRef` from the guardian's own resolved UUID would silently write
	 * the guardian's UUID into the child-identifying field, the exact write
	 * IDOR shape this action was withheld to avoid before portaliq#607 landed.
	 * `via` MUST be byte-identical to the read collections' own reverse join
	 * (belt-and-braces per the lane's orchestrator instruction).
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-can-report-a-childs-absence-validated-against-the-callers-own-children-req-pcon-007
	 */
	public function testParentShipsCreateExcuseRequestValidatedAgainstOwnChildren(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);

		// The absence report, ending an open illness, then the three conference
		// actions (direct-conference-booking, absence-reports-seen-and-ended),
		// then the permission answer (permission-slips), then the leave request
		// (leave-requests-decided-by-the-school), then the application for a
		// place (capability-rows-say-what-they-do 2.2).
		$this->assertCount(expectedCount: 8, haystack: $manifest['actions']);
		$this->assertSame('reportRecovered', $manifest['actions'][1]['id']);
		$action = $manifest['actions'][0];

		$this->assertSame('createExcuseRequest', $action['id']);
		$this->assertSame('create', $action['type']);
		$this->assertSame('learniq', $action['register']);
		$this->assertSame('excuse-request', $action['schema']);
		$this->assertSame('submittedByRef', $action['scopeField'], 'scopeField MUST be submittedByRef, never learnerRef');
		$this->assertSame('guardianRef', $action['scopeClaim']);
		$this->assertSame('substantial', $action['minTrust']);
		$this->assertContains('learnerRef', $action['fields'], 'the guardian MUST supply which child the excuse concerns');

		// Drift pin: the create action's via MUST be the exact reverse-join
		// descriptor every parent read collection already uses — the same
		// scope the guardian's supplied learnerRef is validated against.
		$readCollectionVia = $manifest['collections'][1]['via'] ?? null;
		$this->assertIsArray($readCollectionVia, 'a reverse-joined read collection must exist to compare against');
		$this->assertSame($readCollectionVia, $action['via'], "the create action's via MUST match the read collections' via exactly");

	}//end testParentShipsCreateExcuseRequestValidatedAgainstOwnChildren()

	/**
	 * The praktijkopleider manifest carries a single direct-scoped BpvPlacement read
	 * collection (praktijkopleiderId == subjectRef), field-projected to drop
	 * schoolCoachId and leerbedrijfVerification.raw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-praktijkopleider-portal-access-is-a-direct-scope-portalcontributionprovider-audience
	 */
	public function testPraktijkopleiderManifestShape(): void {
		$manifest = $this->provider->getContribution(self::PRAKTIJKOPLEIDER_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertSame('Learniq', $manifest['label']);
		// One notice: the school coach's reminder of waiting hours (bpv-coach-today-and-placement-board T5).
		$this->assertSame(expected: ['placement.hours-reminder'], actual: array_column($manifest['notifications'], 'ruleKey'));

		$collections = $manifest['collections'];
		// Her placements, the portfolios shared with her, the assessments she
		// wrote (site-workplace-trainer-portal-design) and the weeks of hours
		// waiting for her (internship-hours), and her students by name
		// (site-workplace-trainer-portal-design T1), and the visit dates
		// waiting for her answer (bpv-coach-today-and-placement-board T3).
		$this->assertSame(
			['poBpvPlacements', 'poSharedPortfolios', 'poWerkprocesAssessments', 'poHourWeeks', 'poLearners', 'poBpvVisits'],
			array_column($collections, 'id')
		);
		$collection = $collections[0];

		$this->assertSame('poBpvPlacements', $collection['id']);
		$this->assertSame('learniq', $collection['register']);
		$this->assertSame('bpv-placement', $collection['schema']);
		// Direct match — not a reverse `via` join like `parent`.
		$this->assertSame('practicalTrainerId', $collection['scopeField']);
		$this->assertSame('practicalTrainerId', $collection['scopeClaim']);
		$this->assertArrayNotHasKey('via', $collection);
		$this->assertSame('low', $collection['minTrust']);

		foreach (['schoolCoachId', 'trainingCompanyVerification', 'leerbedrijfVerification.raw'] as $forbidden) {
			$this->assertNotContains($forbidden, $collection['fields']);
		}

	}//end testPraktijkopleiderManifestShape()

	/**
	 * eportfolio: the praktijkopleider audience gains exactly one new collection,
	 * `poSharedPortfolios` — direct-matched over `portfolio-share`
	 * (`sharedWithPraktijkopleiderId == subject.subjectRef`), mirroring `poBpvPlacements`'s
	 * shape, filtered to `lifecycle: active` so a revoked share resolves no rows. No change to
	 * the existing `poBpvPlacements` collection.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-bpv-praktijkopleider-and-external-assessor-sharing-reuse-the-adr-046-portal-audience-mechanism
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-praktijkopleider-reads-a-portfolio-shared-with-them-field-projected
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-revoked-share-stops-resolving-in-either-audience
	 */
	public function testPraktijkopleiderGainsSharedPortfoliosCollection(): void {
		$manifest = $this->provider->getContribution(self::PRAKTIJKOPLEIDER_SUBJECT);
		$collection = $manifest['collections'][1];

		$this->assertSame('poSharedPortfolios', $collection['id']);
		$this->assertSame('learniq', $collection['register']);
		$this->assertSame('portfolio-share', $collection['schema']);
		$this->assertSame('sharedWithPracticalTrainerId', $collection['scopeField']);
		$this->assertSame('practicalTrainerId', $collection['scopeClaim']);
		$this->assertArrayNotHasKey('via', $collection);
		// A revoked share must resolve no rows.
		$this->assertSame(['lifecycle' => 'active'], $collection['filter']);
		$this->assertContains('portfolioId', $collection['fields']);
		$this->assertContains('entryIds', $collection['fields']);

	}//end testPraktijkopleiderGainsSharedPortfoliosCollection()

	/**
	 * eportfolio: `external-assessor` mirrors `poSharedPortfolios`'s shape exactly, scoped by
	 * `sharedWithExternalAssessorId` instead, and ships zero create-actions (read-only per the
	 * brief).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-bpv-praktijkopleider-and-external-assessor-sharing-reuse-the-adr-046-portal-audience-mechanism
	 * @spec openspec/specs/eportfolio/spec.md#scenario-an-external-assessor-sees-only-the-selected-entries-not-the-whole-portfolio
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-revoked-share-stops-resolving-in-either-audience
	 */
	public function testExternalAssessorManifestShape(): void {
		$manifest = $this->provider->getContribution(self::EXTERNAL_ASSESSOR_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertSame('Learniq', $manifest['label']);
		$this->assertSame([], $manifest['notifications']);
		// Read-only — zero create-actions.
		// Read-only apart from the assessment he is assigned to, through learniq's own endpoint.
		$this->assertSame(expected: ['assessPracticalExam', 'signPracticalExam'], actual: array_column($manifest['actions'], 'id'));
		$this->assertSame('endpoint-forward', $manifest['actions'][0]['type']);
		$this->assertSame('/apps/learniq/api/portal/practical-exam-assessments', $manifest['actions'][0]['endpoint']);
		$this->assertSame('externalAssessorId', $manifest['actions'][0]['subjectField']);
		$this->assertNotContains('assessorName', $manifest['actions'][0]['fields']);
		$this->assertNotContains('assuranceLevel', $manifest['actions'][0]['fields']);

		$collections = $manifest['collections'];
		// The shares, then the entries those shares open: selected, or a whole portfolio (site-external-assessor-portal-design T3).
		$this->assertSame(['eaSharedPortfolios', 'eaSharedPortfolioEntries', 'eaWholePortfolioEntries', 'eaExams'], array_column($collections, 'id'));

		// His exams come from his own assignments, and only live ones (practical-exam-assessment).
		$exams = array_column($collections, null, 'id')['eaExams'];
		$this->assertSame('exam-assessor-assignment', $exams['schema']);
		$this->assertSame('externalAssessorId', $exams['scopeField']);
		$this->assertSame('externalAssessorId', $exams['scopeClaim']);
		$this->assertSame(['lifecycle' => 'assigned'], $exams['filter']);
		$this->assertSame(
			expected: ['sittingStartsAt', 'learnerName', 'examTitle', 'sittingRoom', 'role'],
			actual: array_column(array: $exams['columns'], column_key: 'field')
		);
		foreach (array_column($exams['columns'], 'field') as $field) {
			$this->assertContains($field, $exams['fields'], $field);
		}
		$collection = $collections[0];

		$this->assertSame('eaSharedPortfolios', $collection['id']);
		$this->assertSame('learniq', $collection['register']);
		$this->assertSame('portfolio-share', $collection['schema']);
		$this->assertSame('sharedWithExternalAssessorId', $collection['scopeField']);
		$this->assertSame('externalAssessorId', $collection['scopeClaim']);
		$this->assertArrayNotHasKey('via', $collection);
		// A revoked share must resolve no rows.
		$this->assertSame(['lifecycle' => 'active'], $collection['filter']);
		$this->assertContains('portfolioId', $collection['fields']);
		$this->assertContains('entryIds', $collection['fields']);

	}//end testExternalAssessorManifestShape()

	/**
	 * Both praktijkopleider create-actions are `type: create`, direct-scope-stamped from
	 * `subject.subjectRef` (never the request body), `minTrust: substantial`, and whitelist
	 * only placement/kwalificatiedossier/beoordeling/signature-evidence fields — never a
	 * staff decision or an already-published grade/status field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-praktijkopleider-portal-actions-never-trust-client-supplied-identity
	 */
	public function testPraktijkopleiderActionsAreDirectScopeStampedAndWhitelisted(): void {
		$manifest = $this->provider->getContribution(self::PRAKTIJKOPLEIDER_SUBJECT);
		$actions = $manifest['actions'];

		$this->assertSame(
			['createWerkprocesAssessment', 'approveHourWeek', 'answerBpvVisit', 'signPraktijkovereenkomst'],
			array_column($actions, 'id')
		);
		$byId = array_column($actions, null, 'id');

		// an-invited-trainer-may-assess: the assessment posts to learniq's own
		// endpoint, because only a forward carries the sign-in level, and an
		// invited trainer may assess.
		$assessment = $byId['createWerkprocesAssessment'];
		$this->assertSame('endpoint-forward', $assessment['type']);
		$this->assertSame('/apps/learniq/api/portal/werkproces-assessments', $assessment['endpoint']);
		$this->assertSame('POST', $assessment['method']);
		$this->assertArrayNotHasKey('schema', $assessment);
		$this->assertSame('practicalTrainerId', $assessment['subjectField']);
		$this->assertSame('practicalTrainerId', $assessment['scopeClaim']);
		$this->assertSame('low', $assessment['minTrust']);
		$this->assertSame(
			[
				'bpvPlacementId',
				'curriculumPlanId',
				'componentId',
				'kwalificatiedossierCode',
				'coreTaskCode',
				'werkprocesCode',
				'werkprocesLabel',
				'competencyId',
				'assessment',
				'notes',
			],
			$assessment['fields']
		);
		// Who assessed and how sure the school is are never client-writable.
		foreach (['assessorId', 'assessorName', 'assessorCompany', 'assessorCompanyKvkNumber', 'assuranceLevel'] as $server) {
			$this->assertNotContains($server, $assessment['fields'], $server);
		}

		// internship-hours: approving a week is her word about a student's
		// record, like an assessment, so it takes the same route and the same
		// floor. The hours she approves and her note are hers to send; who
		// approved, when, and how sure the school is are not.
		$approval = $byId['approveHourWeek'];
		$this->assertSame('endpoint-forward', $approval['type']);
		$this->assertSame('/apps/learniq/api/portal/hour-weeks/approve', $approval['endpoint']);
		$this->assertSame('POST', $approval['method']);
		// The schema only shapes the inputs: `hoursApproved` is a number.
		$this->assertSame(expected: 'bpv-hour-week', actual: $approval['schema']);
		$this->assertSame('practicalTrainerId', $approval['subjectField']);
		$this->assertSame('practicalTrainerId', $approval['scopeClaim']);
		$this->assertSame('low', $approval['minTrust']);
		// bpv-hours-per-day: a return names the day and asks the question.
		$this->assertSame(['hourWeekId', 'outcome', 'hoursApproved', 'note', 'returnedDate', 'question'], $approval['fields']);
		foreach (['approvedBy', 'approvedByName', 'approvedAt', 'assuranceLevel', 'lifecycle', 'hoursSubmitted', 'learnerRef'] as $server) {
			$this->assertNotContains($server, $approval['fields'], $server);
		}

		// bpv-coach-today-and-placement-board T3: she answers a proposed visit
		// date through learniq's endpoint. The visit and her answer are hers to
		// send; the planned moment and the state are the server's.
		$visit = $byId['answerBpvVisit'];
		$this->assertSame('endpoint-forward', $visit['type']);
		$this->assertSame('/apps/learniq/api/portal/bpv-visits/answer', $visit['endpoint']);
		$this->assertSame('practicalTrainerId', $visit['subjectField']);
		$this->assertSame('practicalTrainerId', $visit['scopeClaim']);
		$this->assertSame(['bpvVisitId', 'outcome', 'trainerResponse'], $visit['fields']);
		foreach (['plannedAt', 'lifecycle', 'practicalTrainerId', 'schoolCoachId'] as $server) {
			$this->assertNotContains($server, $visit['fields'], $server);
		}

		// Since an-invited-trainer-may-activate-a-placement an invited trainer
		// may sign the POK (Ruben, 25 November 2026). It posts to learniq's own
		// endpoint, because only a forward carries the sign-in level, and the
		// form sends only the agreement: who signed, in which role, when, how
		// and how surely are the server's.
		$signature = $byId['signPraktijkovereenkomst'];
		$this->assertSame(expected: 'endpoint-forward', actual: $signature['type']);
		$this->assertSame(expected: '/apps/learniq/api/portal/pok-signatures', actual: $signature['endpoint']);
		$this->assertSame(expected: 'POST', actual: $signature['method']);
		$this->assertArrayNotHasKey(key: 'schema', array: $signature);
		$this->assertSame(expected: 'practicalTrainerId', actual: $signature['subjectField']);
		$this->assertSame('practicalTrainerId', $signature['scopeClaim']);
		$this->assertSame(expected: 'low', actual: $signature['minTrust']);
		$this->assertSame(expected: ['subjectId'], actual: $signature['fields']);
		foreach (['signerRole', 'subjectVersion', 'assuranceLevel', 'method'] as $server) {
			$this->assertNotContains(needle: $server, haystack: $signature['fields'], message: $server);
		}

		// Neither action lets the client set a staff/grade/status field.
		foreach (['assessorId', 'signerId', 'lifecycle', 'signedAt'] as $forbidden) {
			$this->assertNotContains($forbidden, $assessment['fields']);
			$this->assertNotContains($forbidden, $signature['fields']);
		}

	}//end testPraktijkopleiderActionsAreDirectScopeStampedAndWhitelisted()

	/**
	 * Register-drift pin: every schema slug, scope field, whitelisted field and
	 * `via` scope-field the manifest references MUST exist in the shipped
	 * learniq_register.json — proving the `portal-identity` refs are present and
	 * that no register rename silently broke the portal. Covers the parent
	 * reverse-join collections too (their via `scopeField` is `guardianRefs` on
	 * `learner-profile`; `targetField` is the OR object-identity token `id`, not
	 * a schema property, so it is checked against the identity tokens).
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-submissions-are-scoped-by-one-learnerref
	 */
	public function testManifestMatchesRegisterSchemas(): void {
		$registerPath = __DIR__ . '/../../../lib/Settings/learniq_register.json';
		$this->assertFileExists($registerPath);

		$register = json_decode((string)file_get_contents($registerPath), true);
		$this->assertIsArray($register);

		// Build slug => property-names map from the register.
		$propsBySlug = [];
		foreach (($register['components']['schemas'] ?? []) as $schema) {
			$slug = $schema['slug'] ?? null;
			if ($slug !== null) {
				$propsBySlug[$slug] = array_keys($schema['properties'] ?? []);
			}
		}

		// The portal-identity refs MUST exist (the change this provider depends on).
		$this->assertContains('learnerRef', $propsBySlug['grade-entry'] ?? []);
		$this->assertContains('learnerRefs', $propsBySlug['submission'] ?? []);
		$this->assertContains('learnerRef', $propsBySlug['submission'] ?? []);
		$this->assertContains('submittedByRef', $propsBySlug['excuse-request'] ?? []);
		$this->assertContains('guardianRefs', $propsBySlug['learner-profile'] ?? []);

		// Portal-contribution-guardian-audiences: the parentChildren
		// collection's whitelisted fields.
		$this->assertContains('beeldmateriaalConsent', $propsBySlug['learner-profile'] ?? []);
		$this->assertContains('beeldmateriaalConsentReviewDueAt', $propsBySlug['learner-profile'] ?? []);

		// The bpv-praktijkovereenkomst refs the praktijkopleider audience depends on.
		$this->assertContains('practicalTrainerId', $propsBySlug['bpv-placement'] ?? []);
		$this->assertContains('assessorId', $propsBySlug['werkproces-assessment'] ?? []);
		$this->assertContains('signerId', $propsBySlug['pok-signature'] ?? []);

		// The eportfolio refs the poSharedPortfolios/eaSharedPortfolios collections depend on.
		$this->assertContains('sharedWithPracticalTrainerId', $propsBySlug['portfolio-share'] ?? []);
		$this->assertContains('sharedWithExternalAssessorId', $propsBySlug['portfolio-share'] ?? []);
		$this->assertContains('portfolioId', $propsBySlug['portfolio-share'] ?? []);
		$this->assertContains('entryIds', $propsBySlug['portfolio-share'] ?? []);

		// All four audiences are served; each yields a manifest.
		foreach (
			[
				self::STUDENT_SUBJECT,
				self::PARENT_SUBJECT,
				self::PRAKTIJKOPLEIDER_SUBJECT,
				self::EXTERNAL_ASSESSOR_SUBJECT,
			] as $subject
		) {
			$manifest = $this->provider->getContribution($subject);
			$this->assertIsArray($manifest);

			foreach (($manifest['collections'] ?? []) as $collection) {
				$slug = $collection['schema'];
				$this->assertArrayHasKey($slug, $propsBySlug, "manifest schema '$slug' missing from register");
				$props = $propsBySlug[$slug];

				// A forward join (match: id) compares the row's own identity token.
				// A forward join (match: id, or no match at all) compares the row's own identity token.
				$identity = [];
				if (isset($collection['via']) === true && in_array(($collection['via']['match'] ?? 'id'), ['id'], true) === true) {
					$identity = ['id'];
				}
				$this->assertContains($collection['scopeField'], array_merge($props, $identity), "scopeField on '$slug' not in register");
				foreach (($collection['fields'] ?? []) as $field) {
					$this->assertContains($field, $props, "field '$field' on '$slug' not in register");
				}

				if (isset($collection['via']) === true) {
					$via = $collection['via'];
					$viaSlug = $via['schema'];
					$this->assertArrayHasKey($viaSlug, $propsBySlug, "via schema '$viaSlug' missing from register");
					// The via's join scope field (guardianRefs) MUST be a real
					// property on the via schema — this is the drift-detectable ref.
					$this->assertContains(
						$via['scopeField'],
						$propsBySlug[$viaSlug],
						"via scopeField '{$via['scopeField']}' not in register schema '$viaSlug'"
					);
					// The via's targetField is either a schema property OR the OR
					// object-identity token ('id'/'uuid') the normalised row
					// exposes — never an invented key.
					$this->assertContains(
						$via['targetField'],
						array_merge($propsBySlug[$viaSlug], ['id', 'uuid']),
						"via targetField '{$via['targetField']}' is neither a register property on '$viaSlug' nor an identity token"
					);
				}
			}

			foreach (($manifest['actions'] ?? []) as $action) {
				// An endpoint-forward action writes nothing itself: its fields
				// are the body of a learniq endpoint, not register properties
				// (checked in testStudentTestsIsATimedTask).
				if (($action['type'] ?? '') === 'endpoint-forward') {
					continue;
				}

				$slug = $action['schema'];
				$this->assertArrayHasKey($slug, $propsBySlug, "action schema '$slug' missing from register");
				$props = $propsBySlug[$slug];
				$this->assertContains($action['scopeField'], $props, "action scopeField on '$slug' not in register");
				foreach (($action['fields'] ?? []) as $field) {
					$this->assertContains($field, $props, "action field '$field' on '$slug' not in register");
				}
			}
		}

	}//end testManifestMatchesRegisterSchemas()
	/**
	 * A guardian books a parent-teacher conversation: the booking is scoped
	 * to the guardian's own claim, names only their own child (portaliq
	 * cross reference over learner-profile.guardianRefs) and whitelists only
	 * the round, the child and a note.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
	 */
	public function testParentBooksAConferenceForTheirOwnChildOnly(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);
		$actions = array_column($manifest['actions'], null, 'id');
		$booking = $actions['createConferenceSignup'];

		$this->assertSame('conference-signup', $booking['schema']);
		$this->assertSame('guardianRef', $booking['scopeField']);
		$this->assertSame('guardianRef', $booking['scopeClaim']);
		$this->assertSame('substantial', $booking['minTrust']);
		$this->assertSame(['conferenceRoundId', 'learnerRef', 'notes'], $booking['fields']);
		$this->assertSame(
			['register' => 'learniq', 'schema' => 'learner-profile', 'scopeField' => 'guardianRefs', 'scopeClaim' => 'guardianRef', 'required' => true],
			$booking['crossRefs']['learnerRef']
		);
		$this->assertSame($booking['crossRefs'], $actions['createExcuseRequest']['crossRefs']);

		$rounds = array_column($manifest['collections'], null, 'id')['parentConferenceRounds'];
		$this->assertSame(['lifecycle' => 'booking-open'], $rounds['filter']);
	}//end testParentBooksAConferenceForTheirOwnChildOnly()
	/**
	 * The student contribution tells portaliq where her own school and
	 * groups are, so the school's events reach the pupil herself; the
	 * school collection reads only her own profile's schoolId.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-contribution-declares-the-pupils-own-audience
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-fenna-reads-the-evening-of-her-school
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-her-own-school-is-all-she-reads
	 */
	public function testTheStudentContributionDeclaresHerOwnAudience(): void {
		$manifest = $this->provider->getContribution(subject: self::STUDENT_SUBJECT);
		$collections = array_column($manifest['collections'], null, 'id');

		$this->assertSame(expected: ['collection' => 'studentOwnSchool', 'field' => 'schoolId'], actual: $manifest['learnerAudience']['school']);
		$this->assertSame(expected: ['collection' => 'studentEnrolments', 'field' => 'cohortId'], actual: $manifest['learnerAudience']['groups']);

		$school = $collections['studentOwnSchool'];
		$this->assertSame(expected: 'learner-profile', actual: $school['schema']);
		$this->assertSame(expected: 'learnerRef', actual: $school['scopeClaim']);
		$this->assertSame(expected: ['enrolment', 'learnerRef'], actual: [$school['via']['schema'], $school['via']['scopeField']]);
		$this->assertFalse(condition: $school['listable']);
		$this->assertSame(expected: ['schoolId'], actual: $school['fields']);

		$this->assertSame(expected: 'learnerRef', actual: $collections['studentEnrolments']['scopeField']);
		$this->assertContains(needle: 'cohortId', haystack: $collections['studentEnrolments']['fields']);
	}//end testTheStudentContributionDeclaresHerOwnAudience()

	/**
	 * The parent contribution tells portaliq which collections give the
	 * guardian's news audience, and each named collection exists.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/portal-contribution/spec.md
	 */
	public function testParentDeclaresTheNewsAudience(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);
		$ids = array_column($manifest['collections'], 'id');

		$this->assertSame('parentChildren', $manifest['guardianAudience']['children']);
		$this->assertSame('schoolId', $manifest['guardianAudience']['schoolField']);
		$this->assertContains($manifest['guardianAudience']['children'], $ids);
		$this->assertContains($manifest['guardianAudience']['groups']['collection'], $ids);
	}//end testParentDeclaresTheNewsAudience()

	/**
	 * The guardian reads the group's name, not its uuid. Portaliq leaves a
	 * uuid out of a cell, so a `cohortId` column read empty. The column reads
	 * the enrolment's own readable copy, `cohortName` (ReadableCopyStamp), so
	 * the guardian reads nothing beyond their child's own enrolments; the
	 * news audience still matches on `cohortId`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/parent-groups-read-by-name/specs/portal-contribution/spec.md#requirement-the-guardian-reads-the-name-of-the-childs-group
	 */
	public function testParentGroupColumnReadsTheGroupName(): void {
		$manifest = $this->provider->getContribution(self::PARENT_SUBJECT);
		$groups = array_column($manifest['collections'], null, 'id')['parentGroupMemberships'];

		$this->assertSame([['field' => 'cohortName', 'label' => 'Group']], $groups['columns']);
		$this->assertSame(['learnerRef', 'cohortId', 'cohortName'], $groups['fields']);
		$this->assertSame('enrolment', $groups['schema']);
		$this->assertSame('cohortId', $manifest['guardianAudience']['groups']['field']);

		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$enrolment = array_column($register['components']['schemas'], null, 'slug')['enrolment'];
		$this->assertSame('string', $enrolment['properties']['cohortName']['type']);
		$this->assertArrayNotHasKey('format', $enrolment['properties']['cohortName']);
	}//end testParentGroupColumnReadsTheGroupName()

	/**
	 * The pupil's grades read as subject, date and grade, never as field keys
	 * (portal proof run 1, defect 10). Every column is a projected field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-pages-use-the-words-of-the-boards
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-grades-table-has-readable-headers
	 */
	public function testStudentGradesHaveReadableColumns(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$grades = array_column($manifest['collections'], null, 'id')['studentGrades'];

		$this->assertSame(
			[
				['field' => 'courseName', 'label' => 'Subject'],
				['field' => 'gradedAt', 'label' => 'Date', 'render' => 'date'],
				['field' => 'value', 'label' => 'Grade'],
			],
			$grades['columns']
		);
		foreach ($grades['columns'] as $column) {
			$this->assertContains($column['field'], $grades['fields']);
		}
	}//end testStudentGradesHaveReadableColumns()

	/**
	 * The BPV hours page is in the student's menu as "BPV and hours", and a
	 * week the trainer sent back reads "Sent back", not "Rejected"
	 * (portal proof run 1, defects 12 and 13).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-pages-use-the-words-of-the-boards
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-sent-back-week-says-so
	 */
	public function testHoursPageIsInTheMenuAndASentBackWeekSaysSo(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$pages = array_column($manifest['pages'], null, 'id');

		$this->assertSame('BPV and hours', $pages['studentHourWeeks']['label']);
		$this->assertArrayNotHasKey('menu', $pages['studentHourWeeks']);

		$weeks = array_column($manifest['collections'], null, 'id')['studentHourWeeks'];
		$status = array_column($weeks['columns'], null, 'field')['lifecycle'];
		$this->assertSame('Sent back', $status['valueLabels']['rejected']);
	}//end testHoursPageIsInTheMenuAndASentBackWeekSaysSo()

	/**
	 * A returned week's message carries "Uren aanpassen": the inbox
	 * collection reads the week's server-written link, and the hours page it
	 * opens holds the day form (bpv-hours-per-day T3).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
	 */
	public function testAReturnedWeekMessageLinksToTheDayForm(): void {
		$manifest = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$returned = array_column($manifest['collections'], null, 'id')['studentReturnedHours'];
		self::assertSame(expected: 'returnAction', actual: $returned['actionField']);
		self::assertContains(needle: 'returnAction', haystack: $returned['fields']);

		$page = array_column($manifest['pages'], null, 'id')['studentHourWeeks'];
		self::assertStringStartsWith(prefix: '/mijn/learniq/' . $page['id'] . '/', string: (new HourReturnSubject())->linkFor(weekId: 'w1')['href']);
		self::assertContains(needle: ['type' => 'action', 'action' => 'writeHourDay'], haystack: $page['blocks']);
		self::assertContains(needle: 'writeHourDay', haystack: array_column($manifest['actions'], 'id'));
	}//end testAReturnedWeekMessageLinksToTheDayForm()

	/**
	 * The placement reads in words (no "Period From" or "Lifecycle State"),
	 * its status labels cover the schema's states, and its page shows the
	 * hours bar under where it stands (REPORT-2, item 8).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/placement-and-bookings-follow-the-boards/specs/portal-contribution/spec.md#requirement-the-placement-page-reads-in-words-and-shows-the-hours
	 */
	public function testThePlacementReadsInWordsAndShowsTheHours(): void {
		$manifest  = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$placement = array_column($manifest['collections'], null, 'id')['studentBpvPlacements'];
		foreach ($placement['fields'] as $field) {
			if ($field === 'learnerRef') {
				continue;
			}

			self::assertArrayHasKey($field, $placement['fieldConfigs'], $field . ' has a label');
		}

		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$schema   = array_column($register['components']['schemas'], null, 'slug')['bpv-placement'];
		self::assertSame($schema['properties']['lifecycle']['enum'], array_keys($placement['fieldConfigs']['lifecycle']['valueLabels']));

		$page  = array_column($manifest['pages'], null, 'id')['studentBpvPlacements'];
		$types = array_column($page['blocks'], 'type');
		self::assertLessThan(array_search('kpi', $types, true), array_search('steps', $types, true), 'the hours bar sits under the steps');
		$steps = array_values(array_filter($page['blocks'], static fn (array $b): bool => $b['type'] === 'steps'));
		self::assertSame(['highlight', 'bars'], array_column($steps, 'display'), 'the next step as a card, then the bars');
	}//end testThePlacementReadsInWordsAndShowsTheHours()

	/**
	 * The placement page shows the agreements and her work processes, narrowed
	 * to the open placement; every column reads a projected field and every
	 * estimate has words (board-data-the-schemas-lacked).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-placement-page-shows-the-agreements-and-the-work-processes
	 */
	public function testThePlacementShowsItsAgreementsAndWorkProcesses(): void {
		$manifest    = $this->provider->getContribution(self::STUDENT_SUBJECT);
		$collections = array_column($manifest['collections'], null, 'id');
		foreach (['workdaysLabel', 'workplaceAddress', 'qualificationName', 'crebo'] as $field) {
			self::assertContains($field, $collections['studentBpvPlacements']['fields'], $field);
			self::assertArrayHasKey($field, $collections['studentBpvPlacements']['fieldConfigs'], $field);
		}

		$work = $collections['studentWorkProcesses'];
		self::assertSame(['werkproces-progress', 'learnerRef', false], [$work['schema'], $work['scopeField'], $work['listable']]);
		foreach ($work['columns'] as $column) {
			self::assertContains($column['field'], $work['fields']);
		}

		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$schema   = array_column($register['components']['schemas'], null, 'slug')['werkproces-progress'];
		self::assertSame(array_values(array_filter($schema['properties']['selfAssessment']['enum'])), array_keys($work['columns'][3]['valueLabels']));

		$page   = array_column($manifest['pages'], null, 'id')['studentBpvPlacements'];
		$blocks = array_column($page['blocks'], null, 'type');
		self::assertSame('Agreements', $blocks['detail']['label']);
		$table = array_values(array_filter($page['blocks'], static fn (array $b): bool => ($b['collection'] ?? '') === 'studentWorkProcesses'))[0];
		self::assertSame('bpvPlacementId', $table['recordField']);

		// "Je begeleiders" names the trainer as one name, "Petra Bakker" (portaliq dated-row-title-template).
		$supervisors = array_values(array_filter($page['blocks'], static fn (array $b): bool => ($b['collection'] ?? '') === 'studentTrainers'))[0];
		self::assertSame(expected: '{givenName} {familyName}', actual: $supervisors['titleTemplate']);
		self::assertSame(expected: ['givenName', 'familyName'], actual: $supervisors['titleFields']);
	}//end testThePlacementShowsItsAgreementsAndWorkProcesses()
}//end class
