<?php

/**
 * Learniq StudentBpvPages
 *
 * The pupil's BPV declarations: her placement, her weeks of realised hours,
 * her work processes and supervisors, and the two forms that write hours.
 * Split out of StudentPortalPages, which keeps her timetable, homework,
 * overview and menu.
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
 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Builds the pupil's BPV collections and hour actions.
 *
 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
 */
class StudentBpvPages {

	private const REGISTER = 'learniq';

	private const STUDENT_BPV_PLACEMENTS = [
		// Her own placement, so her hours have something to be about.
		// Without it the week form could only ask her to type a uuid:
		// portaliq fills a `collection` option provider from the
		// subject-scoped collection over that schema, and a pupil had
		// none (internship-hours).
		'id' => 'studentBpvPlacements',
		'register' => self::REGISTER,
		'schema' => 'bpv-placement',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My placement',
		'listable' => true,
		'minTrust' => 'low',
		// Followed like a case: the placement has steps (placement-steps-and-assessment-draft).
		'kind' => 'cases',
		'steps' => ['label' => 'Where do you stand?', 'provider' => 'bpvPlacementSteps'],
		// The facts her trainer reads too, plus the two lists for today's hours (StudentHoursToday).
		'fields' => [...StudentHoursToday::AGREEMENT_FIELDS, 'workdays', 'hourDayDates'],
		'detail' => ['fields' => StudentHoursToday::AGREEMENT_FIELDS],
		'columns' => [
			['field' => 'trainingCompanyName', 'label' => 'Training company'],
			['field' => 'hoursApprovedTotal', 'label' => 'Hours approved'],
			['field' => 'agreedHours', 'label' => 'Agreed hours'],
		],
		// Words on the record, never field keys such as "Period From" (REPORT-2, item 8).
		'fieldConfigs' => [
			'trainingCompanyName' => ['label' => 'Training company'],
			'periodFrom'          => ['label' => 'From'],
			'periodTo'            => ['label' => 'Until'],
			'agreedHours'         => ['label' => 'Agreed hours'],
			'hoursApprovedTotal'  => ['label' => 'Hours approved'],
			'hoursWaitingTotal'   => ['label' => 'Waiting for approval'],
			'hoursReturnedTotal'  => ['label' => 'Sent back'],
			'lifecycle'           => ['label' => 'Status', 'valueLabels' => PortalValueLabels::PLACEMENT_STATUS],
			'workdaysLabel'       => ['label' => 'Workdays'],
			'workplaceAddress'    => ['label' => 'Address'],
			'qualificationName'   => ['label' => 'Qualification'],
			'crebo'               => ['label' => 'Crebo'],
		],
	];

	private const STUDENT_HOUR_WEEKS_FIELDS = [
		'learnerRef',
		'bpvPlacementId',
		'isoWeek',
		'hoursSubmitted',
		'submittedAt',
		'hoursApproved',
		'approvedByName',
		'approvedAt',
		'note',
		'lifecycle',
	];

	private const STUDENT_HOUR_WEEKS_COLUMNS = [
		['field' => 'isoWeek', 'label' => 'Week'],
		['field' => 'hoursSubmitted', 'label' => 'Hours you entered'],
		// When she sent it, which is what answers "have I actually handed in week 39?" while the week waits.
		['field' => 'submittedAt', 'label' => 'Sent on', 'render' => 'date'],
		['field' => 'hoursApproved', 'label' => 'Hours approved'],
		// A corrected week says so in words. Reading "approved"
		// over a number she did not write is exactly how a
		// correction becomes silent.
		['field' => 'lifecycle', 'label' => 'Status', 'valueLabels' => PortalValueLabels::HOUR_WEEK_STATUS],
	];

