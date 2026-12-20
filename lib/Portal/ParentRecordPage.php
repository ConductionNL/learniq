<?php

/**
 * Learniq parent record page
 *
 * What a guardian sees when she opens one child in the portal
 * (portal-parent-child-record): the child's attendance figures, report
 * cards, report card grades, homework, attendance list and coming calendar
 * items, and the school news. Also the guardian's own calendar page, and the
 * pages of every other parent collection.
 *
 * Every collection here reads through the reverse join on the guardian's own
 * children, like every parent read. The school events and the report periods
 * that hold the holidays are joined on the child's school (`targetField:
 * schoolId`), homework on the pupils of the assignment's group
 * (`learnerRefs`, server stamped and never projected). Like the provider,
 * this class is plain: no portaliq imports, no I/O.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * The parent record page, the calendar page and their collections.
 *
 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md
 */
class ParentRecordPage {

	private const REGISTER = 'learniq';

	/**
	 * Slot states that are a planned or held conversation, not history
	 * (lq-conference FIELDS.md).
	 */
	private const SLOT_PLANNED = ['booked', 'acknowledged', 'proposed', 'confirmed', 'completed'];

	private const PARENT_CHILDREN_FIELDS = [
		'givenName',
		'familyName',
		// The group line under the child's name (school-portals-use-the-new-blocks).
		'groupLabel',
		// "Bericht aan {teacherName}", the message form opened on that teacher (wilgenboom/Detail).
		'teacherName',
		'teacherRef',
		'guardianRefs',
		// The record page joins the school's calendar and news on it.
		'schoolId',
		'beeldmateriaalConsent',
		'beeldmateriaalConsentReviewDueAt',
	];

	/**
	 * The two buttons the child's page opens with (wilgenboom/Detail): report
	 * this child absent, and write to the group's teacher, the form opened
	 * with that teacher chosen (portaliq cta `messageTo`).
	 */
	private const CHILD_PAGE_CTAS = [
		['type' => 'cta', 'action' => 'createExcuseRequest', 'label' => 'Report {givenName} ill or absent', 'withRecord' => true],
		[
			'type' => 'cta',
			'route' => '/mijn/messages',
			'label' => 'Message to {teacherName}',
			'labelWhenEmpty' => 'Send a message',
			'messageTo' => 'teacherRef',
		],
	];

	private const PARENT_CHILDREN_CONTACTS = [
		'provider' => 'childMessageContacts',
		'recordLabelFields' => ['givenName'],
		'composeLabel' => 'A message to the teacher',
		'composeHint' => 'The teacher usually answers within two school days. Is it urgent? Call the school.',
		// Where the teacher opens the child from portaliq's Conversations page.
		'recordLink' => '/apps/learniq/learner-profiles/{id}',
	];

	private const PARENT_CHILDREN_COLUMNS = [
		['field' => 'givenName', 'label' => 'First name'],
		['field' => 'familyName', 'label' => 'Last name'],
	];

	private const PARENT_HOMEWORK_LISTING = [
		'filter' => ['lifecycle' => 'published'],
		'columns' => [
			['field' => 'title', 'label' => 'To do'],
			['field' => 'dueAt', 'label' => 'Hand in by', 'render' => 'date'],
			['field' => 'status', 'label' => 'Status', 'render' => 'badge'],
		],
	];

	private const PARENT_HOMEWORK_BLOCK = [
		'type' => 'collection',
		'collection' => 'parentHomework',
		'recordGroupsField' => 'cohortId',
		'lookups' => [
			[
				'as' => 'status',
				'collection' => 'parentSubmissions',
				'matchField' => 'assignmentId',
				'valueField' => 'lifecycle',
				'recordField' => 'learnerRef',
				'values' => [
					'submitted' => 'Handed in',
					'late' => 'Handed in late',
					'returned' => 'Marked',
					'draft' => 'Open',
				],
				'fallback' => 'Open',
			],
		],
	];

	private const PARENT_LATEST_REPORT_BLOCK = [
		'type' => 'collection',
		'label' => 'Latest report',
		'collection' => 'parentReportSubjectGrades',
		'recordField' => 'learnerRef',
		'display' => 'bars',
		'labelField' => 'subjectName',
		'valueField' => 'periodAverage',
		'max' => 10,
		'captionField' => 'caption',
		'noteField' => 'mentorComment',
		'noteLabel' => 'From the teacher',
		'sort' => ['field' => 'position', 'direction' => 'asc'],
	];

