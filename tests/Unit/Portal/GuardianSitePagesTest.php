<?php

/**
 * The guardian's and the pupil's pages and forms on the site.
 *
 * Asserted on the manifest learniq declares. Portaliq's own normalisers keep
 * every key used here on portaliq development (69de37c) and PR #1139; that was
 * checked by running these manifests through them, and the live check on the
 * site is the proof.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-lands-on-an-overview-of-one-child-at-a-time
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentLeaveRequests;
use OCA\Learniq\Portal\ParentPermissionSlips;
use OCA\Learniq\Portal\ParentSitePages;
use OCA\Learniq\Portal\PortalContributionProvider;
use OCA\Learniq\Portal\StudentPortalPages;
use OCA\Learniq\Portal\TrainerSitePages;
use PHPUnit\Framework\TestCase;

/**
 * Pages, menu marks and form declarations of the parent and student audiences.
 */
class GuardianSitePagesTest extends TestCase {

	/**
	 * One audience's manifest.
	 *
	 * @param string $audience The audience.
	 *
	 * @return array<string, mixed>
	 */
	private static function manifest(string $audience): array {
		return (new PortalContributionProvider())->getContribution(['audience' => $audience]);
	}//end manifest()

	/**
	 * One audience's pages by id.
	 *
	 * @param string $audience The audience.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function pages(string $audience): array {
		return array_column(self::manifest(audience: $audience)['pages'], null, 'id');
	}//end pages()

	/**
	 * One audience's actions by id.
	 *
	 * @param string $audience The audience.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function actions(string $audience): array {
		return array_column(self::manifest(audience: $audience)['actions'], null, 'id');
	}//end actions()

	/**
	 * The guardian lands on an overview that switches between her children,
	 * with open tasks first and only blocks whose references exist.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-sami-is-reported-sick-vera-is-at-school
	 */
	public function testTheGuardianOverviewIsHomeAndSwitchesChildren(): void {
		$manifest = self::manifest(audience: 'parent');
		$overview = self::pages(audience: 'parent')['parentOverview'];

		self::assertTrue($overview['home']);
		self::assertSame('My space', $overview['group']);
		// No child switcher: the board's overview is about both children (REPORT-2, item 4).
		self::assertArrayNotHasKey('records', $overview);
		// One task per child per open round, titled with the child's first name
		// (portaliq lookup-by-row-field); a child who has a time has no open row.
		self::assertSame('Pick a time for the parent-teacher conversation of {childName}', $overview['blocks'][1]['titleTemplate']);
		self::assertSame([(new ParentSitePages())->childNameLookup()], $overview['blocks'][1]['lookups']);
		self::assertArrayNotHasKey('excludeWhen', $overview['blocks'][1]);
		// An open permission request is the second kind of task, with its deadline (permission-slips T4).
		self::assertSame(expected: (new ParentPermissionSlips())->tasksBlock(), actual: $overview['blocks'][2]);
		// The permission slips continue the conversations' "Wat u nog moet doen": one heading on the board.
		self::assertSame(expected: 'Still to do', actual: $overview['blocks'][1]['label']);
		self::assertArrayNotHasKey(key: 'label', array: $overview['blocks'][2]);
		self::assertSame(expected: ['parentPermissionRequests', 'respondBy'], actual: [$overview['blocks'][2]['collection'], $overview['blocks'][2]['dueField']]);
		$events = array_values(array_filter($overview['blocks'][6]['sources'], static fn (array $src): bool => $src['collection'] === 'parentSchoolEvents'))[0];
		self::assertSame('description', $events['metaField'], 'the line under each tile');
		self::assertSame('parentOverview', $manifest['pages'][0]['id']);
		// The board's order (school-design wilgenboom MyOverview): greeting, the two kinds of task, a leave request the school
		// still decides (leave-requests-decided-by-the-school), the children, news, this month, the latest grades with
		// the link to the reports, and nothing else.
		self::assertSame(
			expected: ['greeting', 'tasks', 'tasks', 'collection', 'collection', 'news', 'calendar', 'collection', 'cta'],
			actual: array_column(array: $overview['blocks'], column_key: 'type')
		);
		self::assertSame(expected: (new ParentLeaveRequests())->overviewBlock(), actual: $overview['blocks'][3]);
		$grades = $overview['blocks'][7];
		self::assertSame(expected: (new ParentSitePages())->latestGradesBlock(), actual: $grades);
		self::assertSame(expected: ['parentGrades', 'Latest grades', 'value'], actual: [$grades['collection'], $grades['label'], $grades['statusField']]);
		$projected = array_column(array: $manifest['collections'], column_key: null, index_key: 'id')['parentGrades']['fields'];
		foreach (['learnerRef', 'courseName', 'methodName', 'value', 'gradedAt'] as $field) {
			self::assertContains(needle: $field, haystack: $projected, message: $field);
		}

		self::assertSame(expected: ['type' => 'cta', 'page' => 'parentChildren', 'label' => 'Reports'], actual: $overview['blocks'][8]);
		// Lane L2's greeting: `label` plus exactly one target.
		self::assertSame(['type' => 'greeting', 'label' => 'Report absent', 'action' => 'createExcuseRequest'], $overview['blocks'][0]);
		self::assertSame(['groupLabel'], $overview['blocks'][4]['subtitleFields']);
		// "Deze maand" is this month only, and a booked conversation reads as words with the teacher under it.
		self::assertSame('month', $overview['blocks'][6]['range']);
		$slots = array_values(array_filter($overview['blocks'][6]['sources'], static fn (array $src): bool => $src['collection'] === 'parentConferenceSlots'))[0];
		self::assertArrayNotHasKey('titleField', $slots);
		self::assertSame(['Parent-teacher conversation', 'teacherName'], [$slots['title'], $slots['metaField']]);
		self::assertSame(['type' => 'tasks', 'label' => 'Still to do', 'display' => 'highlight', 'collection' => 'parentConferenceInvitations', 'dueField' => 'bookingClosesAt', 'titleFields' => ['roundName'], 'buttonLabel' => 'Pick a time', 'dueInLine' => true], array_diff_key($overview['blocks'][1], ['lookups' => 1, 'titleTemplate' => 1]));
		self::assertSame(['parentChildren', 'cards'], [$overview['blocks'][4]['collection'], $overview['blocks'][4]['display']]);
		// The child's chip is derived from the guardian's own reports, every field it reads projected.
		$status = $overview['blocks'][4]['status'];
		self::assertSame(['parentExcuseRequests', 'Reported sick', 'At school'], [$status['collection'], $status['label'], $status['otherLabel']]);
		$reports = array_column($manifest['collections'], null, 'id')['parentExcuseRequests'];
		foreach ([$status['matchField'], $status['fromField'], $status['toField'], $status['only']['field']] as $field) {
			self::assertContains($field, $reports['fields'], $field);
		}
		self::assertSame('tiles', $overview['blocks'][6]['display']);
		$absence = self::pages(audience: 'parent')['parentAbsence'];
		$reports = array_values(array_filter($absence['blocks'], static fn (array $b): bool => ($b['collection'] ?? '') === 'parentExcuseRequests'))[0];
		self::assertSame(['rows', 'dateFrom', 'lifecycle', 'decidedBy'], [$reports['display'], $reports['dateField'], $reports['statusField'], $reports['statusNoteField']]);
		// "Sami · Ziek": the child's first name through the report's own learnerRef (portaliq #1408).
		self::assertSame(['childName', 'reasonKind'], $reports['titleFields']);
		self::assertSame(['as' => 'childName', 'collection' => 'parentChildren', 'rowField' => 'learnerRef', 'matchField' => 'id', 'valueField' => 'givenName'], $reports['lookups'][0]);
		$manifest = self::manifest(audience: 'parent');
		self::assertContains('learnerRef', array_column($manifest['collections'], null, 'id')['parentExcuseRequests']['fields']);

		$collections = array_column($manifest['collections'], null, 'id');
		$actionIds = array_column($manifest['actions'], 'id');
		foreach ($overview['blocks'] as $block) {
			if (isset($block['collection']) === true) {
				self::assertArrayHasKey($block['collection'], $collections);
			}

			if (isset($block['action']) === true) {
				self::assertContains($block['action'], $actionIds);
			}
		}

		// The task's due field, title and the lookup's row field are projected, or portaliq drops them.
		foreach (['bookingClosesAt', 'roundName', 'learnerRef'] as $field) {
			self::assertContains($field, $collections['parentConferenceInvitations']['fields'], $field);
		}
	}//end testTheGuardianOverviewIsHomeAndSwitchesChildren()

