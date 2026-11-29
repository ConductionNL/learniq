<?php

/**
 * Learniq TrainerSitePages
 *
 * The workplace trainer's pages on the site, as
 * `site-workplace-trainer-portal-design` and the mockup `LearniqTrainer.dc.html`
 * describe them, built only from keys portaliq development keeps today: an
 * overview on `/mijn` (`home: true`), a menu group, a page per section, and
 * `limit`/`sort` on the list blocks.
 *
 * Also declares `poWerkprocesAssessments`: the assessments this trainer wrote,
 * matched directly on `assessorId`, so she reads back what she submitted.
 *
 * The mockup's hours approval, the derived "volgende stap" and the school
 * contact are not here: learniq holds no BPV hours record, a card cannot carry
 * a derived value, and the school coach is kept out of the trainer's
 * projection on purpose. They stay in the change's tasks.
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
 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

use OCA\Learniq\Service\Today\BpvHoursReminder;

/**
 * Builds the trainer's own-assessment collection, her overview and her menu.
 *
 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-every-trainer-label-on-the-site-reads-in-dutch-school-terms-explained
 */
class TrainerSitePages {

	private const REGISTER = 'learniq';

	/**
	 * One line per school term a workplace trainer meets on her forms, shown
	 * as the help text of the first field that names the term. Dutch through
	 * `PortalLabelTranslator` (`help` is a visible key).
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-every-trainer-label-on-the-site-reads-in-dutch-school-terms-explained
	 */
	public const SCHOOL_TERMS = [
		'bpv' => 'BPV (beroepspraktijkvorming) is the part of the training the student learns at your company.',
		'werkproces' => 'A werkproces is one task from the student\'s qualification that you see the student do at work.',
		'kwalificatiedossier' => 'The kwalificatiedossier is the national description of what a student of this training must be able to do.',
		'praktijkovereenkomst' => 'Praktijkovereenkomst (POK): the agreements between you, the student and the school.',
	];

	private const PO_WERKPROCES_ASSESSMENTS_FIELDS = [
		'bpvPlacementId',
		'werkprocesCode',
		'werkprocesLabel',
		'assessment',
		'notes',
		'assessedAt',
		'lifecycle',
	];

	private const PO_WERKPROCES_ASSESSMENTS_COLUMNS = [
		['field' => 'werkprocesLabel', 'label' => 'Work process'],
		['field' => 'assessment', 'label' => 'Judgement', 'valueLabels' => PortalValueLabels::WERKPROCES_ASSESSMENT],
		['field' => 'assessedAt', 'label' => 'Assessed on', 'render' => 'date'],
	];

	private const PO_HOUR_WEEKS_FIELDS = [
		'bpvPlacementId',
		'learnerRef',
		'isoWeek',
		// Readable copies (trainer-reads-whose-week-it-is): whose week it is and its days in words.
		'learnerName',
		'weekLabel',
		'hoursSubmitted',
		'submittedAt',
		'lifecycle',
	];

	private const PO_HOUR_WEEKS_VIA = [
		'register' => self::REGISTER,
		'schema' => 'bpv-placement',
		'scopeField' => 'practicalTrainerId',
		'targetField' => 'id',
		'match' => 'scopeField',
	];

	/**
	 * The placement states that still show the student's name to her: every
	 * state but `terminated`. A placement that ended early must not reveal who
	 * the student was (site-workplace-trainer-portal-design T1).
	 */
	public const PO_LEARNERS_PLACEMENT_STATES = [
		'proposed',
		'sbb-verification-pending',
		'confirmed',
		'active',
		'completed',
	];

	/**
	 * The forward one-hop join from her placements to their students: portaliq
	 * reads the placements whose `practicalTrainerId` is her claim and whose
	 * `lifecycle` is not `terminated`, collects each row's `learnerRef`, and
	 * keeps only the learner profiles whose own id is in that set
	 * (`match: id`, the forward direction).
	 */
	private const PO_LEARNERS_VIA = [
		'register' => self::REGISTER,
		'schema' => 'bpv-placement',
		'scopeField' => 'practicalTrainerId',
		'targetField' => 'learnerRef',
		'match' => 'id',
		'when' => ['field' => 'lifecycle', 'in' => self::PO_LEARNERS_PLACEMENT_STATES],
	];

