<?php

/**
 * Learniq parent portal collections
 *
 * The parent-audience collections and actions that sit beside the core parent
 * manifest in PortalContributionProvider: the groups the guardian's children
 * are in (which group news reaches the guardian), the parent-evening rounds,
 * slots and bookings, the booking action, and the child cross-reference and
 * options every guardian create uses. Like the provider, this class is plain:
 * no portaliq imports and no constructor dependencies, so it stays inert when
 * portaliq is not installed.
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
 * @spec openspec/changes/portal-parent-conference-booking/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Parent-audience collections and actions beside the core parent manifest.
 *
 * @spec openspec/changes/portal-parent-conference-booking/specs/portal-contribution/spec.md
 */
class ParentPortalCollections {

	/**
	 * The one-hop reverse join shared by every parent read collection:
	 * guardianRefs (array, on learner-profile) contains the guardian UUID →
	 * collect each child profile's own object UUID (`id`) → keep outer rows
	 * whose `learnerRef` is in that set (match: 'scopeField').
	 */
	public const CHILD_JOIN = [
		'register' => self::REGISTER,
		'schema' => 'learner-profile',
		'scopeField' => 'guardianRefs',
		'targetField' => 'id',
		'match' => 'scopeField',
	];

	private const REGISTER = 'learniq';

	private const PARENT_GROUP_MEMBERSHIPS_FIELDS = [
		'learnerRef',
		'cohortId',
		'cohortName',
	];

	private const PARENT_GROUP_MEMBERSHIPS_COLUMNS = [
		['field' => 'cohortName', 'label' => 'Group'],
	];

	private const PARENT_REPORT_SUBJECT_GRADES_COLUMNS = [
		['field' => 'subjectName', 'label' => 'Subject'],
		['field' => 'periodAverage', 'label' => 'Grade'],
	];

	private const PARENT_REPORT_CARD_GRADES_FIELDS = [
		'learnerRef',
		'periodName',
		'gradeLines',
	];

	private const PARENT_REPORT_CARD_GRADES_COLUMNS = [
		['field' => 'periodName', 'label' => 'Period'],
		['field' => 'gradeLines', 'label' => 'Grades'],
	];

	private const PARENT_CONFERENCE_SIGNUPS_FIELDS = [
		'conferenceRoundId',
		'learnerRef',
		'requestedTeacherIds',
		'notes',
		'lifecycle',
		'slotId',
		'slotLabel',
		'teacherName',
		'startsAt',
		'endsAt',
		'declineNote',
	];

	private const PARENT_CONFERENCE_SLOTS_FIELDS = [
		'learnerRef',
		'teacherId',
		'startsAt',
		'endsAt',
		'location',
		'lifecycle',
		'conferenceRoundId',
		'teacherName',
		'slotLabel',
		'declineNote',
	];

	private const PARENT_CONFERENCE_SLOTS_COLUMNS = [
		['field' => 'startsAt', 'label' => 'Starts'],
		['field' => 'endsAt', 'label' => 'Ends'],
		['field' => 'teacherId', 'label' => 'With', 'render' => 'user'],
		['field' => 'location', 'label' => 'Where'],
		['field' => 'lifecycle', 'label' => 'Status', 'valueLabels' => PortalValueLabels::SLOT_STATUS],
		['field' => 'declineNote', 'label' => 'Reason for declining'],
	];

	private const PARENT_CONFERENCE_ROUNDS_FIELDS = [
		'name',
		'bookingOpensAt',
		'bookingClosesAt',
		'slotDurationMinutes',
		'bookingMode',
	];

	private const PARENT_CONFERENCE_SIGNUPS_COLUMNS = [
		['field' => 'slotLabel', 'label' => 'Time'],
		['field' => 'requestedTeacherIds', 'label' => 'With', 'render' => 'user'],
		['field' => 'notes', 'label' => 'Your note'],
		['field' => 'lifecycle', 'label' => 'Status', 'valueLabels' => PortalValueLabels::SIGNUP_STATUS],
		['field' => 'declineNote', 'label' => 'Reason for declining'],
	];