	/**
	 * The child's own page is listed once per child, the conversations once; every
	 * collection page keeps its route and leaves the menu.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-menu-names-each-child
	 */
	public function testTheGuardianMenuIsGroupedPerChild(): void {
		$pages = self::pages(audience: 'parent');
		// The absence page is one page for both children (board MyList).
		self::assertArrayNotHasKey('perRecord', $pages['parentAbsence']);
		self::assertSame('parentChildren', $pages['parentChildren']['perRecord']);
		self::assertSame('parentChildren', $pages['parentChildren']['record']['collection']);

		// The conversations are one menu item with the count of open rounds
		// (board wilgenboom/MijnOverzicht "Oudergesprekken 1"); the page opens on
		// the first child and switches between them.
		self::assertArrayNotHasKey('perRecord', $pages['parentConferences']);
		self::assertSame('parentChildren', $pages['parentConferences']['records']['collection']);

		self::assertSame('My space', $pages['parentCalendar']['group']);
		// The child's own page sits in "Mijn kinderen" with the group line under the name (lane L1).
		self::assertSame('My children', $pages['parentChildren']['group']);
		self::assertSame(['groupLabel'], $pages['parentChildren']['records']['subtitleFields']);
		// The child's name heads the child's page (board wilgenboom/Detail).
		self::assertSame('record', $pages['parentChildren']['record']['heading']);
		// The conversations page counts the rounds still open (lane L1 badge).
		self::assertSame('parentConferenceRounds', $pages['parentConferences']['badge']['collection']);
		foreach (['parentExcuseRequests', 'parentConferenceFreeSlots', 'parentConferenceSignups', 'parentGrades'] as $id) {
			self::assertFalse($pages[$id]['menu'], $id);
		}

		$conferences = array_column($pages['parentConferences']['blocks'], 'action');
		self::assertSame(['bookConferenceSlot', 'createConferenceSignup'], array_values(array_filter($conferences)));
	}//end testTheGuardianMenuIsGroupedPerChild()