	/**
	 * Names only: birth date, address, contacts and medical data stay in learniq.
	 */
	private const PO_LEARNERS_FIELDS = [
		'givenName',
		'familyName',
	];

	private const PO_LEARNERS_COLUMNS = [
		['field' => 'givenName', 'label' => 'First name'],
		['field' => 'familyName', 'label' => 'Last name'],
	];

	/**
	 * What she reads of a visit: the placement, the kind and the moment. The
	 * school coach's identity stays out of her projection, as on the placement.
	 */
	private const PO_BPV_VISITS_FIELDS = [
		'bpvPlacementId',
		'visitKind',
		'proposedAt',
		'plannedAt',
		'lifecycle',
	];

	private const PO_BPV_VISITS_COLUMNS = [
		['field' => 'visitKind', 'label' => 'Visit', 'valueLabels' => self::VISIT_KIND_LABELS],
		['field' => 'proposedAt', 'label' => 'Proposed moment', 'render' => 'datetime'],
	];

	private const VISIT_KIND_LABELS = [
		'voortgangsbezoek' => 'Progress visit',
		'tussentijds-gesprek' => 'Mid-term assessment',
		'eindgesprek' => 'Final assessment',
	];

	// The student and the days in words before the hours (trainer-reads-whose-week-it-is):
	// "2026-W40" alone did not tell her whose week it was.
	private const PO_HOUR_WEEKS_COLUMNS = [
		['field' => 'learnerName', 'label' => 'Student'],
		['field' => 'weekLabel', 'label' => 'Week'],
		['field' => 'hoursSubmitted', 'label' => 'Hours'],
	];

	private const PO_OVERVIEW_BLOCKS = [
		// The board (school-design esdoornveen, MobielHome of the
		// company): today's date and her name first (lane L2's
		// greeting), then what waits for her as a highlight.
		['type' => 'greeting'],
		// What is waiting for her comes first: the weeks of hours her
		// students entered and nobody has decided yet.
		[
			'type' => 'tasks',
			'label' => 'Hours to approve',
			'display' => 'highlight',
			'collection' => 'poHourWeeks',
			'dueField' => 'submittedAt',
			// The task is titled with the student's name and the week's days (trainer-reads-whose-week-it-is).
			'titleFields' => ['learnerName', 'weekLabel'],
		],
		// Her students by name, each card with its placement period looked
		// up on her placements (a placement's `learnerRef` holds the
		// student's id). A placement card cannot carry the student's name,
		// so the names stand on cards of their own.
		[
			'type' => 'collection',
			'label' => 'My students',
			'collection' => 'poLearners',
			'display' => 'cards',
			'titleFields' => ['givenName', 'familyName'],
			'lookups' => [
				['as' => 'periodFrom', 'collection' => 'poBpvPlacements', 'matchField' => 'learnerRef', 'valueField' => 'periodFrom'],
				['as' => 'periodTo', 'collection' => 'poBpvPlacements', 'matchField' => 'learnerRef', 'valueField' => 'periodTo'],
			],
		],
		// A collection block carries no heading of its own on portaliq
		// today, so the two lists stand on their columns: the placements
		// first, then the three assessments she wrote last.
		[
			'type' => 'collection',
			'label' => 'My BPV placements',
			'collection' => 'poBpvPlacements',
			// The progress card portaliq ships, but only where the
			// placement really agreed a total: a placement without
			// `agreedHours` shows its hours and no bar
			// (internship-hours).
			'display' => 'cards',
			// What each card is called. A card that cannot name itself
			// is merely unhelpful with one placement and unusable with
			// several, because she cannot tell which company a bar
			// belongs to: portaliq's renderer falls back to `name`,
			// `title` and `givenName`, and bpv-placement has none of
			// the three (found live, 4 October 2026; needs
			// ConductionNL/portaliq#1178).
			'titleFields' => ['trainingCompanyName'],
			'progress' => [
				'valueField' => 'hoursApprovedTotal',
				'totalField' => 'agreedHours',
				'label' => 'Hours done',
			],
		],
		[
			'type' => 'collection',
			'collection' => 'poWerkprocesAssessments',
			'limit' => 3,
			'sort' => ['field' => 'assessedAt', 'direction' => 'desc'],
		],
		// A visit date the school coach proposed waits for her answer as well, after what she wrote last
		// (bpv-coach-today-and-placement-board T3).
		[
			'type' => 'tasks',
			'label' => 'Visit dates to agree',
			'collection' => 'poBpvVisits',
			'dueField' => 'proposedAt',
			'titleFields' => ['proposedAt'],
		],
		['type' => 'cta', 'action' => 'approveHourWeek', 'label' => 'Approve hours'],
		['type' => 'cta', 'action' => 'answerBpvVisit', 'label' => 'Answer a visit date'],
		['type' => 'cta', 'action' => 'createWerkprocesAssessment', 'label' => 'Fill in an assessment'],
		['type' => 'cta', 'action' => 'signPraktijkovereenkomst', 'label' => 'Sign the placement agreement'],
		['type' => 'inbox', 'label' => 'Messages', 'limit' => 2],
	];