	private const PARENT_CONFERENCE_ROUNDS_COLUMNS = [
		['field' => 'name', 'label' => 'Conference round'],
		['field' => 'bookingClosesAt', 'label' => 'Book before', 'render' => 'date'],
		['field' => 'slotDurationMinutes', 'label' => 'Minutes per conversation'],
	];

	private const PARENT_CONFERENCE_INVITATIONS_FIELDS = [
		'learnerRef',
		'conferenceRoundId',
		'roundName',
		'bookingClosesAt',
		'bookingMode',
		'status',
	];

	private const PARENT_CONFERENCE_INVITATIONS_COLUMNS = [
		['field' => 'roundName', 'label' => 'Conference round'],
		['field' => 'bookingClosesAt', 'label' => 'Book before'],
	];

	private const PARENT_CONFERENCE_FREE_SLOTS_FIELDS = [
		'conferenceRoundId',
		'teacherId',
		'teacherName',
		'startsAt',
		'endsAt',
		'location',
		'slotLabel',
		'lifecycle',
	];

	private const PARENT_CONFERENCE_FREE_SLOTS_COLUMNS = [
		['field' => 'startsAt', 'label' => 'Starts'],
		['field' => 'endsAt', 'label' => 'Ends'],
		['field' => 'teacherId', 'label' => 'With', 'render' => 'user'],
		['field' => 'location', 'label' => 'Where'],
	];

	private const CONFERENCE_ANSWERED_RULE_MESSAGES = [
		'acknowledged' => [
			'subject' => [
				'nl' => 'Gesprekstijd bevestigd',
				'en' => 'Conference time confirmed',
			],
			'body' => [
				'nl' => 'De leerkracht heeft uw gesprekstijd bevestigd: {startsAt|datetime}, met {teacherName}.',
				'en' => 'The teacher confirmed your conference time: {startsAt|datetime}, with {teacherName}.',
			],
		],
		'declined' => [
			'subject' => [
				'nl' => 'Gesprekstijd gaat niet door',
				'en' => 'Conference time declined',
			],
			'body' => [
				'nl' => 'De leerkracht kan helaas niet op {startsAt|datetime}. U kunt een andere tijd kiezen. Toelichting van de leerkracht: {declineNote}',
				'en' => 'The teacher cannot make {startsAt|datetime}. You can pick another time. The teacher\'s note: {declineNote}',
			],
		],
	];

	private const BOOK_CONFERENCE_SLOT_OPTIONS = [
		'type' => 'collection',
		'register' => self::REGISTER,
		'schema' => 'conference-slot',
		'labelField' => 'slotLabel',
		'valueField' => 'id',
	];

	private const BOOK_CONFERENCE_SLOT_FIELDS = [
		'learnerRef',
		'slotId',
		'notes',
	];

	private const BOOK_CONFERENCE_SLOT_FIELD_CONFIGS = [
		'learnerRef' => ['label' => 'Child', 'required' => true],
		'slotId' => ['label' => 'Time', 'required' => true],
		'notes' => ['label' => 'Anything the teacher should know beforehand'],
	];

	private const CANCEL_CONFERENCE_TIME_ROW_WHEN = [
		'field' => 'lifecycle',
		'in' => ['booked', 'acknowledged'],
	];

	private const CREATE_CONFERENCE_SIGNUP_ROUND_OPTIONS = [
		'type' => 'collection',
		'register' => self::REGISTER,
		'schema' => 'conference-round',
		'labelField' => 'name',
		'valueField' => 'id',
	];

	private const CREATE_CONFERENCE_SIGNUP_FIELDS = [
		'conferenceRoundId',
		'learnerRef',
		'notes',
	];