	/**
	 * "Kies een tijd" requires the time, "Stuur uw voorkeur" the round, and
	 * the preference form asks for no time at all.
	 *
	 * @return void
	 */
	public function testTheTwoBookingFormsNameTheirRequiredFields(): void {
		$actions = self::actions(audience: 'parent');

		self::assertSame('Choose a time', $actions['bookConferenceSlot']['label']);
		self::assertSame(['learnerRef', 'slotId'], $actions['bookConferenceSlot']['requiredFields']);
		self::assertSame('Send your preference', $actions['createConferenceSignup']['label']);
		self::assertSame(['conferenceRoundId', 'learnerRef'], $actions['createConferenceSignup']['requiredFields']);
		self::assertNotContains('slotId', $actions['createConferenceSignup']['fields']);

		// portaliq keeps requiredFields only among the action's own fields.
		foreach (['bookConferenceSlot', 'createConferenceSignup'] as $id) {
			self::assertSame([], array_values(array_diff($actions[$id]['requiredFields'], $actions[$id]['fields'])), $id);
		}
	}//end testTheTwoBookingFormsNameTheirRequiredFields()

	/**
	 * The guardian says when in one question: "Wanneer?" fills the first and
	 * the last day, and an illness leaves the last day open
	 * (trainer-reads-whose-week-it-is T3, portaliq REQ-SDR-001).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-says-when-in-one-question
	 *
	 * @return void
	 */
	public function testTheGuardianSaysWhenInOneQuestion(): void {
		$action  = self::actions(audience: 'parent')['createExcuseRequest'];
		$configs = $action['fieldConfigs'];

		self::assertSame(expected: 'When?', actual: $configs['dateFrom']['label']);
		self::assertSame(expected: 'dateChoices', actual: $configs['dateFrom']['widget']);
		self::assertSame(expected: 'dateTo', actual: $configs['dateFrom']['rangeEnd']);
		self::assertSame(expected: ['field' => 'reasonKind', 'values' => ['illness']], actual: $configs['dateFrom']['openEndWhen']);
		// Both ends and the kind the open end reads are sent; the reason field stays.
		foreach (['dateFrom', 'dateTo', 'reasonKind', 'reason'] as $field) {
			self::assertContains(needle: $field, haystack: $action['fields'], message: $field);
		}

		// The open end is a real absence kind, and the register lets an illness go without a last day.
		$register = json_decode(json: (string) file_get_contents(filename: __DIR__.'/../../../lib/Settings/learniq_register.json'), associative: true);
		$kinds    = $register['components']['schemas']['ExcuseRequest']['properties']['reasonKind']['enum'];
		self::assertContains(needle: 'illness', haystack: $kinds);
		self::assertFalse(condition: $configs['dateTo']['required']);
	}//end testTheGuardianSaysWhenInOneQuestion()

	/**
	 * The absence form offers two cards and "Een andere reden", named days
	 * for both dates, and its own words for a missing last day.
	 *
	 * @return void
	 */
	public function testTheAbsenceFormUsesCardsAndNamedDays(): void {
		$configs = self::actions(audience: 'parent')['createExcuseRequest']['fieldConfigs'];

		self::assertSame('choices', $configs['reasonKind']['widget']);
		self::assertSame(['illness', 'medical-appointment'], $configs['reasonKind']['choiceOptions']);
		self::assertSame('Another reason', $configs['reasonKind']['otherLabel']);
		self::assertSame('dateChoices', $configs['dateFrom']['widget']);
		self::assertSame('dateChoices', $configs['dateTo']['widget']);
		// An illness may stay open until the child is better (absence-reports-seen-and-ended).
		self::assertFalse($configs['dateTo']['required']);
		self::assertSame('Ill and not better yet? Leave it empty and report better later.', $configs['dateTo']['help']);
		self::assertSame(['label' => 'From lesson hour', 'required' => false], $configs['fromLessonHour']);
		self::assertSame(['label' => 'To lesson hour', 'required' => false], $configs['toLessonHour']);

		// Every card is a real absence kind, so portaliq keeps it.
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$kinds = $register['components']['schemas']['ExcuseRequest']['properties']['reasonKind']['enum'];
		self::assertSame([], array_values(array_diff($configs['reasonKind']['choiceOptions'], $kinds)));
	}//end testTheAbsenceFormUsesCardsAndNamedDays()

	/**
	 * The child's page draws the latest report as a bar per subject, over
	 * fields the collection projects (portaliq drops a key whose field it does not).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-latest-report-reads-as-one-bar-per-subject
	 */
	public function testTheChildPageDrawsTheLatestReportAsBars(): void {
		$manifest = self::manifest(audience: 'parent');
		$page     = array_column($manifest['pages'], null, 'id')['parentChildren'];
		$bars     = array_values(array_filter($page['blocks'], static fn (array $b): bool => ($b['display'] ?? '') === 'bars'))[0];
		$rows     = array_column($manifest['collections'], null, 'id')['parentReportSubjectGrades'];

		self::assertSame(['parentReportSubjectGrades', 'learnerRef'], [$bars['collection'], $bars['recordField']]);
		foreach (['labelField', 'valueField', 'captionField', 'noteField'] as $key) {
			self::assertContains($bars[$key], $rows['fields'], $key);
		}

		self::assertSame('report-subject-grade', $rows['schema']);
		self::assertSame('learnerRef', $rows['scopeField']);
		self::assertSame('guardianRef', $rows['scopeClaim']);
	}//end testTheChildPageDrawsTheLatestReportAsBars()