	private const STUDENT_SCHOOL_COACHES = [
		'id' => 'studentSchoolCoaches',
		'register' => self::REGISTER,
		'schema' => 'staff',
		'scopeField' => 'ncUserId',
		'scopeClaim' => 'learnerRef',
		// Reverse join: a staff row counts when its user id is the
		// schoolCoachId of a placement of this student.
		'via' => [
			'register' => self::REGISTER,
			'schema' => 'bpv-placement',
			'scopeField' => 'learnerRef',
			'targetField' => 'schoolCoachId',
			'match' => 'scopeField',
		],
		'label' => 'Your BPV supervisor at school',
		'listable' => false,
		'minTrust' => 'low',
		'fields' => ['ncUserId'],
		'columns' => [
			['field' => 'ncUserId', 'label' => 'BPV supervisor', 'render' => 'user'],
		],
	];

	private const STUDENT_TRAINERS = [
		'id' => 'studentTrainers',
		'register' => self::REGISTER,
		'schema' => 'praktijkopleider',
		// Not read in forward join mode; portaliq matches the row's own id.
		'scopeField' => 'trainingCompanyName',
		'scopeClaim' => 'learnerRef',
		// Forward join: a trainer counts when her own id is a placement's
		// practicalTrainerId of a placement of this student.
		'via' => [
			'register' => self::REGISTER,
			'schema' => 'bpv-placement',
			'scopeField' => 'learnerRef',
			'targetField' => 'practicalTrainerId',
		],
		'label' => 'Your trainer',
		'listable' => false,
		'minTrust' => 'low',
		'fields' => ['givenName', 'familyName', 'trainingCompanyName'],
	];

	private const STUDENT_WORK_PROCESSES_COLUMNS = [
		['field' => 'werkprocesCode', 'label' => 'Code'],
		['field' => 'werkprocesLabel', 'label' => 'Work process'],
		['field' => 'hoursSpent', 'label' => 'Hours'],
		['field' => 'selfAssessment', 'label' => 'Your estimate', 'valueLabels' => PortalValueLabels::SELF_ASSESSMENT],
	];

	private const SUBMIT_HOUR_WEEK_CROSS_REFS = [
		'bpvPlacementId' => [
			'register' => self::REGISTER,
			'schema' => 'bpv-placement',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'required' => true,
		],
	];

	/**
	 * The student's placements to choose from, by the company's name.
	 */
	public const PLACEMENT_OPTIONS = [
		'type' => 'collection',
		'register' => self::REGISTER,
		'schema' => 'bpv-placement',
		'labelField' => 'trainingCompanyName',
		'valueField' => 'id',
	];

	private const SUBMIT_HOUR_WEEK_OPTIONS_PROVIDERS = [
		'bpvPlacementId' => self::PLACEMENT_OPTIONS,
	];

	private const SUBMIT_HOUR_WEEK_FIELD_CONFIGS = [
		'bpvPlacementId' => ['label' => 'Your placement', 'required' => true],
		'isoWeek' => ['label' => 'The week, as 2026-W39', 'required' => true],
		'hoursSubmitted' => ['label' => 'Hours you worked', 'required' => true],
	];

	/**
	 * The phone form of one day (board MobileDetail): the placement and the
	 * day, when she started and stopped, her break, what she did and the work
	 * processes it belongs to, and whether she keeps the week or sends it.
	 */
	private const WRITE_HOUR_DAY_FIELDS = [
		'bpvPlacementId',
		'date',
		'startTime',
		'endTime',
		'breakMinutes',
		'description',
		'werkprocesCodes',
		'send',
	];

	private const WRITE_HOUR_DAY_OPTIONS_PROVIDERS = [
		'bpvPlacementId' => self::PLACEMENT_OPTIONS,
		'breakMinutes' => [
			'type' => 'static',
			'options' => [
				['value' => '0', 'label' => 'No break'],
				['value' => '30', 'label' => '30 minutes'],
				['value' => '60', 'label' => '60 minutes'],
			],
		],
		// Her own work process rows: portaliq fills a collection provider
		// from her subject-scoped read of the schema.
		'werkprocesCodes' => [
			'type' => 'collection',
			'register' => self::REGISTER,
			'schema' => 'werkproces-progress',
			'labelField' => 'werkprocesLabel',
			'valueField' => 'werkprocesCode',
		],
		'send' => [
			'type' => 'static',
			'options' => [
				['value' => 'keep', 'label' => 'Keep for later'],
				['value' => 'send', 'label' => 'Send to your workplace trainer'],
			],
		],
	];

