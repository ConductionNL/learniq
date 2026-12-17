<?php

/**
 * Learniq StudentPortalPages
 *
 * The pupil's pages on the site, as `site-pupil-portal-design` and the
 * approved mockup `LearniqPupil.dc.html` describe them, built only from keys
 * portaliq development keeps today: an overview on `/mijn` (`home: true`)
 * with the work to hand in first, a short menu (Overzicht, Inleveren, Cijfers,
 * Toetsen, Afwezig melden) and every other collection page kept on its route
 * but out of the menu. Her timetable (`studentSessions`) reads the lessons of
 * the groups she is actively enrolled in, through portaliq's `via.when`.
 *
 * Also declares `studentHomework`: the published assignments of the pupil's
 * groups, read by `Assignment.learnerRefs`, which the server stamps from the
 * group's enrolments and which is never projected.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-lands-on-an-overview-of-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Builds the pupil's homework collection, her BPV placement and hour weeks,
 * her overview and her menu.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-lands-on-an-overview-of-today
 */
class StudentPortalPages {

	private const REGISTER = 'learniq';

	/**
	 * The collection pages that stay in the pupil's menu, with their menu
	 * label: Inleveren, Cijfers, Toetsen, BPV en uren, Afwezig melden.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-pages-use-the-words-of-the-boards
	 */
	private const MENU_PAGES = [
		'studentSessions'          => 'Timetable',
		'studentHomework'          => 'Hand in',
		'studentGrades'            => 'Grades',
		'studentTests'             => 'Tests',
		'studentExcuseRequests'    => 'Report an absence',
		// The student's BPV hours page, "BPV en uren" on the esdoornveen
		// board (MyMenu). A pupil without a placement sees an empty list.
		'studentHourWeeks'         => 'BPV and hours',
		// Her mentor talks, "Mentorgesprek" under Regelen on the vaartveld
		// board (MyMenu): the talks she or her parents booked.
		'studentConferenceSignups' => 'Mentor talk',
		// Her subjects and groups, "Vakken en profiel" under Regelen on the
		// vaartveld board (MyMenu): her own enrolments, each with its group.
		'studentEnrolments'        => 'Subjects and profile',
	];

	/**
	 * The words a pupil reads for a changed lesson, by `changeReasonKind`.
	 * A cancelled lesson says "Vervalt" through the timetable itself, so
	 * `teacher-absence` here is the lesson that goes ahead with another
	 * teacher. `other` gets no word: a code without one draws no pill.
	 */
	public const LESSON_CHANGE = [
		'room-unavailable' => 'Other room',
		'teacher-absence'  => 'Other teacher',
		'timetable-change' => 'Changed',
		'other'            => 'Changed',
	];

	private const STUDENT_SESSIONS_FIELDS = [
		'cohortId',
		'courseId',
		'title',
		'startsAt',
		'endsAt',
		'location',
		'changeReasonKind',
		'changeReason',
		'lifecycle',
	];

	private const STUDENT_SESSIONS_VIA = [
		'register' => self::REGISTER,
		'schema' => 'enrolment',
		'scopeField' => 'learnerRef',
		'targetField' => 'cohortId',
		'match' => 'scopeField',
		'when' => ['field' => 'lifecycle', 'in' => ['active']],
	];

	private const STUDENT_SESSIONS_COLUMNS = [
		['field' => 'startsAt', 'label' => 'Starts at', 'render' => 'datetime'],
		['field' => 'title', 'label' => 'Subject'],
		['field' => 'location', 'label' => 'Room'],
	];

	private const STUDENT_SESSIONS_FIELD_CONFIGS = [
		'changeReasonKind' => ['label' => 'Change', 'valueLabels' => self::LESSON_CHANGE],
	];

	private const TIMETABLE_BLOCK_SOURCES = [
		[
			'collection' => 'studentSessions',
			'startField' => 'startsAt',
			'endField' => 'endsAt',
			'titleField' => 'title',
			'metaField' => 'location',
			'noteField' => 'changeReason',
			'statusField' => 'changeReasonKind',
			'cancelledWhen' => ['field' => 'lifecycle', 'in' => ['cancelled']],
		],
	];