	private const TRAINER_COLLECTIONS = [
		[
			'id' => 'poBpvPlacements',
			'register' => self::REGISTER,
			'schema' => 'bpv-placement',
			'scopeField' => 'practicalTrainerId',
			'scopeClaim' => 'practicalTrainerId',
			'label' => 'My BPV placements',
			'listable' => true,
			'minTrust' => 'low',
			// Followed like a case: the placement has steps (placement-steps-and-assessment-draft).
			'kind' => 'cases',
			'steps' => ['label' => 'Where does the placement stand?', 'provider' => 'bpvPlacementSteps'],
			'fields' => [
				'practicalTrainerId',
				'learnerRef',
				'curriculumPlanId',
				'trainingCompanyName',
				'periodFrom',
				'periodTo',
				// The two numbers the progress card reads. Portaliq drops
				// a `progress` whose fields the collection does not
				// project, so leaving these out would have drawn cards
				// with no bar (internship-hours).
				'agreedHours',
				'hoursApprovedTotal',
				// What still waits for her and what she sent back
				// (bpv-hours-match-the-board).
				'hoursWaitingTotal',
				'hoursReturnedTotal',
				// The school coach's "Herinneren" (bpv-coach-today-and-placement-board T5):
				// hoursReminderRule() answers its change.
				'hoursReminder',
				'lifecycle',
			],
		],
		[
			'id' => 'poSharedPortfolios',
			'register' => self::REGISTER,
			'schema' => 'portfolio-share',
			'scopeField' => 'sharedWithPracticalTrainerId',
			'scopeClaim' => 'practicalTrainerId',
			...AssessorSitePages::SHARED_PORTFOLIO_LISTING,
		],
	];

	private const CREATE_WERKPROCES_ASSESSMENT_STEPS = [
		[
			'id' => 'werkproces',
			'title' => 'Which work process',
			'description' => 'Choose the placement and the work process you assess.',
			'fields' => [
				'bpvPlacementId',
				'curriculumPlanId',
				'componentId',
				'kwalificatiedossierCode',
				'coreTaskCode',
				'werkprocesCode',
				'werkprocesLabel',
				'competencyId',
			],
		],
		[
			'id' => 'judgement',
			'title' => 'Your judgement',
			'description' => 'Say whether the student is competent in this work process, and why.',
			'fields' => ['assessment', 'notes'],
		],
		['id' => 'check', 'title' => 'Check and send', 'review' => true],
	];

	private const CREATE_WERKPROCES_ASSESSMENT_OPTIONS_PROVIDERS = [
		'bpvPlacementId' => StudentPortalPages::PLACEMENT_OPTIONS,
		'assessment' => [
			'type' => 'static',
			'options' => [
				['value' => 'competent', 'label' => 'Competent'],
				['value' => 'nog-niet-competent', 'label' => 'Not yet competent'],
			],
		],
	];

	/**
	 * The schema portaliq keeps a trainer's unfinished assessment on.
	 *
	 * @var string
	 */
	public const ASSESSMENT_DRAFT_SCHEMA = 'werkproces-assessment-draft';

	private const CREATE_WERKPROCES_ASSESSMENT_FIELDS = [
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
	];