	private const LATE_FIGURE = [
		'field' => 'lateCount',
		'label' => 'Late',
		'unit' => ['one' => 'time', 'other' => 'times'],
		'details' => [['field' => 'lateMinutes', 'label' => ['one' => 'minute in total', 'other' => 'minutes in total']]],
	];

	private const ABSENCE_FIGURE_DETAILS = [
		['field' => 'absentAuthorisedDays', 'label' => 'with permission'],
		['field' => 'absentUnauthorisedDays', 'label' => 'without permission'],
	];

	private const CONFERENCE_SLOT_SOURCE = [
		// A fixed title with the teacher under it: `slotLabel` is the
		// time picker's raw line ("29-10-2026 18:00-18:10, Meester
		// Daan") and read as a code on the calendar (portal proof run 1).
		'collection' => 'parentConferenceSlots',
		'startField' => 'startsAt',
		'endField' => 'endsAt',
		'metaField' => 'teacherName',
		'title' => 'Parent-teacher conversation',
		'kind' => 'Parent evening',
		'recordField' => 'learnerRef',
		'only' => ['field' => 'lifecycle', 'in' => self::SLOT_PLANNED],
	];

	private const SCHOOL_EVENT_SOURCE = [
		'collection' => 'parentSchoolEvents',
		'startField' => 'startsAt',
		'endField' => 'endsAt',
		'titleField' => 'title',
		// The line under the title on the calendar tiles (board "Deze maand").
		'metaField' => 'description',
		'kind' => 'School event',
		'recordGroupsField' => 'cohortIds',
	];

	private const HOLIDAY_SOURCE = [
		'collection' => 'parentSchoolCalendar',
		'kind' => 'Holiday',
		'expand' => ['field' => 'holidays', 'startField' => 'startDate', 'endField' => 'endDate', 'titleField' => 'name'],
	];

	private const STUDY_DAY_SOURCE = [
		'collection' => 'parentSchoolCalendar',
		'kind' => 'No school',
		'expand' => ['field' => 'studyDays', 'startField' => 'date', 'titleField' => 'description'],
	];

	/**
	 * The guardian's per-child, per-guardian-group directory, with current
	 * beeldmateriaal consent state.
	 *
	 * Matches `learner-profile` DIRECTLY (no `via`) by `guardianRefs` (array)
	 * containing the guardian's own `subjectRef`. Portaliq's direct scope
	 * compared one value, so this list read empty; ConductionNL/portaliq#750
	 * adds list membership to the reader and writer. There is no cross-object hop
	 * here, since `guardianRefs` lives on
	 * the very schema being read. `guardianRefs` is itself exposed so a
	 * guardian can see the full co-guardian group sharing a child (the
	 * "per-group" audience D1 names alongside "per-child").
	 *
	 * @return array<string, mixed> The parentChildren collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-exposes-per-child-and-per-guardian-group-directory-data-req-pcon-006
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-reads-her-childrens-published-reports-and-the-schools-papers-on-one-page
	 */
	public function childrenCollection(): array {
		return [
			'id' => 'parentChildren',
			'register' => self::REGISTER,
			'schema' => 'learner-profile',
			'scopeField' => 'guardianRefs',
			'scopeClaim' => 'guardianRef',
			'label' => 'My children',
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_CHILDREN_FIELDS,
			'columns' => self::PARENT_CHILDREN_COLUMNS,
			// Who she may write to about each child: the teachers of the
			// child's current groups (portal-message-contacts, portaliq
			// site-messages-per-record). The tab and the "to" field name the
			// child by first name.
			'contacts' => self::PARENT_CHILDREN_CONTACTS,
			// Each child's published reports, on "Rapporten en documenten" (guardian-reports-and-documents).
			'documents' => ParentDocumentsPage::CHILD_DOCUMENTS,
		];

	}//end childrenCollection()