	/**
	 * The absence form sums up the answers in one sentence and confirms what
	 * happens next (board MobileDetail: "U meldt: Sami is vandaag ziek.").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-absence-form-says-in-one-sentence-what-the-guardian-reports
	 */
	public function testTheAbsenceFormSumsUpAndConfirms(): void {
		$action = self::actions(audience: 'parent')['createExcuseRequest'];

		preg_match_all('/\{([A-Za-z]+)\}/', $action['summary']['template'], $named);
		self::assertSame([], array_diff($named[1], $action['fields']), 'the sentence names only fields of the form, or portaliq drops it');
		self::assertSame('ill', $action['summary']['phrases']['reasonKind']['illness']);
		self::assertSame([], array_diff(array_keys($action['summary']['phrases']['reasonKind']), ['illness', 'medical-appointment', 'family-circumstance', 'religious-observance', 'bereavement', 'other']));
		self::assertNotSame('', $action['confirmation']['title']);
	}//end testTheAbsenceFormSumsUpAndConfirms()

	/**
	 * The pupil lands on an overview with the work to hand in first, and the
	 * menu holds only Rooster, Inleveren, Cijfers, Toetsen, BPV en uren, Afwezig melden,
	 * Mentorgesprek and Documenten.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-sent-back-week-says-so
	 */
	public function testThePupilOverviewAndShortMenu(): void {
		$pages = self::pages(audience: 'student');
		$overview = $pages['studentOverview'];

		self::assertTrue($overview['home']);
		// The board's order (school-design vaartveld MyOverview): greeting with the first work to hand
		// in, today's timetable with the whole week, homework and tests as rows with "Alles van deze
		// week", a talk to book, grades, absence.
		self::assertSame(
			expected: ['greeting', 'tasks', 'calendar', 'cta', 'tasks', 'collection', 'cta', 'tasks', 'collection', 'cta', 'kpi'],
			actual: array_column($overview['blocks'], 'type')
		);
		$handIn = ['as' => 'handIn', 'collection' => 'studentSubmissions', 'matchField' => 'assignmentId', 'valueField' => 'lifecycle', 'fallback' => 'not-handed-in'];
		// The first work still to hand in, as the card under the greeting; handed-in work is no longer to do (portaliq REQ-SMO-025).
		self::assertSame(
			expected: ['studentHomework', 'highlight', 'dueAt', 1, [$handIn], ['lookup' => 'handIn', 'in' => ['submitted', 'late', 'returned']]],
			actual: [
				$overview['blocks'][1]['collection'],
				$overview['blocks'][1]['display'],
				$overview['blocks'][1]['dueField'],
				$overview['blocks'][1]['limit'],
				$overview['blocks'][1]['lookups'],
				$overview['blocks'][1]['excludeWhen'],
			]
		);
		self::assertArrayNotHasKey(key: 'label', array: $overview['blocks'][1]);
		self::assertSame(['timetable', 'day'], [$overview['blocks'][2]['display'], $overview['blocks'][2]['range']]);
		self::assertSame('studentSessions', $overview['blocks'][3]['page']);
		// On a placement workday without hours written: the card with the button to her hours (bpv-hours-per-day T4).
		self::assertSame(
			expected: [
				'studentBpvPlacements',
				'highlight',
				'Your hours for today have not been written yet',
				'Write today\'s hours',
				['weekdays' => 'workdays', 'doneDates' => 'hourDayDates', 'from' => 'periodFrom', 'until' => 'periodTo'],
			],
			actual: [
				$overview['blocks'][4]['collection'],
				$overview['blocks'][4]['display'],
				$overview['blocks'][4]['titleTemplate'],
				$overview['blocks'][4]['buttonLabel'],
				$overview['blocks'][4]['today'],
			]
		);
		// "Huiswerk en toetsen" as rows: the day and subject above the title, where her own work stands
		// as the pill, handed-in work included (homework-reads-where-her-work-stands).
		$homework = $overview['blocks'][5];
		self::assertSame(
			expected: ['studentHomework', 'Homework and tests', 'rows', ['title'], 'dueAt', ['courseName'], 'handIn', [$handIn], 4],
			actual: [
				$homework['collection'],
				$homework['label'],
				$homework['display'],
				$homework['titleFields'],
				$homework['overlineDateField'],
				$homework['overlineFields'],
				$homework['statusField'],
				$homework['lookups'],
				$homework['limit'],
			]
		);
		self::assertArrayNotHasKey(key: 'excludeWhen', array: $homework);
		self::assertSame(
			expected: ['not-handed-in' => 'Open', 'draft' => 'Open', 'submitted' => 'Handed in', 'late' => 'Handed in late', 'returned' => 'Marked'],
			actual: $homework['statusLabels']
		);
		self::assertSame(array_keys($homework['statusLabels']), array_keys($homework['statusTones']));
		self::assertSame(expected: ['studentHomework', 'All of this week'], actual: [$overview['blocks'][6]['page'], $overview['blocks'][6]['label']]);
		// Pupil-books-support-lessons-and-mentor-talks: her invitation links to the booking page.
		self::assertSame(
			expected: ['studentConferenceInvitations', 'Choose a time'],
			actual: [$overview['blocks'][7]['collection'], $overview['blocks'][7]['buttonLabel']]
		);
		// The mentor talk reads under the homework, without a heading or an empty state of its own.
		self::assertArrayNotHasKey(key: 'label', array: $overview['blocks'][7]);
		self::assertSame(expected: ['studentGrades', 3], actual: [$overview['blocks'][8]['collection'], $overview['blocks'][8]['limit']]);
		// "Laatste cijfers" as rows: the subject, the test under it, the grade on the right (board vaartveld/MyOverview).
		self::assertSame(
			expected: ['rows', ['courseName'], 'methodName', 'value'],
			actual: [
				$overview['blocks'][8]['display'],
				$overview['blocks'][8]['titleFields'],
				$overview['blocks'][8]['subtitleField'],
				$overview['blocks'][8]['statusField'],
			]
		);
		self::assertSame(expected: ['studentGrades', 'All grades'], actual: [$overview['blocks'][9]['page'], $overview['blocks'][9]['label']]);
		self::assertSame(expected: 'studentAttendanceSummary', actual: $overview['blocks'][10]['collection']);
		self::assertSame(
			expected: ['absentDays', 'lateCount', 'absentUnauthorisedDays'],
			actual: array_column($overview['blocks'][10]['cards'], 'field')
		);

		$inMenu = [];
		foreach ($pages as $id => $page) {
			if (($page['menu'] ?? true) === true && $id !== 'studentOverview') {
				$inMenu[$id] = $page['label'];
			}
		}

		self::assertSame(
			// "BPV en uren" from the esdoornveen board (student-portal-reads-like-the-boards).
			// Her documents per enrolment (school-documents-on-the-portal T3).
			// Her mentor talks, "Mentorgesprek" on the vaartveld board (MyMenu).
			// Her subjects and class, "Vakken en profiel" on the same board.
			[
				'studentSessions' => 'Timetable',
				'studentGrades' => 'Grades',
				'studentEnrolments' => 'Subjects and profile',
				'studentHourWeeks' => 'BPV and hours',
				'studentExcuseRequests' => 'Report an absence',
				'studentTests' => 'Tests',
				'studentHomework' => 'Hand in',
				'studentConferenceSignups' => 'Mentor talk',
				'studentDocuments' => 'Documents'
			],
			$inMenu
		);

		// The hand-in form sits on the homework page; the absence form on its own page.
		self::assertSame(['type' => 'action', 'action' => 'createSubmission'], $pages['studentHomework']['blocks'][0]);
		self::assertSame(['type' => 'action', 'action' => 'createExcuseRequest'], $pages['studentExcuseRequests']['blocks'][0]);
		self::assertArrayNotHasKey('menu', $pages['studentEnrolments']);
	}//end testThePupilOverviewAndShortMenu()