	private const CREATE_WERKPROCES_ASSESSMENT_FIELD_CONFIGS = [
		'bpvPlacementId' => ['label' => 'The placement', 'required' => true],
		'kwalificatiedossierCode' => ['help' => self::SCHOOL_TERMS['kwalificatiedossier']],
		'werkprocesCode' => ['label' => 'Work process code', 'required' => true, 'help' => self::SCHOOL_TERMS['werkproces']],
		'werkprocesLabel' => ['label' => 'Work process', 'required' => true],
		'assessment' => [
			'label' => 'Your judgement',
			'required' => true,
			'widget' => 'choices',
			'valueLabels' => PortalValueLabels::WERKPROCES_ASSESSMENT,
		],
		'notes' => ['label' => 'Why', 'size' => 'large'],
	];

	private const CREATE_WERKPROCES_ASSESSMENT_CONFIRMATION = [
		'title' => 'Your assessment has been sent',
		'body' => 'The school and your student see your judgement. A draft you saved is gone now.',
	];

	private const APPROVE_HOUR_WEEK = [
		'id' => 'approveHourWeek',
		// Through learniq's own endpoint, for the reason the assessment
		// moved there: a portal write carries no assertion, and the
		// assertion is where her sign-in level is.
		'type' => 'endpoint-forward',
		'label' => 'Approve the hours of a week',
		'endpoint' => '/apps/learniq/api/portal/hour-weeks/approve',
		'method' => 'POST',
		'minTrust' => 'low',
		'subjectField' => 'practicalTrainerId',
		'scopeClaim' => 'practicalTrainerId',
		// A return names the day she has a question about and the question
		// (bpv-hours-per-day): portaliq forwards declared fields only.
		'fields' => ['hourWeekId', 'outcome', 'hoursApproved', 'note', 'returnedDate', 'question'],
		// Declared only so portaliq shapes the inputs: `hoursApproved`
		// becomes a number input and is sent as a number.
		'schema' => 'bpv-hour-week',
		// She picks the week from the weeks waiting for her instead of
		// typing a uuid. Portaliq fills a `collection` provider from the
		// SUBJECT-SCOPED collection over that schema, which for her is
		// `poHourWeeks` and so already filtered to `lifecycle:
		// submitted`: the list offers the weeks she may decide and
		// nothing else.
		'optionsProviders' => [
			'hourWeekId' => [
				'type' => 'collection',
				'register' => self::REGISTER,
				'schema' => 'bpv-hour-week',
				'labelField' => 'isoWeek',
				'valueField' => 'id',
			],
			'outcome' => [
				'type' => 'static',
				'options' => [
					['value' => 'approved', 'label' => 'Approve the week'],
					['value' => 'returned', 'label' => 'Send it back with a question'],
				],
			],
		],
		'fieldConfigs' => [
			'hourWeekId' => ['label' => 'The week you are approving', 'required' => true, 'help' => self::SCHOOL_TERMS['bpv']],
			'outcome' => ['label' => 'Your decision', 'widget' => 'choices'],
			// Left empty, she approves the hours the student wrote.
			'hoursApproved' => ['label' => 'Hours you approve'],
			'note' => ['label' => 'Why you approve another number'],
			'returnedDate' => ['label' => 'The day you have a question about (YYYY-MM-DD)'],
			'question' => ['label' => 'Your question', 'size' => 'large'],
		],
		'submitLabel' => 'Approve these hours',
		'successMessage' => 'The hours are approved. Your student sees your decision and your note.',
	];

	private const ANSWER_BPV_VISIT = [
		'id' => 'answerBpvVisit',
		// Through learniq's own endpoint: the trainer is the subject of the
		// assertion, and the visit must be one of her own placements.
		'type' => 'endpoint-forward',
		'label' => 'Answer a proposed visit date',
		'endpoint' => '/apps/learniq/api/portal/bpv-visits/answer',
		'method' => 'POST',
		'minTrust' => 'low',
		'subjectField' => 'practicalTrainerId',
		'scopeClaim' => 'practicalTrainerId',
		'fields' => ['bpvVisitId', 'outcome', 'trainerResponse'],
		// She picks from the visits waiting for her answer: portaliq fills a
		// `collection` provider from her subject-scoped `poBpvVisits`, which
		// already holds only proposed visits of her own placements.
		'optionsProviders' => [
			'bpvVisitId' => [
				'type' => 'collection',
				'register' => self::REGISTER,
				'schema' => 'bpv-visit',
				'labelField' => 'proposedAt',
				'valueField' => 'id',
			],
			'outcome' => [
				'type' => 'static',
				'options' => [
					['value' => 'accept', 'label' => 'This moment suits us'],
					['value' => 'answer', 'label' => 'Another moment, see my note'],
				],
			],
		],
		'fieldConfigs' => [
			'bpvVisitId' => ['label' => 'The visit', 'required' => true],
			'outcome' => ['label' => 'Your answer', 'required' => true, 'widget' => 'choices'],
			'trainerResponse' => ['label' => 'Which moment suits you, or why this one does not', 'size' => 'large'],
		],
		'submitLabel' => 'Send my answer',
		'successMessage' => 'Your answer has been sent to the school coach.',
	];