	private const WRITE_HOUR_DAY_FIELD_CONFIGS = [
		'bpvPlacementId' => ['label' => 'Your placement', 'required' => true],
		'date' => ['label' => 'Which day, as 2026-10-05', 'required' => true],
		'startTime' => ['label' => 'Started at, as 08:00', 'required' => true],
		'endTime' => ['label' => 'Stopped at, as 16:30', 'required' => true],
		'breakMinutes' => ['label' => 'Break', 'widget' => 'choices'],
		'description' => ['label' => 'What did you do?', 'size' => 'large'],
		'werkprocesCodes' => ['label' => 'Which work process does this belong to? You may choose more than one.'],
		'send' => ['label' => 'Send now or later?', 'required' => true, 'widget' => 'choices'],
	];

	/**
	 * Her own BPV placement and her weeks of realised hours.
	 *
	 * Both are declared because one needs the other: portaliq fills a
	 * `collection` option provider from the subject-scoped collection over that
	 * schema, so without a placement collection the week form could only ask
	 * her to type a uuid.
	 *
	 * @return array<int, array<string, mixed>> Two collections.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 */
	public function bpvCollections(): array {
		return [
		self::STUDENT_BPV_PLACEMENTS,
		$this->hourWeeksCollection(),
		$this->workProcessesCollection(),
		...$this->supervisorCollections(),
		];

	}//end bpvCollections()

	/**
	 * Her weeks of realised hours, with both numbers on each week.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 */
	private function hourWeeksCollection(): array {
		return [
			'id' => 'studentHourWeeks',
			'register' => self::REGISTER,
			'schema' => 'bpv-hour-week',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'label' => 'My hours',
			'listable' => true,
			'minTrust' => 'low',
			// She reads her own number, when she sent it, the number her
			// trainer approved, the note and who approved it: being overruled
			// is visible rather than silent (internship-hours).
			//
			// `submittedBy` is deliberately NOT projected. On her own page it
			// is always her own profile uuid, because the schema holds a
			// LearnerProfile and the server derives it from the placement, so
			// it is a value that never varies and tells her nothing. It stays
			// what the school reads afterwards, and the e2e asserts it from an
			// admin read, where it is evidence that the stamp ran.
			'fields' => self::STUDENT_HOUR_WEEKS_FIELDS,
			'columns' => self::STUDENT_HOUR_WEEKS_COLUMNS,
		];
	}//end hourWeeksCollection()

	/**
	 * Who supervises her placement, readable by her alone: the trainer at the
	 * company (praktijkopleider), joined through her own placements' trainer
	 * reference, and her coach at school, joined through their coach user id
	 * (board Detail, "Je begeleiders"). Names and the company only, never a
	 * phone number or an e-mail address.
	 *
	 * @return array<int, array<string, mixed>> Two collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-placement-page-shows-the-agreements-and-the-work-processes
	 */
	public function supervisorCollections(): array {
		return [
			self::STUDENT_TRAINERS,
			self::STUDENT_SCHOOL_COACHES,
		];
	}//end supervisorCollections()