	private const STUDENT_HOMEWORK_COLUMNS = [
		['field' => 'title', 'label' => 'To do'],
		['field' => 'dueAt', 'label' => 'Hand in by', 'render' => 'date'],
	];

	/**
	 * "Laatste cijfers" as the board draws it (vaartveld/MyOverview): one row
	 * per grade with the subject as its title, the test under it and the
	 * grade on the right, the way the guardian's overview shows them
	 * (pupil-overview-holds-only-what-the-board-shows).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-holds-only-what-the-board-shows
	 */
	private const STUDENT_LATEST_GRADES_BLOCK = [
		'type' => 'collection',
		'label' => 'Latest grades',
		'collection' => 'studentGrades',
		'display' => 'rows',
		'titleFields' => ['courseName'],
		'subtitleField' => 'methodName',
		'statusField' => 'value',
		'limit' => 3,
		'sort' => ['field' => 'gradedAt', 'direction' => 'desc'],
	];

	private const STUDENT_SUPERVISORS_BLOCK = [
		'type' => 'collection',
		'label' => 'Your supervisors',
		'collection' => 'studentTrainers',
		'display' => 'rows',
		'titleFields' => ['givenName', 'familyName'],
		'titleTemplate' => '{givenName} {familyName}',
		'subtitleField' => 'trainingCompanyName',
	];

	private const HOURS_BAR_SEGMENTS = [
		['field' => 'hoursApprovedTotal', 'label' => 'Approved', 'tone' => 'positive'],
		['field' => 'hoursWaitingTotal', 'label' => 'Waiting', 'tone' => 'waiting'],
		['field' => 'hoursReturnedTotal', 'label' => 'Sent back', 'tone' => 'warning'],
	];

	private const HOURS_BAR_CARDS = [
		['field' => 'hoursApprovedTotal', 'label' => 'Approved', 'unit' => ['one' => 'hour', 'other' => 'hours']],
		['field' => 'hoursWaitingTotal', 'label' => 'Waiting', 'unit' => ['one' => 'hour', 'other' => 'hours']],
		['field' => 'hoursReturnedTotal', 'label' => 'Sent back', 'unit' => ['one' => 'hour', 'other' => 'hours'], 'highlight' => true],
	];

	/**
	 * Her timetable: the lessons of the groups she is enrolled in.
	 *
	 * A session belongs to a group (`cohortId`), not to a pupil, so the
	 * collection is scoped through a reverse join on her own enrolments
	 * (`enrolment.learnerRef` is her claim, its `cohortId` the target, and a
	 * session counts when its `cohortId` is in that set). `via.when` keeps
	 * only live enrolments: a withdrawn or completed one (last year's group)
	 * grants no lesson (site-pupil-portal-design T1, T2).
	 *
	 * Projected: when and where, the subject, whether it is cancelled and the
	 * school's own words about a change. Never the substitute's user id, the
	 * affected pupils or parents, or the source system's reference.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-pupil-sees-her-own-timetable
	 */
	public function sessionsCollection(): array {
		return [
			'id' => 'studentSessions',
			'register' => self::REGISTER,
			'schema' => 'session',
			'scopeField' => 'cohortId',
			'scopeClaim' => 'learnerRef',
			'via' => self::STUDENT_SESSIONS_VIA,
			'label' => 'My timetable',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => self::STUDENT_SESSIONS_FIELDS,
			'fieldConfigs' => self::STUDENT_SESSIONS_FIELD_CONFIGS,
			'columns' => self::STUDENT_SESSIONS_COLUMNS,
		];
	}//end sessionsCollection()