	/**
	 * Every field of the pupil's two forms carries a label.
	 *
	 * WHY THIS TEST EXISTS. Measured on a live instance (pupil-flows.spec.ts):
	 * her absence form drew `dateFrom`, `dateTo`, `reason` and `reasonKind` as
	 * their own field names, because portaliq names a field it was given no
	 * label for after the field itself. Her guardian's identical form reads
	 * Dutch sentences. A form a twelve-year-old cannot read is not a form.
	 *
	 * @return void
	 */
	public function testThePupilsFormsLabelEveryFieldTheyAskFor(): void {
		$actions = self::actions(audience: 'student');

		foreach (['createExcuseRequest', 'createSubmission'] as $id) {
			$action = $actions[$id];
			$configs = ($action['fieldConfigs'] ?? []);
			foreach ($action['fields'] as $field) {
				self::assertNotSame(
					'',
					(string)($configs[$field]['label'] ?? ''),
					$id . ' leaves ' . $field . ' without a label, so the form shows the field name'
				);
			}
		}

		// The same widgets her guardian gets, addressed to her.
		$absence = $actions['createExcuseRequest']['fieldConfigs'];
		self::assertSame('dateChoices', $absence['dateFrom']['widget']);
		self::assertSame('choices', $absence['reasonKind']['widget']);
		// She may leave an illness open and name lesson hours (absence-reports-seen-and-ended).
		self::assertFalse($absence['dateTo']['required']);
		self::assertSame('Ill and not better yet? Leave it empty and report better later.', $absence['dateTo']['help']);
		self::assertSame('From lesson hour', $absence['fromLessonHour']['label']);
		self::assertSame('To lesson hour', $absence['toLessonHour']['label']);
	}//end testThePupilsFormsLabelEveryFieldTheyAskFor()

	/**
	 * A collection that is not listable gets no page, as portaliq builds none.
	 *
	 * @return void
	 */
	public function testAnUnlistedCollectionGetsNoPage(): void {
		$pages = (new StudentPortalPages())->pages(
			collections: [
				['id' => 'studentGrades', 'schema' => 'grade-entry', 'label' => 'My grades'],
				['id' => 'studentHidden', 'schema' => 'grade-entry', 'label' => 'Hidden', 'listable' => false],
			],
			actions: []
		);

		self::assertSame(['studentOverview', 'studentGrades'], array_column($pages, 'id'));
	}//end testAnUnlistedCollectionGetsNoPage()