	private const CREATE_CONFERENCE_SIGNUP_FIELD_CONFIGS = [
		'conferenceRoundId' => ['label' => 'Conference round', 'required' => true],
		'learnerRef' => ['label' => 'Child', 'required' => true],
		'notes' => ['label' => 'Anything the teacher should know beforehand'],
	];

	/**
	 * The groups the guardian's children are enrolled in, not listed in the
	 * portal menu. Portaliq reads it to know which group news reaches the
	 * guardian (`guardianAudience.groups`, on `cohortId`). The column shows
	 * the enrolment's readable copy of the group's name, `cohortName`
	 * (ReadableCopyStamp): portaliq leaves a uuid out of a cell, so a
	 * `cohortId` column read empty, and the copy lets the guardian read the
	 * name without reading the cohort itself (parent-groups-read-by-name).
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/portal-contribution/spec.md
	 * @spec openspec/changes/parent-groups-read-by-name/specs/portal-contribution/spec.md#requirement-the-guardian-reads-the-name-of-the-childs-group
	 */
	public function groupMembershipsCollection(array $childJoin): array {
		return [
			'id' => 'parentGroupMemberships',
			'register' => self::REGISTER,
			'schema' => 'enrolment',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'guardianRef',
			'via' => $childJoin,
			'groupByField' => 'learnerRef',
			'label' => "Your child's group",
			'listable' => false,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_GROUP_MEMBERSHIPS_FIELDS,
			'columns' => self::PARENT_GROUP_MEMBERSHIPS_COLUMNS,
		];

	}//end groupMembershipsCollection()

	/**
	 * The child's latest report, one row per subject, for the bars of the
	 * child's page (board Detail "Laatste rapport"). Only a published card
	 * ever has rows (ReportSubjectGradeRows writes them on publish), so a
	 * draft never reaches a guardian.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-latest-report-reads-as-one-bar-per-subject
	 */
	public function reportSubjectGradesCollection(array $childJoin): array {
		return [
			'id' => 'parentReportSubjectGrades',
			'register' => self::REGISTER,
			'schema' => 'report-subject-grade',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'guardianRef',
			'via' => $childJoin,
			'groupByField' => 'learnerRef',
			'defaultSort' => ['field' => 'position', 'direction' => 'asc'],
			'label' => 'Latest report',
			'listable' => false,
			'minTrust' => 'substantial',
			'fields' => ['learnerRef', 'subjectName', 'periodAverage', 'passed', 'position', 'caption', 'mentorComment'],
			'columns' => self::PARENT_REPORT_SUBJECT_GRADES_COLUMNS,
		];

	}//end reportSubjectGradesCollection()

	/**
	 * The grades on the child's published report cards, for the guardian.
	 *
	 * A primary school records no grade entries, only report cards, so
	 * `parentGrades` (over `grade-entry`) stays empty for its guardians. This
	 * collection reads `report-card` through the same reverse `via` join as
	 * every parent read, behind the same lifecycle filter as
	 * `parentReportCards`: only a card in `published-to-parents` is ever
	 * read, so a draft or a card still in review never reaches a guardian.
	 *
	 * Portaliq shows a nested list as one cell and leaves every uuid out, so
	 * `subjectGrades` itself would read "7,9, Yes" without a subject or a
	 * period. The collection shows the readable copies the server keeps
	 * beside it instead (ReportCardGradeLines): `periodName` and
	 * `gradeLines`, one line per subject. Pupil tracking results (Cito,
	 * `lvs-result`) are not report card grades and are not read here.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/portal-parent-report-card-grades/specs/portal-contribution/spec.md#requirement-the-parent-audience-reads-the-grades-on-the-childs-published-report-cards
	 */
	public function reportCardGradesCollection(array $childJoin): array {
		return [
			'id' => 'parentReportCardGrades',
			'register' => self::REGISTER,
			'schema' => 'report-card',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'guardianRef',
			'via' => $childJoin,
			'groupByField' => 'learnerRef',
			'filter' => ['lifecycle' => 'published-to-parents'],
			'label' => "My child's report card grades",
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_REPORT_CARD_GRADES_FIELDS,
			'columns' => self::PARENT_REPORT_CARD_GRADES_COLUMNS,
		];

	}//end reportCardGradesCollection()