	/**
	 * The collections the record page reads beside the existing parent ones.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md#requirement-a-guardian-opens-one-child-and-sees-everything-about-them
	 */
	public function collections(array $childJoin): array {
		$schoolJoin = array_merge($childJoin, ['targetField' => 'schoolId']);

		// The guardian's inboxes travel with the child's own collections (school-portals-use-the-new-blocks).
		return array_merge(
			(new ParentInboxCollections())->collections(childJoin: $childJoin),
			[
				$this->attendanceCollection(childJoin: $childJoin),
				$this->homeworkCollection(childJoin: $childJoin),
				$this->lessonsCollection(childJoin: $childJoin),
				$this->submissionsCollection(childJoin: $childJoin),
				$this->schoolEventsCollection(schoolJoin: $schoolJoin),
				$this->schoolCalendarCollection(schoolJoin: $schoolJoin),
			]
		);
	}//end collections()

	/**
	 * The child's attendance summary, read for the record page only.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed>
	 */
	private function attendanceCollection(array $childJoin): array {
		return $this->hidden(
			id: 'parentAttendanceSummary',
			schema: 'attendance-summary',
			scopeField: 'learnerRef',
			via: $childJoin,
			label: 'Attendance',
			fields: ['learnerRef', 'schoolYear', 'absentDays', 'absentAuthorisedDays', 'absentUnauthorisedDays', 'lateCount', 'lateMinutes']
		);
	}//end attendanceCollection()

	/**
	 * The child's homework, with the parent homework listing.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed>
	 */
	private function homeworkCollection(array $childJoin): array {
		return array_merge(
			$this->hidden(
				id: 'parentHomework',
				schema: 'assignment',
				scopeField: 'learnerRefs',
				via: $childJoin,
				label: 'Homework',
				fields: ['title', 'dueAt', 'cohortId', 'lifecycle']
			),
			self::PARENT_HOMEWORK_LISTING
		);
	}//end homeworkCollection()

	/**
	 * The lessons of her children's groups, for "Om 13:15 uur heeft ze gym." (wilgenboom/Detail).
	 *
	 * `learnerRefs` is server stamped and never projected.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed>
	 */
	private function lessonsCollection(array $childJoin): array {
		return array_merge(
			$this->hidden(
				id: 'parentLessons',
				schema: 'session',
				scopeField: 'learnerRefs',
				via: $childJoin,
				label: 'Lessons',
				fields: ['title', 'startsAt', 'endsAt', 'cohortId']
			),
			['filter' => ['lifecycle' => 'scheduled']]
		);
	}//end lessonsCollection()

	/**
	 * What the child handed in.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed>
	 */
	private function submissionsCollection(array $childJoin): array {
		return $this->hidden(
			id: 'parentSubmissions',
			schema: 'submission',
			scopeField: 'learnerRef',
			via: $childJoin,
			label: 'Handed in',
			fields: ['assignmentId', 'learnerRef', 'lifecycle', 'submittedAt']
		);
	}//end submissionsCollection()

	/**
	 * The events of the child's school.
	 *
	 * @param array<string, mixed> $schoolJoin The `via` join descriptor, by the school.
	 *
	 * @return array<string, mixed>
	 */
	private function schoolEventsCollection(array $schoolJoin): array {
		return $this->hidden(
			id: 'parentSchoolEvents',
			schema: 'school-event',
			scopeField: 'schoolId',
			via: $schoolJoin,
			label: 'School events',
			fields: ['title', 'description', 'startsAt', 'endsAt', 'kind', 'audience', 'schoolId', 'cohortIds']
		);
	}//end schoolEventsCollection()

	/**
	 * The holidays and study days of the child's school.
	 *
	 * @param array<string, mixed> $schoolJoin The `via` join descriptor, by the school.
	 *
	 * @return array<string, mixed>
	 */
	private function schoolCalendarCollection(array $schoolJoin): array {
		return $this->hidden(
			id: 'parentSchoolCalendar',
			schema: 'report-period',
			scopeField: 'schoolId',
			via: $schoolJoin,
			label: 'Holidays',
			fields: ['name', 'academicYear', 'schoolId', 'holidays', 'studyDays']
		);
	}//end schoolCalendarCollection()