	/**
	 * The trainer lands on an overview with the weeks of hours waiting for
	 * her, her placements, her last assessments and the three things she may
	 * do; every section keeps a page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-hours-are-shown-against-the-hours-that-were-agreed
	 */
	public function testTheTrainerOverviewAndMenu(): void {
		$manifest = self::manifest(audience: 'praktijkopleider');
		$pages = array_column($manifest['pages'], null, 'id');
		$overview = $pages['poOverview'];

		self::assertTrue($overview['home']);
		self::assertSame('My space', $overview['group']);
		self::assertSame(
			['greeting', 'tasks', 'collection', 'collection', 'collection', 'tasks', 'cta', 'cta', 'cta', 'cta', 'inbox'],
			array_column($overview['blocks'], 'type')
		);
		self::assertSame(['field' => 'assessedAt', 'direction' => 'desc'], $overview['blocks'][4]['sort']);
		self::assertSame(3, $overview['blocks'][4]['limit']);

		// internship-hours: what is waiting for her comes first, oldest
		// submission at the top, and the week is what she reads on the row.
		$waiting = $overview['blocks'][1];
		self::assertSame('poHourWeeks', $waiting['collection']);
		self::assertSame('highlight', $waiting['display']);
		self::assertSame('submittedAt', $waiting['dueField']);
		self::assertSame(expected: ['learnerName', 'weekLabel'], actual: $waiting['titleFields']);

		// site-workplace-trainer-portal-design T6b: the placement cards carry their heading (lane L2's
		// contract gives a collection block a label); the assessments still stand on their columns.
		self::assertSame('My BPV placements', $overview['blocks'][3]['label']);
		self::assertArrayNotHasKey('label', $overview['blocks'][4]);

		// bpv-coach-today-and-placement-board T3: the visit dates waiting for
		// her answer, soonest first, with the form to answer them on their page.
		$visits = $overview['blocks'][5];
		self::assertSame('poBpvVisits', $visits['collection']);
		self::assertSame('proposedAt', $visits['dueField']);
		self::assertSame(['type' => 'action', 'action' => 'answerBpvVisit'], $pages['poBpvVisits']['blocks'][0]);
		$visitCollection = array_column($manifest['collections'], null, 'id')['poBpvVisits'];
		self::assertSame(['lifecycle' => 'proposed'], $visitCollection['filter']);
		self::assertSame('bpv-placement', $visitCollection['via']['schema']);
		self::assertSame('practicalTrainerId', $visitCollection['via']['scopeField']);
		self::assertNotContains('schoolCoachId', $visitCollection['fields']);

		self::assertSame(
			['poOverview', 'poBpvPlacements', 'poSharedPortfolios', 'poWerkprocesAssessments', 'poHourWeeks', 'poLearners', 'poBpvVisits'],
			array_keys($pages)
		);

		// Her own assessments, matched on the claim the create action stamps.
		$assessments = array_column($manifest['collections'], null, 'id')['poWerkprocesAssessments'];
		self::assertSame('assessorId', $assessments['scopeField']);
		self::assertSame('practicalTrainerId', $assessments['scopeClaim']);
		self::assertSame('low', $assessments['minTrust']);
		self::assertSame('Assessments I wrote', $assessments['label']);
	}//end testTheTrainerOverviewAndMenu()