	private const SIGN_PRAKTIJKOVEREENKOMST = [
		'id' => 'signPraktijkovereenkomst',
		// Through learniq's own endpoint, for the reason the assessment moved
		// there: a portal create carries no assertion, and the assertion is
		// where her sign-in level is. An invited trainer may sign (Ruben, 25
		// November 2026); the server stamps the level she really reached, so
		// a signature from an invitation says `basic`, and a school may demand
		// more through `bpv_pok_min_assurance`.
		'type' => 'endpoint-forward',
		'label' => 'Sign the praktijkovereenkomst',
		'endpoint' => '/apps/learniq/api/portal/pok-signatures',
		'method' => 'POST',
		'minTrust' => 'low',
		'subjectField' => 'practicalTrainerId',
		'scopeClaim' => 'practicalTrainerId',
		// Only the agreement: who signed, in which role, when, how and how
		// surely are written by the server.
		'fields' => ['subjectId'],
		'requiredFields' => ['subjectId'],
		'fieldConfigs' => [
			'subjectId' => ['label' => 'The agreement you sign', 'required' => true, 'help' => self::SCHOOL_TERMS['praktijkovereenkomst']],
		],
		'submitLabel' => 'Sign the agreement',
		'successMessage' => 'Your signature is stored. The school sees that you signed and how you signed in.',
	];

	/**
	 * The assessments this trainer wrote.
	 *
	 * Matched directly on `assessorId`, the same claim the create action
	 * stamps, so she never reads another assessor's judgement. `minTrust` is
	 * `low`, like her other reads: a trainer signs in from her company, and
	 * the rows are already narrowed to her own work.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-new-a-trainer-reads-the-assessments-she-wrote
	 */
	public function assessmentsCollection(): array {
		return [
			'id' => 'poWerkprocesAssessments',
			'register' => self::REGISTER,
			'schema' => 'werkproces-assessment',
			'scopeField' => 'assessorId',
			'scopeClaim' => 'practicalTrainerId',
			'label' => 'Assessments I wrote',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => self::PO_WERKPROCES_ASSESSMENTS_FIELDS,
			'columns' => self::PO_WERKPROCES_ASSESSMENTS_COLUMNS,
		];
	}//end assessmentsCollection()

	/**
	 * Her students, by name only.
	 *
	 * Joined forward through her own placements, so she reads the learner
	 * profiles of the students she supervises and nobody else's. A placement
	 * that is `terminated` grants nothing (`via.when`), so a student whose
	 * placement with her ended early drops out of her list. Only the two name
	 * fields are projected.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md
	 */
	public function learnersCollection(): array {
		return [
			'id' => 'poLearners',
			'register' => self::REGISTER,
			'schema' => 'learner-profile',
			'scopeField' => 'id',
			'scopeClaim' => 'practicalTrainerId',
			'via' => self::PO_LEARNERS_VIA,
			'label' => 'My students',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => self::PO_LEARNERS_FIELDS,
			'columns' => self::PO_LEARNERS_COLUMNS,
		];
	}//end learnersCollection()