	/**
	 * The parent pages: one page per child first, the calendar, then the page
	 * of every other listable collection as ParentPortalCollections::pages()
	 * builds it (each with its own form; page ids are the collection ids).
	 *
	 * @param array<int, array<string, mixed>> $collections Every parent collection.
	 * @param array<int, array<string, mixed>> $actions Every parent action.
	 * @param ParentPortalCollections $sections Builds the other sections' pages.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md#requirement-a-guardian-opens-one-child-and-sees-everything-about-them
	 * @spec openspec/changes/archive/2026-10-30-site-guardian-portal-design/specs/portal-contribution/spec.md#requirement-the-guardian-menu-is-grouped-per-child
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-overview-holds-only-what-the-board-shows
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-reads-her-childrens-published-reports-and-the-schools-papers-on-one-page
	 */
	public function pages(array $collections, array $actions, ParentPortalCollections $sections): array {
		$site = new ParentSitePages();
		$pages = [
			$site->overviewPage(sources: $this->childSources()),
			$site->perChild(page: $this->recordPage()),
			$site->absencePage(),
			// "Verlof": ask leave and read the decision (leave-requests-decided-by-the-school).
			(new ParentLeaveRequests())->page(),
			$site->conferencesPage(),
			$site->inGroup(page: $this->calendarPage()),
			// "Rapporten en documenten" (guardian-reports-and-documents).
			(new ParentDocumentsPage())->page(),
			// The page the overview's task opens, out of the menu.
			$site->invitationPage(),
		];
		// Every collection keeps its own page and route, out of the menu.
		foreach ($sections->pages(collections: $collections, actions: $actions) as $page) {
			if (($page['id'] ?? '') !== 'parentChildren') {
				$pages[] = $site->offMenu(page: $page);
			}
		}

		return $pages;

	}//end pages()

	/**
	 * "My children": the list, and once a child is open the figures, report
	 * cards, grades, homework, attendance, calendar and news of that child.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md#requirement-a-guardian-opens-one-child-and-sees-everything-about-them
	 */
	private function recordPage(): array {
		return [
			'id' => 'parentChildren',
			'label' => 'Grades and report cards',
			'icon' => 'AccountChild',
			// The child's name is the page's heading (board wilgenboom/Detail: "Vera Hulstkamp"), the page label above it.
			'record' => ['collection' => 'parentChildren', 'titleFields' => ['givenName', 'familyName'], 'heading' => 'record'],
			// In the menu: "Mijn kinderen" with one entry per child and the group line under the name
			// (lane L1 resident menu: `group` + `records.subtitleFields` on a perRecord page; portaliq
			// keeps `subtitleFields` on `records`, not on `record`, so the page declares both).
			'group' => 'My children',
			'records' => ['collection' => 'parentChildren', 'titleFields' => ['givenName'], 'subtitleFields' => ['groupLabel']],
			'blocks' => [
				['type' => 'collection', 'collection' => 'parentChildren'],
				...self::CHILD_PAGE_CTAS,
				self::childTodayLine(),
				$this->attendanceFigures(),
				['type' => 'collection', 'collection' => 'parentReportCards', 'recordField' => 'learnerRef'],
				// The latest report as a bar per subject, with the teacher's words (board Detail).
				self::PARENT_LATEST_REPORT_BLOCK,
				['type' => 'collection', 'collection' => 'parentReportCardGrades', 'recordField' => 'learnerRef'],
				self::PARENT_HOMEWORK_BLOCK,
				['type' => 'collection', 'collection' => 'parentAttendance', 'recordField' => 'learnerRef'],
				['type' => 'calendar', 'label' => 'Coming up', 'sources' => $this->childSources()],
				['type' => 'news', 'label' => 'News from school', 'limit' => 3],
			],
		];

	}//end recordPage()

	/**
	 * Where the child is today, on a line under the buttons (board
	 * wilgenboom/Detail: "Vera is vandaag op school."), from the same
	 * absence reports as the child's card (portaliq text block `status`).
	 * Then the next lesson of the child's groups today ("Om 13:15 uur heeft
	 * Vera gym."), from the group's lessons (parentLessons, portaliq `next`).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-childs-card-says-where-the-child-is-today
	 */
	private static function childTodayLine(): array {
		return [
			'type' => 'richText',
			'template' => '{givenName} {today}. At {nextTime} {givenName} has {nextTitle}.',
			'status' => [
				'label' => 'is reported sick today',
				'otherLabel' => 'is at school today',
			] + ParentSitePages::childStatus(),
			// The first lesson of the child's groups that starts later today.
			'next' => [
				'collection' => 'parentLessons',
				'startField' => 'startsAt',
				'titleField' => 'title',
				'recordGroupsField' => 'cohortId',
			],
		];
	}//end childTodayLine()