	/**
	 * The guardian's parent-teacher conference collections: the rounds open
	 * to one of their children, the free times they can book, their bookings
	 * and the conversation times.
	 *
	 * All four go through the same reverse `via` join as every parent read. A round is matched on `invitedLearnerRefs`, which
	 * the round's `send-invitations` transition fills
	 * (ConferenceInvitationAction), and only a round in `booking-open` is
	 * listed. A free time is matched on `eligibleLearnerRefs` (the invited
	 * pupils of that teacher's groups, ConferenceFreeSlotGenerator) and only
	 * a slot in `free` is listed. The free times come BEFORE the times:
	 * portaliq fills the booking form's time picker from the first
	 * collection over `conference-slot`.
	 *
	 * Field names here are read by the portal calendar (lane lq-record):
	 * `startsAt`, `endsAt`, `teacherId`, `teacherName`, `location`,
	 * `lifecycle`, `conferenceRoundId`, `slotLabel`. Add, never rename.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<int, array<string, mixed>> Parent conference collections.
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	public function conferenceCollections(array $childJoin): array {
		return [
			$this->roundsCollection(childJoin: $childJoin),
			$this->invitationsCollection(childJoin: $childJoin),
			$this->freeSlotsCollection(childJoin: $childJoin),
			$this->signupsCollection(childJoin: $childJoin),
			$this->bookedSlotsCollection(childJoin: $childJoin),
		];

	}//end conferenceCollections()

	/**
	 * The conference rounds open for booking that one of the guardian's
	 * children is invited to.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
	 */
	private function roundsCollection(array $childJoin): array {
		return [
			'id' => 'parentConferenceRounds',
			...$this->childScoped(schema: 'conference-round', scopeField: 'invitedLearnerRefs', childJoin: $childJoin),
			'filter' => ['lifecycle' => 'booking-open'],
			'label' => 'Parent-teacher conferences you can book',
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_CONFERENCE_ROUNDS_FIELDS,
			'columns' => self::PARENT_CONFERENCE_ROUNDS_COLUMNS,
		];

	}//end roundsCollection()

	/**
	 * The guardian's conference bookings, grouped per child.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
	 */
	private function signupsCollection(array $childJoin): array {
		return [
			'id' => 'parentConferenceSignups',
			...$this->childScoped(schema: 'conference-signup', scopeField: 'learnerRef', childJoin: $childJoin),
			'groupByField' => 'learnerRef',
			'label' => 'Your conference bookings',
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_CONFERENCE_SIGNUPS_FIELDS,
			'columns' => self::PARENT_CONFERENCE_SIGNUPS_COLUMNS,
		];

	}//end signupsCollection()

	/**
	 * The conference times booked for the guardian's children, each with the
	 * cancel row action.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	private function bookedSlotsCollection(array $childJoin): array {
		return [
			'id' => 'parentConferenceSlots',
			...$this->childScoped(schema: 'conference-slot', scopeField: 'learnerRef', childJoin: $childJoin),
			'groupByField' => 'learnerRef',
			'label' => 'Your conference times',
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_CONFERENCE_SLOTS_FIELDS,
			'columns' => self::PARENT_CONFERENCE_SLOTS_COLUMNS,
			'rowActions' => ['cancelConferenceTime'],
		];

	}//end bookedSlotsCollection()

	/**
	 * The scope every conference collection shares: the schema, read through
	 * the reverse `via` join on the guardian's children.
	 *
	 * @param string               $schema     The schema read.
	 * @param string               $scopeField The field matched against the children.
	 * @param array<string, mixed> $childJoin  The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> register, schema, scopeField, scopeClaim and via.
	 */
	private function childScoped(string $schema, string $scopeField, array $childJoin): array {
		return [
			'register' => self::REGISTER,
			'schema' => $schema,
			'scopeField' => $scopeField,
			'scopeClaim' => 'guardianRef',
			'via' => $childJoin,
		];

	}//end childScoped()