	/**
	 * The weeks of hours waiting for her.	/**
	 * The weeks of hours waiting for her.
	 *
	 * Matched through the placement she supervises, so she reads the weeks of
	 * her own students and nobody else's. Only weeks that are still
	 * `submitted` are offered: a week she has decided is history, and lives on
	 * the student's page and the school's.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 * @spec openspec/changes/trainer-reads-whose-week-it-is/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
	 */
	public function hourWeeksCollection(): array {
		return [
			'id' => 'poHourWeeks',
			'register' => self::REGISTER,
			'schema' => 'bpv-hour-week',
			'scopeField' => 'bpvPlacementId',
			'scopeClaim' => 'practicalTrainerId',
			// The reverse one-hop join the guardian's children already use, read
			// the other way round: portaliq reads the placements whose
			// `practicalTrainerId` is her claim, takes each row's own `id` as a
			// target, and keeps only the weeks whose `bpvPlacementId` is in that
			// set (`match: scopeField`). `targetField` names a property of the
			// JOIN row, so it is the placement's identity token and NOT
			// `bpvPlacementId`, which bpv-placement does not have.
			'via' => self::PO_HOUR_WEEKS_VIA,
			'label' => 'Hours to approve',
			'listable' => true,
			'minTrust' => 'low',
			'filter' => ['lifecycle' => 'submitted'],
			'fields' => self::PO_HOUR_WEEKS_FIELDS,
			'columns' => self::PO_HOUR_WEEKS_COLUMNS,
		];
	}//end hourWeeksCollection()

	/**
	 * The visit dates waiting for her answer.
	 *
	 * Matched through the placement she supervises, the way her weeks of
	 * hours are, so she reads the visits of her own students and nobody
	 * else's. Only visits in `proposed` are offered: a planned visit is agreed,
	 * and an unplanned one waits for the coach.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-school-coach-plans-visits-and-the-company-agrees-the-date
	 */
	public function visitsCollection(): array {
		return [
			'id' => 'poBpvVisits',
			'register' => self::REGISTER,
			'schema' => 'bpv-visit',
			'scopeField' => 'bpvPlacementId',
			'scopeClaim' => 'practicalTrainerId',
			'via' => self::PO_HOUR_WEEKS_VIA,
			'label' => 'Visit dates to agree',
			'listable' => true,
			'minTrust' => 'low',
			'filter' => ['lifecycle' => 'proposed'],
			'fields' => self::PO_BPV_VISITS_FIELDS,
			'columns' => self::PO_BPV_VISITS_COLUMNS,
		];
	}//end visitsCollection()

	/**
	 * The trainer's pages: the overview, then one page per section.
	 *
	 * @param array<int, array<string, mixed>> $collections Every trainer collection.
	 * @param array<int, array<string, mixed>> $actions     Every trainer action.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 */
	public function pages(array $collections, array $actions): array {
		$pages = [$this->overviewPage()];
		foreach ($collections as $collection) {
			$pages[] = $this->collectionPage(collection: $collection, actions: $actions);
		}

		return $pages;
	}//end pages()

	/**
	 * The overview: the weeks of hours waiting for her, her students'
	 * placements with their hours, the assessments she wrote last, the three
	 * things she can do, and her messages.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 */
	private function overviewPage(): array {
		return [
			'id' => 'poOverview',
			'label' => 'Overview',
			'icon' => 'ViewDashboard',
			'group' => ParentSitePages::GROUP,
			'home' => true,
			'blocks' => self::PO_OVERVIEW_BLOCKS,
		];
	}//end overviewPage()