	/**
	 * The three figure cards Ruben chose (2026-10-02): absence this school
	 * year with and without permission, late arrivals, and unexcused absence,
	 * highlighted. The latest school year counts (lq-attendance CONTRACT.md).
	 * Every unit names its singular and plural, so a card reads "1 dag" and
	 * "5 dagen" (portaliq kpi-unit-singular-and-plural).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/parent-figures-singular-and-plural/specs/portal-contribution/spec.md#requirement-the-figure-cards-count-in-singular-and-plural
	 */
	private function attendanceFigures(): array {
		$days = ['one' => 'day', 'other' => 'days'];

		return [
			'type' => 'kpi',
			'collection' => 'parentAttendanceSummary',
			'label' => 'Attendance',
			'recordField' => 'learnerRef',
			'pick' => ['field' => 'schoolYear', 'direction' => 'desc'],
			'caption' => ['field' => 'schoolYear', 'label' => 'School year'],
			'cards' => [
				[
					'field' => 'absentDays',
					'label' => 'Absent',
					'unit' => $days,
					'details' => self::ABSENCE_FIGURE_DETAILS,
				],
				self::LATE_FIGURE,
				[
					'field' => 'absentUnauthorisedDays',
					'label' => 'Unexcused absence',
					'unit' => $days,
					'highlight' => true,
				],
			],
		];

	}//end attendanceFigures()

	/**
	 * The guardian's calendar of all her children: the child sources plus the
	 * last day to book a parent-teacher conversation.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md#requirement-a-guardian-sees-a-calendar-of-what-is-coming
	 */
	private function calendarPage(): array {
		$sources = $this->childSources();
		$sources[] = [
			'collection' => 'parentConferenceRounds',
			'startField' => 'bookingClosesAt',
			'titleField' => 'name',
			'kind' => 'Last day to book a conversation',
		];

		return [
			'id' => 'parentCalendar',
			'label' => 'Calendar',
			'icon' => 'Calendar',
			'blocks' => [
				['type' => 'calendar', 'label' => 'Coming up', 'sources' => $sources],
				['type' => 'news', 'label' => 'News from school', 'limit' => 5],
			],
		];

	}//end calendarPage()

	/**
	 * The calendar sources about one child: the school's events (for the
	 * whole school or the child's group), its holidays and study days, and
	 * the child's parent-teacher conversations.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-overview-holds-only-what-the-board-shows
	 */
	private function childSources(): array {
		$school = ['recordField' => 'schoolId', 'recordKey' => 'schoolId'];

		return [
			array_merge(
				self::SCHOOL_EVENT_SOURCE,
				$school
			),
			array_merge(
				self::HOLIDAY_SOURCE,
				$school
			),
			array_merge(
				self::STUDY_DAY_SOURCE,
				$school
			),
			self::CONFERENCE_SLOT_SOURCE,
		];

	}//end childSources()

	/**
	 * A collection the pages read but the menu does not list.
	 *
	 * @param string $id The collection id.
	 * @param string $schema The schema slug.
	 * @param string $scopeField The row field the join matches.
	 * @param array<string, mixed> $via The reverse join.
	 * @param string $label The heading.
	 * @param array<int, string> $fields The projected fields.
	 *
	 * @return array<string, mixed>
	 */
	private function hidden(string $id, string $schema, string $scopeField, array $via, string $label, array $fields): array {
		return [
			'id' => $id,
			'register' => self::REGISTER,
			'schema' => $schema,
			'scopeField' => $scopeField,
			'scopeClaim' => 'guardianRef',
			'via' => $via,
			'label' => $label,
			'listable' => false,
			'minTrust' => 'substantial',
			'fields' => $fields,
		];

	}//end hidden()
}//end class