	/**
	 * T1: she reads her students by name, through her own placements, and a
	 * placement that ended early no longer reveals who the student was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testTheTrainerReadsHerStudentsByNameOnly(): void {
		$manifest = self::manifest(audience: 'praktijkopleider');
		$learners = array_column($manifest['collections'], null, 'id')['poLearners'];

		self::assertSame('learner-profile', $learners['schema']);
		self::assertSame('practicalTrainerId', $learners['scopeClaim']);
		self::assertSame('low', $learners['minTrust']);
		self::assertSame('My students', $learners['label']);
		// Names, nothing more: no birth date, address, contacts or care data.
		self::assertSame(['givenName', 'familyName'], $learners['fields']);

		// Forward through HER placements: the join reads placements on her
		// claim and keeps the learner profiles their `learnerRef` names.
		$via = $learners['via'];
		self::assertSame('bpv-placement', $via['schema']);
		self::assertSame('practicalTrainerId', $via['scopeField']);
		self::assertSame('learnerRef', $via['targetField']);
		self::assertSame('id', $via['match']);

		// Every placement state but `terminated` grants, and nothing else.
		self::assertSame(['field', 'in'], array_keys($via['when']));
		self::assertSame('lifecycle', $via['when']['field']);
		self::assertNotContains('terminated', $via['when']['in']);
		self::assertSame(['proposed', 'sbb-verification-pending', 'confirmed', 'active', 'completed'], $via['when']['in']);

		// The overview shows them as cards right after what waits for her,
		// each with its placement period looked up on her placements.
		$cards = array_column($manifest['pages'], null, 'id')['poOverview']['blocks'][2];
		self::assertSame('poLearners', $cards['collection']);
		self::assertSame('My students', $cards['label']);
		self::assertSame('cards', $cards['display']);
		self::assertSame(['givenName', 'familyName'], $cards['titleFields']);
		self::assertSame(
			[
				['as' => 'periodFrom', 'collection' => 'poBpvPlacements', 'matchField' => 'learnerRef', 'valueField' => 'periodFrom'],
				['as' => 'periodTo', 'collection' => 'poBpvPlacements', 'matchField' => 'learnerRef', 'valueField' => 'periodTo'],
			],
			$cards['lookups']
		);
	}//end testTheTrainerReadsHerStudentsByNameOnly()

	/**
	 * The placement states a trainer's join may grant through are exactly
	 * the schema's lifecycle states minus `terminated`, so a state added to
	 * the schema later is a decision, not an accident.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testTheJoinStatesAreThePlacementStatesButTerminated(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$states = $register['components']['schemas']['BpvPlacement']['properties']['lifecycle']['enum'];

		self::assertSame(array_values(array_diff($states, ['terminated'])), TrainerSitePages::PO_LEARNERS_PLACEMENT_STATES);
	}//end testTheJoinStatesAreThePlacementStatesButTerminated()

	/**
	 * Her hours page opens with the bar of the board: approved, waiting and
	 * sent back against the agreed hours, over fields the placement projects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-hours-bar-shows-approved-waiting-and-returned-hours
	 */
	public function testTheStudentHoursPageOpensWithTheBar(): void {
		$manifest = self::manifest(audience: 'student');
		$page = array_column($manifest['pages'], null, 'id')['studentHourWeeks'];
		$placements = array_column($manifest['collections'], null, 'id')['studentBpvPlacements'];

		$bar = $page['blocks'][0];
		self::assertSame(['kpi', 'studentBpvPlacements', 'segmented', 'agreedHours'], [$bar['type'], $bar['collection'], $bar['display'], $bar['totalField']]);
		self::assertSame(['hoursApprovedTotal', 'hoursWaitingTotal', 'hoursReturnedTotal'], array_column($bar['segments'], 'field'));
		foreach (array_merge(array_column($bar['segments'], 'field'), [$bar['totalField']]) as $field) {
			self::assertContains($field, $placements['fields'], $field . ' is projected, or portaliq drops the bar');
		}
	}//end testTheStudentHoursPageOpensWithTheBar()

	/**
	 * The hours card is declared with the keys portaliq keeps, over fields the
	 * collection really projects.
	 *
	 * PORTALIQ DROPS BOTH HALVES SILENTLY. CollectionListKeys::cards() reads
	 * `valueField` and `totalField`, so a `progress` spelled any other way
	 * leaves the cards with no bar and no error; and it drops a progress whose
	 * fields the collection does not project, so the two numbers must be in
	 * `fields` as well. This test is what the first version of the block
	 * failed: it declared `value`/`total` over unprojected fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-hours-are-shown-against-the-hours-that-were-agreed
	 */
	public function testTheTrainerSeesHoursAgainstTheAgreedTotal(): void {
		$manifest = self::manifest(audience: 'praktijkopleider');
		$overview = array_column($manifest['pages'], null, 'id')['poOverview'];
		$placements = array_column($manifest['collections'], null, 'id')['poBpvPlacements'];

		$cards = $overview['blocks'][3];
		self::assertSame('poBpvPlacements', $cards['collection']);
		self::assertSame('cards', $cards['display']);
		self::assertSame(
			['valueField' => 'hoursApprovedTotal', 'totalField' => 'agreedHours', 'label' => 'Hours done'],
			$cards['progress']
		);

		// Both numbers are projected, or portaliq keeps the cards and throws
		// the progress away.
		foreach (['hoursApprovedTotal', 'agreedHours'] as $field) {
			self::assertContains($field, $placements['fields'], $field);
		}

		// AND THE CARD SAYS WHAT IT IS. Found on a live instance on 4 October
		// 2026: the row was returned and in scope, and the card showed a bar
		// and a number and nothing identifying, because portaliq's renderer
		// falls back to `name`, `title` and `givenName` and bpv-placement has
		// none of the three. Needs ConductionNL/portaliq#1178, which keeps
		// `titleFields` on a cards block; an older portaliq drops the key and
		// the card is nameless again.
		self::assertSame(['trainingCompanyName'], $cards['titleFields']);
		self::assertContains('trainingCompanyName', $placements['fields']);
	}//end testTheTrainerSeesHoursAgainstTheAgreedTotal()

	/**
	 * The pupil reads when she sent a week, and not who sent it.
	 *
	 * WHY THE TWO ARE DIFFERENT. `submittedAt` answers "have I actually handed
	 * in this week?" while it waits for her trainer, so it is projected and
	 * columned. `submittedBy` on her own page is always her own profile uuid,
	 * because the server derives it from the placement, so it is a value that
	 * never varies and tells her nothing; it stays what the school reads
	 * afterwards. pupil-flows asserts it from an admin read, where it is the
	 * evidence that HourWeekSubmissionStamp ran at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 */
	public function testThePupilReadsWhenSheSentAWeekAndNotWhoSentIt(): void {
		$weeks = array_column(self::manifest(audience: 'student')['collections'], null, 'id')['studentHourWeeks'];

		self::assertContains('submittedAt', $weeks['fields']);
		self::assertNotContains('submittedBy', $weeks['fields']);
		self::assertContains('submittedAt', array_column($weeks['columns'], 'field'));

		// A column over a field the collection does not project is a column
		// that can only ever be empty.
		foreach (array_column($weeks['columns'], 'field') as $field) {
			self::assertContains($field, $weeks['fields'], $field);
		}
	}//end testThePupilReadsWhenSheSentAWeekAndNotWhoSentIt()