	/**
	 * One row per child of the guardian per conference round that child may
	 * still book a time in, for the overview's tasks ("Kies een tijd voor
	 * het oudergesprek van Sami"). ConferenceInvitations keeps the rows: a
	 * child who already has a time, or a round no longer open, has no open
	 * row. Read through the same reverse `via` join on `learnerRef` as every
	 * parent read, so only the guardian's own children are ever listed. Not
	 * in the menu: the overview's task opens the conferences invitation page.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-reads-one-task-per-child-with-the-childs-name
	 */
	private function invitationsCollection(array $childJoin): array {
		return [
			'id' => 'parentConferenceInvitations',
			...$this->childScoped(schema: 'conference-invitation', scopeField: 'learnerRef', childJoin: $childJoin),
			'groupByField' => 'learnerRef',
			'filter' => ['status' => 'open'],
			'label' => 'Conversations still to book',
			'listable' => false,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_CONFERENCE_INVITATIONS_FIELDS,
			'columns' => self::PARENT_CONFERENCE_INVITATIONS_COLUMNS,
		];

	}//end invitationsCollection()

	/**
	 * The free times the guardian can book for one of their children.
	 *
	 * @param array<string, mixed> $childJoin The shared reverse `via` join descriptor.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	private function freeSlotsCollection(array $childJoin): array {
		return [
			'id' => 'parentConferenceFreeSlots',
			...$this->childScoped(schema: 'conference-slot', scopeField: 'eligibleLearnerRefs', childJoin: $childJoin),
			'filter' => ['lifecycle' => 'free'],
			'label' => 'Free times you can book',
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::PARENT_CONFERENCE_FREE_SLOTS_FIELDS,
			'columns' => self::PARENT_CONFERENCE_FREE_SLOTS_COLUMNS,
		];

	}//end freeSlotsCollection()

	/**
	 * The change rule that tells a guardian the teacher answered their
	 * booking: acknowledged, or declined with the teacher's note.
	 *
	 * The booking holds the guardian's learniq reference (`guardianRef`), not
	 * their portal reference, so the rule names its recipients by that claim
	 * (portaliq claim-addressed-change-notices): portaliq tells the portal
	 * accounts whose `claims.learniq.guardianRef` the booking holds, and only
	 * when that account may read the booking through this collection. Only
	 * `acknowledged` and `declined` have words, so a booking the parent
	 * cancels themselves, or any other move, is not reported. Placeholders
	 * name fields the bookings collection shows the guardian; portaliq drops
	 * the rule otherwise.
	 *
	 * @return array<string, mixed> The rule.
	 *
	 * @spec openspec/changes/conference-answer-notice/specs/parent-conferences/spec.md
	 */
	public function conferenceAnsweredRule(): array {
		return [
			'ruleKey' => 'conference.answered',
			'collection' => 'parentConferenceSignups',
			'on' => ['field' => 'lifecycle', 'operator' => 'changed'],
			'titleField' => 'slotLabel',
			'recipients' => ['field' => 'guardianRef', 'claim' => 'guardianRef'],
			'messages' => self::CONFERENCE_ANSWERED_RULE_MESSAGES,
		];

	}//end conferenceAnsweredRule()