	/**
	 * One collection's page, built the way portaliq builds a default page.
	 *
	 * @param array<string, mixed>             $collection The collection.
	 * @param array<int, array<string, mixed>> $actions    Every trainer action.
	 *
	 * @return array<string, mixed>
	 */
	private function collectionPage(array $collection, array $actions): array {
		$id = (string)$collection['id'];
		$blocks = [];
		// The assessment form posts to learniq's endpoint, so it carries no
		// schema to match a page on; it belongs to the assessments page.
		$forms = ['poWerkprocesAssessments' => 'createWerkprocesAssessment', 'poBpvVisits' => 'answerBpvVisit'];
		$form = ($forms[$id] ?? null);
		foreach ($actions as $action) {
			if ($form === null && ($action['type'] ?? '') === 'create' && ($action['schema'] ?? '') === ($collection['schema'] ?? '')) {
				$form = (string)$action['id'];
				break;
			}
		}

		if ($form !== null) {
			$blocks[] = ['type' => 'action', 'action' => $form];
		}

		$blocks[] = ['type' => 'collection', 'collection' => $id];
		$page = ['id' => $id, 'label' => (string)($collection['label'] ?? $id), 'group' => ParentSitePages::GROUP];
		// A collection with steps is a record page: the open placement's steps under the list.
		if (isset($collection['steps']) === true) {
			$page['record'] = ['collection' => $id, 'titleFields' => ['trainingCompanyName']];
			$blocks[] = ['type' => 'steps', 'collection' => $id, 'label' => (string)($collection['steps']['label'] ?? '')];
		}

		$blocks[] = ['type' => 'detail', 'collection' => $id];
		$page['blocks'] = $blocks;

		return $page;
	}//end collectionPage()
	/**
	 * Manifest for the `praktijkopleider` audience (the workplace supervisor conducting BPV).
	 *
	 * `subject.subjectRef` is the praktijkopleider's own `Praktijkopleider` object UUID — a
	 * DIRECT scope key on `BpvPlacement` (`praktijkopleiderId == subject.subjectRef`), unlike
	 * `parent`'s reverse one-hop join, because the placement literally belongs to that
	 * praktijkopleider (no join required). This follows the `student` shape (direct match,
	 * safe to ship create-actions), not the `parent` shape (no create yet, pending a
	 * cross-ref-validating writer). Both create-actions are `minTrust: substantial` — an
	 * official werkproces assessment and a POK signature both feed diploma-track evidence,
	 * the same trust floor `portal-parent` set for guardian actions over minor data.
	 *
	 * Field projection: the read collection excludes `schoolCoachId` (internal staff
	 * identity) and `leerbedrijfVerification.raw` (the SBB provider's raw payload may carry
	 * more than the erkenning status) — mirrors the staff-only-column drop table in
	 * portal-contribution/design.md.
	 *
	 * eportfolio: gains one new direct-matched collection, `poSharedPortfolios`, over
	 * `portfolio-share` (NOT a `via` join — `PortfolioShare` itself carries
	 * `sharedWithPraktijkopleiderId`, so no cross-object resolution is needed, exactly the
	 * same direct-scope shape `poBpvPlacements` above already uses). `filter: {lifecycle:
	 * active}` is applied BEFORE the scope filter (mirrors `parentReportCards`'s own
	 * `filter` usage) so a `revoked` share resolves no rows. The collection exposes the
	 * grant's own `portfolioId`/`entryIds` pointer fields — resolving those into the
	 * referenced `Portfolio`/`PortfolioEntry` content is downstream of this manifest (this
	 * class stays a pure, I/O-free declaration per its own class docblock); it does not
	 * declare a second `via`-joined collection here because the documented `via` contract
	 * (`openspec/changes/archive/2026-09-28-portal-parent/design.md`'s `isValidVia()` key set — exactly
	 * `{register, schema, scopeField, targetField, match}`) has no hook to filter the
	 * *joined* schema by its own lifecycle, so a `via`-based `portfolio`/`portfolio-entry`
	 * collection could not honour "a revoked share resolves no rows". Resolving
	 * `portfolioId`/`entryIds` into the referenced `Portfolio`/`PortfolioEntry` content is
	 * therefore left to the portal client reading those objects directly, out of this
	 * manifest's declarative scope — flagged as a follow-up once portaliq's `via` contract
	 * grows a joined-schema filter hook.
	 *
	 * @return array<string, mixed> The praktijkopleider manifest.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-praktijkopleider-portal-access-is-a-direct-scope-portalcontributionprovider-audience
	 * @spec openspec/specs/bpv/spec.md#requirement-praktijkopleider-portal-actions-never-trust-client-supplied-identity
	 * @spec openspec/specs/eportfolio/spec.md#requirement-bpv-praktijkopleider-and-external-assessor-sharing-reuse-the-adr-046-portal-audience-mechanism
	 */
	public function contribution(): array {
		$contribution = [
			'label' => 'Learniq',
			'collections' => self::TRAINER_COLLECTIONS,
			'actions' => $this->actions(),
			'notifications' => [$this->hoursReminderRule()],
		];
		$contribution['collections'][] = $this->assessmentsCollection();
		$contribution['collections'][] = $this->hourWeeksCollection();
		$contribution['collections'][] = $this->learnersCollection();
		$contribution['collections'][] = $this->visitsCollection();
		// The overview and a page per section (site-workplace-trainer-portal-design).
		$contribution['pages'] = $this->pages(collections: $contribution['collections'], actions: $contribution['actions']);

		return $contribution;

	}//end contribution()