	/**
	 * A timetable block over her lessons: today on the overview, the week
	 * with day tiles on the timetable page (portaliq
	 * `calendar-timetable-display`). The pill reads the change's word, a
	 * cancelled lesson is struck through, the note is the school's own words.
	 *
	 * @param string $label The heading.
	 * @param string $range `day` or `week`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-pupil-sees-her-own-timetable
	 */
	public function timetableBlock(string $label, string $range): array {
		return [
			'type' => 'calendar',
			'label' => $label,
			'display' => 'timetable',
			'range' => $range,
			'firstLabel' => 'Your first lesson',
			'sources' => self::TIMETABLE_BLOCK_SOURCES,
		];
	}//end timetableBlock()

	/**
	 * The published assignments of the pupil's groups.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-pupil-sees-the-work-she-has-to-hand-in
	 */
	public function homeworkCollection(): array {
		return [
			'id' => 'studentHomework',
			'register' => self::REGISTER,
			'schema' => 'assignment',
			// A pupil's uuid sits in the assignment's list of its group's
			// pupils; portaliq matches list membership (portaliq#750).
			'scopeField' => 'learnerRefs',
			'scopeClaim' => 'learnerRef',
			'filter' => ['lifecycle' => 'published'],
			'label' => 'To hand in',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => ['title', 'instructions', 'dueAt', 'cohortId', 'courseName', 'allowLateSubmission', 'lifecycle'],
			'columns' => self::STUDENT_HOMEWORK_COLUMNS,
		];
	}//end homeworkCollection()

	/**
	 * Her own absence and lateness per school year, the strip at the bottom
	 * of the board's overview ("1 dag ziek, 2 keer te laat, 0 uur zonder
	 * melding"). Scoped on her own learnerRef, the same as her attendance
	 * marks; the summary holds counts only, never a reason.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-follows-the-designed-board
	 */
	public function attendanceSummaryCollection(): array {
		return [
			'id' => 'studentAttendanceSummary',
			'register' => self::REGISTER,
			'schema' => 'attendance-summary',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'label' => 'Absence this school year',
			'listable' => false,
			'minTrust' => 'low',
			'fields' => ['learnerRef', 'schoolYear', 'absentDays', 'absentAuthorisedDays', 'absentUnauthorisedDays', 'lateCount', 'lateMinutes'],
		];
	}//end attendanceSummaryCollection()

	/**
	 * The pupil's pages: the overview, the menu pages, then every other
	 * listable collection's page out of the menu. Page ids are the collection
	 * ids, so the routes portaliq gave them before stay the same.
	 *
	 * @param array<int, array<string, mixed>> $collections Every student collection.
	 * @param array<int, array<string, mixed>> $actions     Every student action.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-menu-is-short
	 */
	public function pages(array $collections, array $actions): array {
		$pages = [$this->overviewPage()];
		// Her timetable's page follows the overview in the menu, wherever the
		// collection sits in the list (site-pupil-portal-design T5b).
		$isTimetable = static fn (array $c): int => (int)(($c['id'] ?? '') === 'studentSessions');
		usort($collections, static fn (array $a, array $b): int => $isTimetable($b) <=> $isTimetable($a));
		foreach ($collections as $collection) {
			if (($collection['listable'] ?? true) !== true) {
				continue;
			}

			$pages[] = $this->collectionPage(collection: $collection, actions: $actions);
		}

		// The page her mentor-talk task opens.
		if (in_array('studentConferenceInvitations', array_column($collections, 'id'), true) === true) {
			$pages[] = (new StudentSelfBooking())->pickATimePage();
		}

		// Her self-assessment, where her work processes are read.
		if (in_array('studentWorkProcesses', array_column($collections, 'id'), true) === true) {
			$pages[] = (new StudentSelfAssessment())->page();
		}

		// One subject's grades and what her next test does (vaartveld/Detail).
		if (in_array(StudentSubjectPage::COLLECTION, array_column($collections, 'id'), true) === true) {
			$pages[] = (new StudentSubjectPage())->page();
		}

		// Her documents, a group per enrolment (school-documents-on-the-portal T3).
		if (in_array('studentEnrolments', array_column($collections, 'id'), true) === true) {
			$pages[] = $this->documentsPage();
		}

		return $pages;
	}//end pages()