	/**
	 * Every conference action of the guardian: book a free time, cancel it,
	 * and ask for a conversation in a round the school plans.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	public function conferenceActions(): array {
		return [
			$this->bookSlotAction(),
			$this->cancelTimeAction(),
			$this->conferenceSignupAction(),
		];

	}//end conferenceActions()

	/**
	 * The guardian picks a free time for their child.
	 *
	 * A ConferenceSignup create naming the child and the slot. Portaliq
	 * stamps the guardian's reference into `guardianRef` and refuses a child
	 * that is not the guardian's (`crossRefs`). ConferenceSlotBookingStamp
	 * then checks the slot may be booked for that child and claims it under
	 * a lock, so two families never get the same time.
	 *
	 * @return array<string, mixed> The create action.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	private function bookSlotAction(): array {
		return [
			'id' => 'bookConferenceSlot',
			'type' => 'create',
			// "Kies een tijd": a free time in a round with direct booking.
			'label' => 'Choose a time',
			'register' => self::REGISTER,
			'schema' => 'conference-signup',
			'scopeField' => 'guardianRef',
			'scopeClaim' => 'guardianRef',
			'minTrust' => 'substantial',
			'fields' => self::BOOK_CONFERENCE_SLOT_FIELDS,
			// A booking without a time is no booking: portaliq requires both on
			// this form and refuses an empty one before the write (portaliq#1139),
			// while a preference request keeps no time at all.
			'requiredFields' => ['learnerRef', 'slotId'],
			'crossRefs' => ['learnerRef' => $this->childCrossRef()],
			'optionsProviders' => [
				'learnerRef' => $this->childOptions(),
				'slotId' => self::BOOK_CONFERENCE_SLOT_OPTIONS,
			],
			'fieldConfigs' => self::BOOK_CONFERENCE_SLOT_FIELD_CONFIGS,
			'submitLabel' => 'Book this time',
			'successMessage' => 'The time is yours. The teacher still acknowledges it; you see the status under your conference times.',
		];

	}//end bookSlotAction()

	/**
	 * The guardian cancels a time they booked, until the booking window
	 * closes. The server sets the state; ConferenceSlotBookingSync refuses a
	 * cancel after the window and offers the time to other families again.
	 *
	 * `rowWhen` (portaliq update-row-action-condition) shows the button only
	 * on a booked or acknowledged time, the states a parent may cancel. It
	 * only hides the button: the window, which the row cannot express, and
	 * every other refusal stay with ConferenceSlotBookingSync.
	 *
	 * @return array<string, mixed> The update action.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-is-offered-a-cancel-only-on-a-time-that-can-still-be-cancelled
	 */
	private function cancelTimeAction(): array {
		return [
			'id' => 'cancelConferenceTime',
			'type' => 'update',
			'label' => 'Cancel this time',
			'register' => self::REGISTER,
			'schema' => 'conference-slot',
			'scopeField' => 'guardianRef',
			'scopeClaim' => 'guardianRef',
			'minTrust' => 'substantial',
			'fields' => ['lifecycle'],
			'set' => ['lifecycle' => 'cancelled'],
			'rowWhen' => self::CANCEL_CONFERENCE_TIME_ROW_WHEN,
			'submitLabel' => 'Cancel this time',
			'successMessage' => 'The time is cancelled. You can book another free time while booking is open.',
		];

	}//end cancelTimeAction()


	/**
	 * The guardian asks for a parent-teacher conversation for their child,
	 * in a round where the school plans the times (preference booking).
	 *
	 * Portaliq stamps the guardian's own learniq reference into `guardianRef`
	 * (the scope claim) and refuses a child that is not the guardian's
	 * (`crossRefs`). ConferenceSignupPortalStamp then checks the round is open
	 * to that child, stamps the child's user id, the tenant and `submitted`,
	 * and fills the requested teachers from the child's group when the
	 * guardian names none.
	 *
	 * @return array<string, mixed> The create action.
	 *
	 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
	 */
	private function conferenceSignupAction(): array {
		return [
			'id' => 'createConferenceSignup',
			'type' => 'create',
			// "Stuur uw voorkeur": the school plans the time, so no time field.
			'label' => 'Send your preference',
			'register' => self::REGISTER,
			'schema' => 'conference-signup',
			'scopeField' => 'guardianRef',
			'scopeClaim' => 'guardianRef',
			'minTrust' => 'substantial',
			'fields' => self::CREATE_CONFERENCE_SIGNUP_FIELDS,
			'requiredFields' => ['conferenceRoundId', 'learnerRef'],
			'crossRefs' => ['learnerRef' => $this->childCrossRef()],
			'optionsProviders' => [
				'learnerRef' => $this->childOptions(),
				'conferenceRoundId' => self::CREATE_CONFERENCE_SIGNUP_ROUND_OPTIONS,
			],
			'fieldConfigs' => self::CREATE_CONFERENCE_SIGNUP_FIELD_CONFIGS,
			'submitLabel' => 'Send my preference',
			'successMessage' => 'Your preference is in. The school plans the times, and you see yours under your conference times.',
		];

	}//end conferenceSignupAction()