	/**
	 * The week the trainer approves is picked from the weeks waiting for her,
	 * not typed as a uuid, and the pupil picks her own placement the same way
	 * with a cross-reference guard behind it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 */
	public function testTheHourFormsPickFromACollection(): void {
		$trainer = array_column(self::manifest(audience: 'praktijkopleider')['actions'], null, 'id');
		$approve = $trainer['approveHourWeek'];

		self::assertSame(
			[
				'type' => 'collection',
				'register' => 'learniq',
				'schema' => 'bpv-hour-week',
				'labelField' => 'isoWeek',
				'valueField' => 'id',
			],
			$approve['optionsProviders']['hourWeekId']
		);

		$pupil = array_column(self::manifest(audience: 'student')['actions'], null, 'id');
		$submit = $pupil['submitHourWeek'];
		self::assertSame('bpv-placement', $submit['optionsProviders']['bpvPlacementId']['schema']);
		// The placement must be the pupil's own: portaliq stamps her
		// `learnerRef` but the placement comes from the form, so without this
		// she could file hours against another student's placement.
		self::assertSame(
			[
				'register' => 'learniq',
				'schema' => 'bpv-placement',
				'scopeField' => 'learnerRef',
				'scopeClaim' => 'learnerRef',
				'required' => true,
			],
			$submit['crossRefs']['bpvPlacementId']
		);
	}//end testTheHourFormsPickFromACollection()

	/**
	 * The assessor lands on his shares, longest access first, each naming the
	 * candidate and the portfolio.
	 *
	 * @return void
	 */
	public function testTheAssessorOverviewNamesCandidates(): void {
		$manifest = self::manifest(audience: 'external-assessor');
		$pages = array_column($manifest['pages'], null, 'id');
		$overview = $pages['eaOverview'];

		self::assertTrue($overview['home']);
		// His exams today first, then all his exams, earliest first (practical-exam-assessment), then the shares.
		self::assertSame(expected: ['calendar', 'collection', 'collection', 'inbox'], actual: array_column(array: $overview['blocks'], column_key: 'type'));
		self::assertSame(
			expected: ['eaExams', 'eaSharedPortfolios'],
			actual: array_column(array: array_slice(array: $overview['blocks'], offset: 1, length: 2), column_key: 'collection')
		);
		self::assertSame(expected: ['field' => 'sittingStartsAt', 'direction' => 'asc'], actual: $overview['blocks'][1]['sort']);
		self::assertSame(expected: ['field' => 'expiresAt', 'direction' => 'desc'], actual: $overview['blocks'][2]['sort']);
		self::assertSame(expected: 'Shared with you', actual: $overview['blocks'][2]['label']);
		self::assertSame(['eaOverview', 'eaSharedPortfolios', 'eaSharedPortfolioEntries', 'eaWholePortfolioEntries', 'eaExams', 'eaShare'], array_keys($pages));
		// The menu is Overzicht, Gedeeld met mij and his exams; the entries and a share's own page stay out of it.
		self::assertArrayNotHasKey('menu', $pages['eaSharedPortfolios']);
		self::assertArrayNotHasKey('menu', $pages['eaExams']);
		self::assertFalse($pages['eaSharedPortfolioEntries']['menu']);
		self::assertFalse($pages['eaWholePortfolioEntries']['menu']);
		self::assertFalse($pages['eaShare']['menu']);

		$shares = $manifest['collections'][0];
		foreach (['portfolioTitle', 'learnerName', 'expiresAt'] as $field) {
			self::assertContains($field, $shares['fields'], $field);
		}

		// The sort field is projected, or portaliq drops the sort.
		self::assertSame(['Candidate', 'Portfolio', 'Access until'], array_column($shares['columns'], 'label'));
		// Only an active grant resolves, and the audience stays read-only apart
		// from the assessment he is assigned to (practical-exam-assessment).
		self::assertSame(['lifecycle' => 'active'], $shares['filter']);
		self::assertSame(expected: ['assessPracticalExam', 'signPracticalExam'], actual: array_column($manifest['actions'], 'id'));
	}//end testTheAssessorOverviewNamesCandidates()

	/**
	 * A trainer collection whose schema has a create action gets that form on
	 * its page, the way portaliq builds a default page.
	 *
	 * @return void
	 */
	public function testACreateActionLandsOnItsOwnCollectionPage(): void {
		$pages = array_column(
			(new TrainerSitePages())->pages(
				collections: [['id' => 'poPokSignatures', 'schema' => 'pok-signature', 'label' => 'Signatures']],
				actions: [['id' => 'signPraktijkovereenkomst', 'type' => 'create', 'schema' => 'pok-signature']]
			),
			null,
			'id'
		);

		self::assertSame(['type' => 'action', 'action' => 'signPraktijkovereenkomst'], $pages['poPokSignatures']['blocks'][0]);
	}//end testACreateActionLandsOnItsOwnCollectionPage()
}//end class