	/**
	 * Her documents (vaartveld/Documenten, esdoornveen/Documenten): a group
	 * per enrolment with her reports, statements, agreements and
	 * certificates. Portaliq lists every group through the per-row route,
	 * which proves the enrolment is hers before LearnerDocuments is asked.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-each-school-audience-offers-its-own-documents-grouped-per-record
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-learner-adds-a-document-to-her-own-dossier
	 */
	public function documentsPage(): array {
		return [
			'id' => 'studentDocuments',
			'label' => 'Documents',
			'icon' => 'FileDocumentMultipleOutline',
			'group' => ParentSitePages::GROUP,
			'blocks' => [
				['type' => 'richText', 'markdown' => 'Your reports, choices, agreements and certificates. You can download and keep them all.'],
				...(new StudentFlowActions())->documentBlocks(),
				[
					'type' => 'documents',
					'collection' => 'studentEnrolments',
					'eachRecord' => true,
					'titleFields' => ['cohortName'],
					'groupBy' => 'group',
					'emptyLabel' => 'There are no documents yet.',
				],
			],
		];
	}//end documentsPage()

	/**
	 * The overview, in the order of the board (school-design vaartveld,
	 * MyOverview): the greeting with today's date, homework and tests as
	 * the first thing to do, the newest grades, then the absence strip, and
	 * nothing after it: handing in, reporting an absence and the messages
	 * are in the menu, not on the board's overview
	 * (pupil-overview-holds-only-what-the-board-shows). Today's timetable
	 * sits between the greeting and the homework, with a link to the whole
	 * week (site-pupil-portal-design T5b).
	 *
	 * The greeting and the highlight display are lane L2's block contract;
	 * portaliq drops a key it does not know yet.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-lands-on-an-overview-of-today
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-follows-the-designed-board
	 */
	private function overviewPage(): array {
		return [
			'id' => 'studentOverview',
			'label' => 'Overview',
			'icon' => 'ViewDashboard',
			'group' => ParentSitePages::GROUP,
			'home' => true,
			'blocks' => [
				['type' => 'greeting'],
				// The first work to hand in under the greeting, as the board's card.
				StudentHomework::FIRST_TO_HAND_IN,
				$this->timetableBlock(label: 'Your timetable today', range: 'day'),
				['type' => 'cta', 'page' => 'studentSessions', 'label' => 'Whole week'],
				StudentHoursToday::BLOCK,
				StudentHomework::ROWS,
				// "Alles van deze week" under the homework, as on the board.
				['type' => 'cta', 'page' => 'studentHomework', 'label' => 'All of this week'],
				// Her talk invitation links to the booking page (pupil-books-support-lessons-and-mentor-talks, D-5).
				(new StudentSelfBooking())->invitationTasksBlock(),
				self::STUDENT_LATEST_GRADES_BLOCK,
				// "Alle cijfers" under the grades, as on the board.
				['type' => 'cta', 'page' => 'studentGrades', 'label' => 'All grades'],
				$this->absenceFigures(),
			],
		];
	}//end overviewPage()

	/**
	 * The absence strip: days absent, times late, days without a report, for
	 * her latest school year.
	 *
	 * @return array<string, mixed>
	 */
	private function absenceFigures(): array {
		$days = ['one' => 'day', 'other' => 'days'];

		return [
			'type' => 'kpi',
			'collection' => 'studentAttendanceSummary',
			'label' => 'Absence this school year',
			'pick' => ['field' => 'schoolYear', 'direction' => 'desc'],
			'cards' => [
				['field' => 'absentDays', 'label' => 'Absent', 'unit' => $days],
				['field' => 'lateCount', 'label' => 'Late', 'unit' => ['one' => 'time', 'other' => 'times']],
				['field' => 'absentUnauthorisedDays', 'label' => 'Without a report', 'unit' => $days, 'highlight' => true],
			],
		];
	}//end absenceFigures()