	/**
	 * The notice when the school coach reminds her of the hours that wait
	 * for her approval ("Herinneren" on the BPV-begeleider's Today).
	 *
	 * Fires when a placement she supervises gets `hoursReminder` `sent`
	 * (BpvHoursReminder); the placement names her in `practicalTrainerId`,
	 * the claim her portal account holds.
	 *
	 * @return array<string, mixed> The rule.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 */
	public function hoursReminderRule(): array {
		return [
			'ruleKey' => 'placement.hours-reminder',
			'collection' => 'poBpvPlacements',
			'on' => ['field' => 'hoursReminder', 'operator' => 'changed'],
			'titleField' => 'trainingCompanyName',
			'recipients' => ['field' => 'practicalTrainerId', 'claim' => 'practicalTrainerId'],
			'messages' => [
				BpvHoursReminder::SENT => [
					'subject' => [
						'nl' => 'Uren wachten op uw goedkeuring',
						'en' => 'Hours are waiting for your approval',
					],
					'body' => [
						'nl' => 'De school vraagt u de uren van uw student bij {trainingCompanyName} goed te keuren of terug te sturen.',
						'en' => 'The school asks you to approve or return the hours of your student at {trainingCompanyName}.',
					],
				],
			],
		];
	}//end hoursReminderRule()

	/**
	 * The trainer submits a werkproces assessment through learniq's own
	 * endpoint, in steps with a review and a draft she can finish later.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-an-invited-trainer-may-submit-a-werkproces-assessment
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-new-a-trainer-assesses-a-werkproces-in-plain-words
	 * @spec openspec/specs/bpv/spec.md#requirement-a-trainers-unfinished-assessment-is-kept-apart-from-the-assessments
	 */
	private function assessmentAction(): array {
		return [
			'id' => 'createWerkprocesAssessment',
			// Through learniq's own endpoint: a portal create carries no
			// assertion, and the assertion is where the sign-in level is
			// (an-invited-trainer-may-assess).
			'type' => 'endpoint-forward',
			'label' => 'Submit a werkproces assessment',
			'endpoint' => '/apps/learniq/api/portal/werkproces-assessments',
			'method' => 'POST',
			// An invited trainer may assess (Ruben, 4 October 2026). What
			// she signs in with is recorded on the assessment, and a school
			// may demand more through `bpv_assessment_min_assurance`.
			'minTrust' => 'low',
			'subjectField' => 'practicalTrainerId',
			'scopeClaim' => 'practicalTrainerId',
			'fields' => self::CREATE_WERKPROCES_ASSESSMENT_FIELDS,
			// In two steps with a review, saved as a draft she can finish
			// later (site-workplace-trainer-portal-design T3; portaliq
			// site-multi-step-forms REQ-SMF-020). The draft is kept 30 days.
			'steps' => self::CREATE_WERKPROCES_ASSESSMENT_STEPS,
			'draft' => ['retentionDays' => 30],
			// An endpoint action has no schema of its own: portaliq keeps the
			// unfinished assessment as an OpenRegister draft here, the endpoint
			// receives only the finished one (portaliq endpoint-forward-draft-schema;
			// an older portaliq drops the key and offers no draft).
			'draftSchema' => ['register' => 'learniq', 'schema' => self::ASSESSMENT_DRAFT_SCHEMA],
			'requiredFields' => ['bpvPlacementId', 'werkprocesCode', 'werkprocesLabel', 'assessment'],
			'optionsProviders' => self::CREATE_WERKPROCES_ASSESSMENT_OPTIONS_PROVIDERS,
			'fieldConfigs' => self::CREATE_WERKPROCES_ASSESSMENT_FIELD_CONFIGS,
			'submitLabel' => 'Send the assessment',
			'confirmation' => self::CREATE_WERKPROCES_ASSESSMENT_CONFIRMATION,
		];
	}//end assessmentAction()

	/**
	 * What the trainer may do: submit a werkproces assessment through learniq's
	 * own endpoint, approve or correct a week of hours through the same kind of
	 * endpoint, and sign a praktijkovereenkomst.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-an-invited-trainer-may-submit-a-werkproces-assessment
	 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-is-a-record-of-its-own
	 * @spec openspec/specs/bpv/spec.md#requirement-an-invited-trainer-may-sign-a-praktijkovereenkomst
	 */
	private function actions(): array {
		return [
			$this->assessmentAction(),
			self::APPROVE_HOUR_WEEK,
			self::ANSWER_BPV_VISIT,
			self::SIGN_PRAKTIJKOVEREENKOMST,
		];
	}//end actions()
}//end class