	/**
	 * Her own record per work process of her placement: the hours she spent
	 * on it and her own estimate (board Detail, "Werkprocessen"). Read on her
	 * placement page only, narrowed to the open placement.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-placement-page-shows-the-agreements-and-the-work-processes
	 */
	public function workProcessesCollection(): array {
		return [
			'id' => 'studentWorkProcesses',
			'register' => self::REGISTER,
			'schema' => 'werkproces-progress',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'label' => 'Work processes',
			'listable' => false,
			'minTrust' => 'low',
			'fields' => ['learnerRef', 'bpvPlacementId', 'werkprocesCode', 'werkprocesLabel', 'hoursSpent', 'selfAssessment'],
			'columns' => self::STUDENT_WORK_PROCESSES_COLUMNS,
			// "Nu invullen" on each row: her own estimate, nothing else.
			'rowActions' => [StudentSelfAssessment::ACTION],
		];
	}//end workProcessesCollection()

	/**
	 * She enters a week of her own placement's hours.
	 *
	 * Only the placement, the week and the hours: who she is, when she sent it,
	 * which school it belongs to, the hours her trainer approves and the state
	 * are all server-written (HourWeekSubmissionStamp, PortalHourWeekApproval).
	 *
	 * @return array<string, mixed> The create action.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 */
	public function hourWeekAction(): array {
		return [
		'id' => 'submitHourWeek',
		'type' => 'create',
		'label' => 'Enter the hours of a week',
		'register' => self::REGISTER,
		'schema' => 'bpv-hour-week',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'minTrust' => 'low',
		'fields' => ['bpvPlacementId', 'isoWeek', 'hoursSubmitted'],
		// The placement must be her own. Portaliq stamps `learnerRef`
		// from her claim, but `bpvPlacementId` comes from the form, so
		// without this guard she could file hours against another
		// student's placement and HourWeekTotalRollup would add them to
		// that placement's total.
		'crossRefs' => self::SUBMIT_HOUR_WEEK_CROSS_REFS,
		// And she picks it from her own placements rather than typing a
		// uuid, the way her guardian picks a child.
		'optionsProviders' => self::SUBMIT_HOUR_WEEK_OPTIONS_PROVIDERS,
		'fieldConfigs' => self::SUBMIT_HOUR_WEEK_FIELD_CONFIGS,
		'submitLabel' => 'Send these hours',
		'successMessage' => 'Your hours are with your workplace trainer. You see her decision in the list.',
		];
	}//end hourWeekAction()

	/**
	 * She writes the hours of one day (board MobileDetail): the day becomes a
	 * line of her week, created as a draft when she has none for it, and she
	 * keeps the week for later or sends it to her workplace trainer.
	 *
	 * Through learniq's own endpoint, because a day is a line inside the week
	 * that must be added or replaced, not a record of its own. The placement
	 * is checked there to be hers, and the hours are worked out there, never
	 * taken from the form. Her photo of the day goes beside the fields
	 * (portaliq an-endpoint-form-may-carry-files): learniq keeps it in the
	 * week's folder and names it on the day line (HourDayPhoto). A portaliq
	 * without that answer drops `files`, and the form asks no photo.
	 *
	 * @return array<string, mixed> The endpoint-forward action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-student-writes-hours-per-day-and-keeps-a-draft
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	public function hourDayAction(): array {
		return [
			'id' => 'writeHourDay',
			'type' => 'endpoint-forward',
			'label' => 'Write the hours of a day',
			'endpoint' => '/apps/learniq/api/portal/hour-weeks/day',
			'method' => 'POST',
			'minTrust' => 'low',
			'subjectField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'fields' => self::WRITE_HOUR_DAY_FIELDS,
			'optionsProviders' => self::WRITE_HOUR_DAY_OPTIONS_PROVIDERS,
			'fieldConfigs' => self::WRITE_HOUR_DAY_FIELD_CONFIGS,
			// One photo of the day (board esdoornveen/MobielDetail "Foto toevoegen", bpv-hours-per-day T4).
			'files' => ['field' => 'photo', 'max' => 1, 'maxBytes' => 10485760, 'label' => 'Add a photo'],
			'submitLabel' => 'Save this day',
			'successMessage' => 'Your day is saved. A week you sent is with your workplace trainer; a week you keep waits for you.',
		];
	}//end hourDayAction()

}//end class