	/**
	 * One collection's page, built the way portaliq builds a default page (its
	 * create form, its table, the selected row), in the menu or out of it.
	 * The homework page carries the hand-in form.
	 *
	 * @param array<string, mixed>             $collection The collection.
	 * @param array<int, array<string, mixed>> $actions    Every student action.
	 *
	 * @return array<string, mixed>
	 */
	private function collectionPage(array $collection, array $actions): array {
		$id = (string)$collection['id'];
		if ($id === 'studentSessions') {
			// The timetable page is the week, not a table of every lesson.
			return $this->timetablePage(id: $id);
		}

		$page = ['id' => $id, 'label' => (string)($collection['label'] ?? $id)];
		// A collection with steps is a record page: the open row's steps under the list.
		if (isset($collection['steps']) === true) {
			$page['record'] = ['collection' => $id, 'titleFields' => ['trainingCompanyName']];
		}

		$page['blocks'] = $this->pageBlocks(collection: $collection, actions: $actions);

		return $this->menuPage(page: $page);
	}//end collectionPage()

	/**
	 * A collection page's blocks: the list, its steps, then the record tail.
	 *
	 * @param array<string, mixed>            $collection The collection.
	 * @param array<int, array<string, mixed>> $actions    The audience's actions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pageBlocks(array $collection, array $actions): array {
		return array_merge(
			$this->listBlocks(collection: $collection, actions: $actions),
			$this->stepBlocks(collection: $collection),
			$this->recordTail(id: (string)$collection['id'])
		);
	}//end pageBlocks()

	/**
	 * The week timetable page of a student's lessons.
	 *
	 * @param string $id The collection id.
	 *
	 * @return array<string, mixed>
	 */
	private function timetablePage(string $id): array {
		return [
			'id' => $id,
			'label' => self::MENU_PAGES[$id],
			'group' => ParentSitePages::GROUP,
			'blocks' => [$this->timetableBlock(label: 'Timetable', range: 'week')],
		];
	}//end timetablePage()

	/**
	 * A list page's blocks: the hour weeks' hours bar and day form, the first create form, the list.
	 *
	 * @param array<string, mixed>            $collection The collection.
	 * @param array<int, array<string, mixed>> $actions    The audience's actions.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
	 */
	private function listBlocks(array $collection, array $actions): array {
		$id = (string)$collection['id'];
		$blocks = [];
		if ($id === 'studentHourWeeks') {
			$blocks = [$this->hoursBar(collection: 'studentBpvPlacements'), ['type' => 'action', 'action' => 'writeHourDay']];
		}

		$form = $this->firstCreateFor(schema: $this->formSchema(collection: $collection), actions: $actions);
		if ($form !== null) {
			$blocks[] = ['type' => 'action', 'action' => $form];
		}

		$blocks[] = ['type' => 'collection', 'collection' => $id];
		if ($id === 'studentGrades') {
			// Each subject opens on its own page (vaartveld/Detail).
			$blocks[] = ['type' => 'cta', 'page' => StudentSubjectPage::PAGE, 'label' => 'Grades per subject'];
		}

		if ($id === 'studentHomework') {
			// Her own hand-ins under the homework, "Je inleveringen" (vaartveld/HandIn).
			$blocks[] = StudentHomework::HAND_INS;
		}

		return $blocks;
	}//end listBlocks()

	/**
	 * The schema whose create form a collection page offers: homework is
	 * handed in as a submission.
	 *
	 * @param array<string, mixed> $collection The collection.
	 *
	 * @return string
	 */
	private function formSchema(array $collection): string {
		if ((string)$collection['id'] === 'studentHomework') {
			return 'submission';
		}

		return (string)($collection['schema'] ?? '');
	}//end formSchema()