	/**
	 * The parent contribution with its pages (see pages()).
	 *
	 * @param array<string, mixed> $contribution The contribution, with collections and actions.
	 *
	 * @return array<string, mixed> The same contribution with `pages`.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	public function withPages(array $contribution): array {
		$contribution['pages'] = $this->pages(collections: $contribution['collections'], actions: $contribution['actions']);

		return $contribution;

	}//end withPages()

	/**
	 * The parent pages: one per listable collection, built the way portaliq
	 * builds its default pages (the collection's create form, the table, the
	 * selected row), with one difference. Portaliq puts the FIRST create
	 * action of a schema on every page of that schema, and both conference
	 * forms create a `conference-signup`; so the free times page carries
	 * "Book a time" and the bookings page carries the request form of a
	 * round the school plans.
	 *
	 * Page ids are the collection ids, as portaliq's own, so the site's
	 * routes (`/mijn/learniq/<collection>`) stay the same.
	 *
	 * @param array<int, array<string, mixed>> $collections The parent collections.
	 * @param array<int, array<string, mixed>> $actions The parent actions.
	 *
	 * @return array<int, array<string, mixed>> The pages.
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
	 */
	public function pages(array $collections, array $actions): array {
		$forms = [
			'parentConferenceFreeSlots' => 'bookConferenceSlot',
			'parentConferenceSignups' => 'createConferenceSignup',
		];
		$pages = [];
		foreach ($collections as $collection) {
			if (($collection['listable'] ?? true) !== true) {
				continue;
			}

			$id = (string)$collection['id'];
			$form = ($forms[$id] ?? $this->firstCreateFor(schema: (string)$collection['schema'], actions: $actions));
			$blocks = [];
			if ($form !== null) {
				$blocks[] = ['type' => 'action', 'action' => $form];
			}

			$blocks[] = ['type' => 'collection', 'collection' => $id];
			$blocks[] = ['type' => 'detail', 'collection' => $id];
			$pages[] = ['id' => $id, 'label' => (string)($collection['label'] ?? $id), 'blocks' => $blocks];
		}

		return $pages;

	}//end pages()

	/**
	 * The first create action for a schema, as portaliq picks it.
	 *
	 * @param string $schema The collection's schema.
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

	/**
	 * The cross reference that proves a `learnerRef` names one of the
	 * guardian's own children: a direct read of `learner-profile` whose
	 * `guardianRefs` list holds the guardian's claim.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-can-report-a-childs-absence-validated-against-the-callers-own-children-req-pcon-007
	 */
	public function childCrossRef(): array {
		return [
			'register' => self::REGISTER,
			'schema' => 'learner-profile',
			'scopeField' => 'guardianRefs',
			'scopeClaim' => 'guardianRef',
			'required' => true,
		];

	}//end childCrossRef()

	/**
	 * A child picker over the guardian's own children.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-can-report-a-childs-absence-validated-against-the-callers-own-children-req-pcon-007
	 */
	public function childOptions(): array {
		return [
			'type' => 'collection',
			'register' => self::REGISTER,
			'schema' => 'learner-profile',
			'labelField' => 'givenName',
			// The card's second line, "Groep 7 · Meester Daan" (wilgenboom/MobielDetail).
			'descriptionField' => 'groupLabel',
			'valueField' => 'id',
		];

	}//end childOptions()
}//end class