	/**
	 * The step blocks of a collection with steps, none for any other.
	 *
	 * @param array<string, mixed> $collection The collection.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function stepBlocks(array $collection): array {
		if (isset($collection['steps']) === false) {
			return [];
		}

		$id = (string)$collection['id'];
		return [
			$this->nextStepBlock(id: $id),
			// Bars across, as the board's "Waar sta je?" (portaliq steps `display: bars`).
			['type' => 'steps', 'collection' => $id, 'label' => (string)($collection['steps']['label'] ?? ''), 'display' => 'bars'],
		];
	}//end stepBlocks()

	/**
	 * "Volgende stap": the current step as a highlight card (portaliq #1409),
	 * its button "Zelfbeoordeling afmaken" opening her self-assessment of this placement.
	 *
	 * @param string $id The collection id.
	 *
	 * @return array<string, mixed>
	 */
	private function nextStepBlock(string $id): array {
		return [
			'type' => 'steps',
			'collection' => $id,
			'display' => 'highlight',
			'eyebrow' => 'Next step',
			'buttonLabel' => 'Finish your self-assessment',
			'page' => StudentSelfAssessment::PAGE,
			'withRecord' => true,
		];
	}//end nextStepBlock()

	/**
	 * A collection page in the menu under its menu label, or kept out of it.
	 *
	 * @param array<string, mixed> $page The page.
	 *
	 * @return array<string, mixed>
	 */
	private function menuPage(array $page): array {
		if (isset(self::MENU_PAGES[$page['id']]) === false) {
			return $page + ['menu' => false];
		}

		return array_merge($page, ['label' => self::MENU_PAGES[$page['id']], 'group' => ParentSitePages::GROUP]);
	}//end menuPage()

	/**
	 * The blocks under a collection page's list: the selected row's detail,
	 * and for the placement first its hours and work processes, the detail
	 * then headed "Agreements" (board Detail; board-data-the-schemas-lacked).
	 *
	 * @param string $id The collection id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-placement-page-shows-the-agreements-and-the-work-processes
	 */
	private function recordTail(string $id): array {
		if ($id !== 'studentBpvPlacements') {
			return [['type' => 'detail', 'collection' => $id]];
		}

		return [
			$this->hoursBar(collection: $id),
			['type' => 'collection', 'label' => 'Work processes', 'collection' => 'studentWorkProcesses', 'recordField' => 'bpvPlacementId'],
			// "Je begeleiders": her trainer at the company and her coach at school.
			self::STUDENT_SUPERVISORS_BLOCK,
			['type' => 'collection', 'collection' => 'studentSchoolCoaches'],
			['type' => 'detail', 'collection' => $id, 'label' => 'Agreements'],
		];
	}//end recordTail()

	/**
	 * The hours bar of the board (school-design esdoornveen, MyList and
	 * MyOverview): approved, waiting and sent-back hours against the hours
	 * agreed for the placement, read from the placement's own totals, which
	 * HourWeekTotalRollup keeps. `display: segmented` is lane L2's contract.
	 *
	 * @param string $collection The placement collection of the audience.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-hours-bar-shows-approved-waiting-and-returned-hours
	 */
	public function hoursBar(string $collection): array {
		return [
			'type' => 'kpi',
			'collection' => $collection,
			'label' => 'My BPV hours',
			'display' => 'segmented',
			'segments' => self::HOURS_BAR_SEGMENTS,
			'totalField' => 'agreedHours',
			'unit' => 'hours',
			'cards' => self::HOURS_BAR_CARDS,
		];
	}//end hoursBar()

	/**
	 * The first create action for a schema, as portaliq picks it.
	 *
	 * @param string                           $schema  The schema slug.
	 * @param array<int, array<string, mixed>> $actions The actions.
	 *
	 * @return string|null The action id.
	 */
	private function firstCreateFor(string $schema, array $actions): ?string {
		foreach ($actions as $action) {
			if (($action['type'] ?? '') === 'create' && ($action['schema'] ?? '') === $schema) {
				return (string)$action['id'];
			}
		}

		return null;
	}//end firstCreateFor()
}//end class
