<?php

/**
 * Learniq EmployerSitePages
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The employer's portal: a company that sends its people to the institute's
 * courses (the Warmtepompacademie board: Linda Jansen of Jansen
 * Installatietechniek BV). She reads her company's bookings with their days,
 * people and status, what still waits for her, and her employees; she books
 * places, names a participant for a place and supplies a missing birth date
 * (employer-portal-audience).
 *
 * Every collection is scoped by the `organisationRef` claim: the uuid of the
 * company's `client-organisation` row, written on her portal account when the
 * institute invites her (`occ learniq:portal:invite-employer`). The rows carry
 * that key themselves (a booking's `organisationRef`, an enrolment's and a
 * profile's readable copy), so every read is a direct match and none needs a
 * join. The booking form's editions are scoped by a second claim,
 * `editionLocationRef`: the institute location whose editions the company may
 * book.
 *
 * Plain data, no I/O, like the other audiences' classes. The booking steps
 * come from EmployerBookingSteps through the provider.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-only-her-own-companys-people-and-bookings
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

use OCA\Learniq\Kernel\Contracts\EmployerSitePagesInterface;

/**
 * Builds the employer's collections, actions and pages.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-only-her-own-companys-people-and-bookings
 */
class EmployerSitePages implements EmployerSitePagesInterface {

	/**
	 * The audience.
	 */
	public const AUDIENCE = 'employer';

	/**
	 * The provider method that answers a booking's steps.
	 */
	public const STEPS_PROVIDER = 'employerBookingSteps';

	private const REGISTER = 'learniq';

	private const GROUP_ACADEMY = 'My academy';

	private const GROUP_COURSES = 'Courses';

	/**
	 * How a booking's status reads, and its tone.
	 *
	 * @var array<string, string>
	 */
	public const BOOKING_STATUS = [
		'waiting-for-you' => 'Waiting for you',
		'received' => 'Received',
		'confirmed' => 'Confirmed',
		'completed' => 'Completed',
		'cancelled' => 'Cancelled',
	];

	private const BOOKING_TONES = [
		'waiting-for-you' => 'warning',
		'received' => 'neutral',
		'confirmed' => 'success',
		'completed' => 'neutral',
		'cancelled' => 'neutral',
	];

	/**
	 * How a certificate's expiry reads, and its tone (portal-certificates).
	 *
	 * @var array<string, string>
	 */
	public const EXPIRY_STATUS = [
		'valid' => 'Valid',
		'none' => 'Valid',
		'expiring' => 'Expires soon',
		'expiring-soon' => 'Expires soon',
		'expired' => 'Expired',
	];

	private const EXPIRY_TONES = [
		'valid' => 'success',
		'none' => 'success',
		'expiring' => 'warning',
		'expiring-soon' => 'warning',
		'expired' => 'error',
	];

	/**
	 * How a participant's details read.
	 *
	 * @var array<string, string>
	 */
	public const DETAILS_STATUS = [
		'complete' => 'Details complete',
		'birth-date-missing' => 'Birth date missing',
	];

	private const EMPLOYER_EDITIONS = [
		'id' => 'employerEditions',
		'register' => self::REGISTER,
		'schema' => 'cohort',
		'scopeField' => 'locationId',
		'scopeClaim' => self::LOCATION_CLAIM,
		'label' => 'Course dates you can book',
		'listable' => false,
		'minTrust' => 'low',
		'filter' => ['lifecycle' => 'planned'],
		'fields' => ['name', 'courseId', 'period', 'locationId', 'lifecycle'],
	];

	private const EMPLOYER_PARTICIPANTS_EXTRA = [
		'fieldConfigs' => ['detailsStatus' => ['valueLabels' => self::DETAILS_STATUS]],
		// "Collega in zijn plaats" on each participant who still has a place
		// (employer-substitutes-a-colleague T4).
		'rowActions' => [self::SUBSTITUTE_ACTION],
		'columns' => [
			['field' => 'learnerName', 'label' => 'Participant'],
			['field' => 'certificateLine', 'label' => 'Certificate'],
			['field' => 'detailsStatus', 'label' => 'Details', 'valueLabels' => self::DETAILS_STATUS],
		],
	];

	/**
	 * The row action that sends a colleague in place of a participant.
	 *
	 * @var string
	 */
	public const SUBSTITUTE_ACTION = 'substituteParticipant';

	private const SUBSTITUTE_FIELD_CONFIGS = [
		'enrolmentId' => ['label' => 'Participant', 'required' => true],
		'substituteRef' => [
			'label' => 'Colleague who goes instead',
			'required' => true,
			'help' => 'The place stays on the booking. Until the working day before the course at 12.00.',
		],
	];

		private const EMPLOYER_EMPLOYEES_EXTRA = [
		'filter' => ['lifecycle' => 'active'],
		'defaultSort' => ['field' => 'familyName', 'direction' => 'asc'],
		'columns' => [
			['field' => 'fullName', 'label' => 'Name'],
			['field' => 'department', 'label' => 'Department'],
		],
	];

	private const EMPLOYER_BOOKINGS_COLUMNS = [
		['field' => 'firstDay', 'label' => 'First day', 'render' => 'date'],
		['field' => 'courseName', 'label' => 'Course name'],
		['field' => 'participantNames', 'label' => 'Participants'],
		['field' => 'employerStatus', 'label' => 'Status', 'valueLabels' => self::BOOKING_STATUS],
	];

	/**
	 * The certificates table; the verify column reads "Controleren" (linkLabel).
	 *
	 * @spec openspec/changes/archive/2026-11-26-certificates-group-the-first-to-expire-first/tasks.md#T2
	 */
	private const EMPLOYER_CERTIFICATES_EXTRA = [
		'filter' => ['lifecycle' => 'issued', 'kind' => 'certificate'],
		'defaultSort' => ['field' => 'expiresAt', 'direction' => 'asc'],
		// One group per certificate, the holders under it, as the board (REPORT-2, item 9).
		'groupByField' => 'courseName',
		// The groups stand where their first row stands in the expiry order, so the
		// certificate that expires first is on top (portaliq collection-group-order;
		// an older portaliq drops the key and orders the groups by heading).
		// @spec openspec/changes/archive/2026-11-26-certificates-group-the-first-to-expire-first/tasks.md#T1
		'groupOrder' => 'rows',
		'fieldConfigs' => ['expiryStatus' => ['valueLabels' => self::EXPIRY_STATUS]],
		'columns' => [
			['field' => 'learnerName', 'label' => 'Employee'],
			['field' => 'courseName', 'label' => 'Certificate'],
			['field' => 'expiresAt', 'label' => 'Valid until', 'render' => 'date'],
			['field' => 'expiryLabel', 'label' => 'Status'],
			['field' => 'renewalLine', 'label' => 'Renewal'],
			// The link reads "Controleren", not the bare address (live check of the warmtepompacademie board).
			['field' => 'verificationUrl', 'label' => 'Check or download', 'render' => 'link', 'linkLabel' => 'Check'],
		],
	];

	private const EMPLOYER_CERTIFICATES_FIELDS = [
		'organisationRef',
		'learnerName',
		'courseName',
		'kind',
		'validUntilLabel',
		'expiresAt',
		'expiryStatus',
		'expiryLabel',
		'renewalLine',
		'verificationUrl',
		'lifecycle',
	];

	private const ENROL_EMPLOYEES_FIELD_CONFIGS = [
		'cohortId' => ['label' => 'Course and date', 'required' => true],
		// Portaliq's count stepper; an older portaliq drops the widget and asks for a number.
		'participantCount' => [
			'label' => 'Number of participants',
			'required' => true,
			'widget' => 'count',
			'min' => 1,
			'max' => 12,
			'unit' => ['one' => 'participant', 'other' => 'participants'],
			'help' => 'You fill in the names in the next step. Six participants or more? Ask for a day of your own.',
		],
	];

	private const SUPPLY_BIRTH_DATE_FIELD_CONFIGS = [
		'learnerRef' => ['label' => 'Participant', 'required' => true],
		'birthDate' => [
			'label' => 'Birth date',
			'required' => true,
			'help' => 'The exam institution uses the birth date to register the participant. We keep it only with this participant.',
		],
	];

	private const ADD_BOOKING_PARTICIPANT_FIELD_CONFIGS = [
		'bookingRef' => ['label' => 'Booking', 'required' => true],
		'learnerRef' => ['label' => 'Employee', 'required' => true],
	];

	private const EMPLOYER_OPEN_TASKS = [
		'id' => 'employerOpenTasks',
		'label' => 'Still to do',
		'menu' => false,
		'blocks' => [
			[
				'type' => 'collection',
				'collection' => 'employerOpenTasks',
				'display' => 'rows',
				'titleFields' => ['openTask'],
				'subtitleField' => 'openTaskNote',
				'dateField' => 'openTaskDueAt',
			],
			['type' => 'action', 'action' => 'supplyBirthDate'],
		],
	];

	private const EMPLOYER_EMPLOYEES = [
		'id' => 'employerEmployees',
		'label' => 'Employees',
		'icon' => 'AccountGroupOutline',
		'group' => self::GROUP_COURSES,
		'blocks' => [
			['type' => 'collection', 'collection' => 'employerEmployees'],
			['type' => 'action', 'action' => 'addBookingParticipant'],
		],
	];

	private const EMPLOYER_CERTIFICATES = [
		'id' => 'employerCertificates',
		'label' => 'Certificates',
		'icon' => 'CertificateOutline',
		'group' => self::GROUP_COURSES,
		'blocks' => [
			['type' => 'collection', 'collection' => 'employerCertificates'],
			// "Alle geldige certificaten downloaden": one ZIP, kept with her
			// company's documents below (school-documents-on-the-portal T5).
			['type' => 'action', 'action' => 'employerCertificatesDownload'],
			[
				'type' => 'documents',
				'collection' => 'employerCompany',
				'eachRecord' => true,
				'titleFields' => ['name'],
				'emptyLabel' => 'Ask for the download above; the file appears here.',
			],
		],
	];

	private const BOOKING_ROWS = [
		'display' => 'rows',
		'dateField' => 'firstDay',
		'titleFields' => ['courseName'],
		'subtitleField' => 'participantNames',
		'statusField' => 'employerStatus',
		'statusTones' => self::BOOKING_TONES,
		'statusNoteField' => 'statusNote',
	];

	private const EMPLOYER_COMING_BOOKINGS_BLOCK = [
		'type' => 'collection',
		'collection' => 'employerComingBookings',
		...self::BOOKING_ROWS,
		'limit' => 3,
		'sort' => ['field' => 'firstDay', 'direction' => 'asc'],
	];

	private const EMPLOYER_TASKS_BLOCK = [
		'type' => 'tasks',
		'label' => 'First this',
		'display' => 'highlight',
		'eyebrow' => 'First this',
		'collection' => 'employerOpenTasks',
		'titleFields' => ['openTask'],
		'subtitleFields' => ['openTaskNote'],
		'dueField' => 'openTaskDueAt',
		'buttonLabel' => 'Fill in the birth date',
	];

	private const EMPLOYER_BOOKINGS_BLOCKS = [
		[
			'type' => 'collection',
			'collection' => 'employerBookings',
			...self::BOOKING_ROWS,
			'sort' => ['field' => 'firstDay', 'direction' => 'asc'],
		],
		['type' => 'steps', 'collection' => 'employerBookings', 'label' => 'Where does this booking stand?'],
		// The board's participants (Detail): each name with the certificate
		// line and whether the details are complete (REPORT-2, item 9). A
		// table, not dated rows: portaliq draws a collection's row actions
		// ("Collega in zijn plaats", employer-substitutes-a-colleague T4) in
		// its table only, and the collection's columns are these three.
		[
			'type' => 'collection',
			'label' => 'Participants',
			'collection' => 'employerParticipants',
			'recordField' => 'bookingRef',
		],
		['type' => 'detail', 'collection' => 'employerBookings'],
		['type' => 'action', 'action' => 'supplyBirthDate'],
		['type' => 'action', 'action' => 'addBookingParticipant'],
		['type' => 'cta', 'action' => 'enrolEmployees', 'label' => 'New booking'],
	];

	/**
	 * The employer's manifest.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-only-her-own-companys-people-and-bookings
	 */
	public function contribution(): array {
		$collections = $this->collections();
		$actions = $this->actions();

		return [
			// She reads "Mijn academie" over these sections, not the app's name.
			'label' => 'My academy',
			'collections' => $collections,
			'actions' => $actions,
			'pages' => $this->pages(),
			'notifications' => [],
		];
	}//end contribution()

	/**
	 * Every employer collection. The order matters where two read one
	 * schema: a form's choice list reads the first collection over its
	 * schema, so the coming bookings come before all bookings, and the
	 * participants still missing a birth date before all participants.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-only-her-own-companys-people-and-bookings
	 */
	public function collections(): array {
		return [
			$this->comingBookingsCollection(),
			$this->bookingsCollection(),
			$this->direct(
				id: 'employerOpenTasks',
				schema: 'enrolment',
				label: 'Still to do',
				fields: $this->participantFields(),
				extra: ['filter' => ['detailsStatus' => 'birth-date-missing']]
			),
			$this->direct(
				id: 'employerParticipants',
				schema: 'enrolment',
				label: 'Participants',
				fields: $this->participantFields(),
				extra: self::EMPLOYER_PARTICIPANTS_EXTRA
			),
			$this->employeesCollection(),
			$this->certificatesCollection(),
			$this->companyCollection(),
			self::EMPLOYER_EDITIONS,
			$this->noticesCollection(),
		];
	}//end collections()

	/**
	 * The company's bookings of the coming course days, soonest first.
	 *
	 * @return array<string, mixed>
	 */
	private function comingBookingsCollection(): array {
		return $this->direct(
			id: 'employerComingBookings',
			schema: 'course-booking',
			label: 'Coming course days',
			fields: $this->bookingFields(),
			extra: [
				'filter' => ['upcoming' => true],
				'defaultSort' => ['field' => 'firstDay', 'direction' => 'asc'],
				'fieldConfigs' => self::bookingFieldConfigs(),
			]
		);
	}//end comingBookingsCollection()

	/**
	 * All the company's bookings, followed like cases.
	 *
	 * @return array<string, mixed>
	 */
	private function bookingsCollection(): array {
		return $this->direct(
			id: 'employerBookings',
			schema: 'course-booking',
			label: 'Bookings',
			fields: $this->bookingFields(),
			extra: [
				// A booking is followed like a case: it has steps (portaliq REQ-SMO-022).
				'kind' => 'cases',
				'steps' => ['label' => 'Where does this booking stand?', 'provider' => self::STEPS_PROVIDER],
				'defaultSort' => ['field' => 'firstDay', 'direction' => 'desc'],
				'fieldConfigs' => self::bookingFieldConfigs(),
				'columns' => self::EMPLOYER_BOOKINGS_COLUMNS,
			]
		);
	}//end bookingsCollection()

	/**
	 * The company's employees: names only, never the birth date, the address or anything the institute keeps for itself.
	 *
	 * @return array<string, mixed>
	 */
	private function employeesCollection(): array {
		return $this->direct(
			id: 'employerEmployees',
			schema: 'learner-profile',
			label: 'Employees',
			fields: ['organisationRef', 'fullName', 'givenName', 'familyName', 'department', 'lifecycle'],
			extra: self::EMPLOYER_EMPLOYEES_EXTRA
		);
	}//end employeesCollection()

	/**
	 * The institute's messages about her company's enrolments, in her
	 * Berichten (board warmtepompacademie/Berichten): the line, the text,
	 * who sent it in which role ("Rob Maas, administratie") and the
	 * enrolment it is about ("inschrijving I-2026-0412"), linked to that
	 * enrolment's page. CourseNoticeStamp writes the sender line, the
	 * enrolment line and the link on every save, so the portal only reads
	 * fields.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	public function noticesCollection(): array {
		return $this->direct(
			id: 'employerNotices',
			schema: 'course-notice',
			label: 'Messages from the academy',
			fields: [
				self::CLAIM,
				'bookingRef',
				'noticeSubject',
				'noticeText',
				'noticeAt',
				'senderLine',
				'aboutLine',
				'aboutLink',
			],
			extra: [
				'kind' => 'inbox',
				'defaultSort' => ['field' => 'noticeAt', 'direction' => 'desc'],
				'messageFields' => [
					'subject' => 'noticeSubject',
					'body' => 'noticeText',
					'receivedAt' => 'noticeAt',
				],
				'senderRoleField' => 'senderLine',
				'aboutField' => 'aboutLine',
				'aboutLinkField' => 'aboutLink',
			]
		);
	}//end noticesCollection()

	/**
	 * Every booking field she reads on an opened booking, in words: portaliq
	 * shows a field without a label by its schema title, in English, so the
	 * detail read "Booking number", "Days" and "Booked on" (portal proof run 3).
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-opened-booking-names-its-fields-in-the-readers-language
	 */
	public static function bookingFieldConfigs(): array {
		return [
			'bookingNumber' => ['label' => 'Booking number'],
			'bookingLabel' => ['label' => 'Booking'],
			'courseName' => ['label' => 'Course name'],
			'firstDay' => ['label' => 'First day'],
			'dayLabel' => ['label' => 'Days'],
			'timeLabel' => ['label' => 'Time'],
			'placeLabel' => ['label' => 'Where'],
			'trainerName' => ['label' => 'Trainer'],
			'participantCount' => ['label' => 'Places'],
			'participantNames' => ['label' => 'Participants'],
			'missingDetailsCount' => ['label' => 'Details missing'],
			'employerStatus' => ['label' => 'Status', 'valueLabels' => self::BOOKING_STATUS],
			'statusNote' => ['label' => 'Status note'],
			'detailsDueAt' => ['label' => 'Details due'],
			'requestedAt' => ['label' => 'Booked on'],
			'upcoming' => ['label' => 'Coming'],
			'lifecycle' => ['label' => 'Stage of the booking', 'valueLabels' => self::BOOKING_STATUS],
		];
	}//end bookingFieldConfigs()

	/**
	 * Her own company's row, read only for its documents: the certificates
	 * ZIP she asked for is kept on it (school-documents-on-the-portal T5).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
	 */
	public function companyCollection(): array {
		return $this->direct(
			id: 'employerCompany',
			schema: 'client-organisation',
			label: 'Your company',
			fields: ['name'],
			extra: [
				// The row's own id is her company: the organisationRef claim.
				'scopeField' => 'id',
				'listable' => false,
				'documents' => ['label' => 'Downloads', 'provider' => 'employerDocuments'],
			]
		);
	}//end companyCollection()

	/**
	 * The certificates her people hold, the first to expire first. Only
	 * issued certificates: a proof of participation is a badge and lives on
	 * the booking, a revoked or replaced one is history (portal-certificates).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sees-her-peoples-certificates-the-first-to-expire-first
	 */
	public function certificatesCollection(): array {
		return $this->direct(
			id: 'employerCertificates',
			schema: 'credential',
			label: 'Certificates in your company',
			fields: self::EMPLOYER_CERTIFICATES_FIELDS,
			extra: self::EMPLOYER_CERTIFICATES_EXTRA
		);
	}//end certificatesCollection()

	/**
	 * What she may do: book places, name a participant, supply a birth date.
	 * Each goes through learniq's own endpoint with her company stamped from
	 * the claim; `schema` is declared only so portaliq shapes the inputs.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function actions(): array {
		return [
			$this->enrolAction(),
			$this->addParticipantAction(),
			$this->substituteAction(),
			$this->birthDateAction(),
			$this->certificatesDownloadAction(),
		];
	}//end actions()

	/**
	 * Book places on an edition.
	 *
	 * @return array<string, mixed>
	 */
	private function enrolAction(): array {
		return $this->endpoint(
			id: 'enrolEmployees',
			path: 'bookings',
			schema: 'course-booking',
			label: 'Book places',
			fields: ['cohortId', 'participantCount'],
			extra: $this->enrolExtra()
		);
	}//end enrolAction()

	/**
	 * The form of the book-places action: its choices, labels and messages.
	 *
	 * @return array<string, mixed>
	 */
	private function enrolExtra(): array {
		return [
			'optionsProviders' => ['cohortId' => $this->options(schema: 'cohort', label: 'name', value: 'id')],
			'fieldConfigs' => self::ENROL_EMPLOYEES_FIELD_CONFIGS,
			'requiredFields' => ['cohortId', 'participantCount'],
			'submitLabel' => 'Book these places',
			'successMessage' => 'Your booking is received. Now fill in who takes each place.',
		];
	}//end enrolExtra()

	/**
	 * Name a participant on a booking.
	 *
	 * @return array<string, mixed>
	 */
	private function addParticipantAction(): array {
		return $this->endpoint(
			id: 'addBookingParticipant',
			path: 'participants',
			schema: 'enrolment',
			label: 'Fill in a participant',
			fields: ['bookingRef', 'learnerRef'],
			extra: $this->addParticipantExtra()
		);
	}//end addParticipantAction()

	/**
	 * The form of the name-a-participant action: its choices, labels and messages.
	 *
	 * @return array<string, mixed>
	 */
	private function addParticipantExtra(): array {
		return [
			'optionsProviders' => [
				'bookingRef' => $this->options(schema: 'course-booking', label: 'bookingLabel', value: 'id'),
				'learnerRef' => $this->options(schema: 'learner-profile', label: 'fullName', value: 'id'),
			],
			'fieldConfigs' => self::ADD_BOOKING_PARTICIPANT_FIELD_CONFIGS,
			'requiredFields' => ['bookingRef', 'learnerRef'],
			'submitLabel' => 'Put on the booking',
			'successMessage' => 'The employee has a place on the booking.',
		];
	}//end addParticipantExtra()

	/**
	 * Supply the birth date of a participant who still misses one.
	 *
	 * @return array<string, mixed>
	 */
	private function birthDateAction(): array {
		return $this->endpoint(
			id: 'supplyBirthDate',
			path: 'birth-date',
			schema: 'learner-profile',
			label: 'Fill in a birth date',
			fields: ['learnerRef', 'birthDate'],
			extra: $this->birthDateExtra()
		);
	}//end birthDateAction()

	/**
	 * The form of the birth-date action: its choices, labels and messages.
	 *
	 * The participants still missing a birth date are the first enrolment collection.
	 *
	 * @return array<string, mixed>
	 */
	private function birthDateExtra(): array {
		return [
			'optionsProviders' => ['learnerRef' => $this->options(schema: 'enrolment', label: 'learnerName', value: 'learnerRef')],
			'fieldConfigs' => self::SUPPLY_BIRTH_DATE_FIELD_CONFIGS,
			'requiredFields' => ['learnerRef', 'birthDate'],
			'submitLabel' => 'Save',
			'successMessage' => 'The birth date is saved. The participant can take the exam.',
		];
	}//end birthDateExtra()

	/**
	 * "Alle geldige certificaten downloaden": one ZIP of every valid
	 * certificate of her people, kept on her company's row and listed under
	 * Downloads on the certificates page (school-documents-on-the-portal T5).
	 * Nothing to fill in: the company comes from the claim.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
	 */
	public function certificatesDownloadAction(): array {
		return $this->endpoint(
			id: 'employerCertificatesDownload',
			path: 'certificates-archive',
			schema: 'client-organisation',
			label: 'Download all valid certificates',
			fields: [],
			extra: [
				'submitLabel' => 'Download all valid certificates',
				'successMessage' => 'The file with all valid certificates is ready under Downloads.',
			]
		);
	}//end certificatesDownloadAction()

	/**
	 * "Collega in zijn plaats": a row action on her participants that sends
	 * one of her people in place of that participant. Portaliq stamps the
	 * row's enrolment id; the receiver reads the booking and the replaced
	 * participant from it, checks both are her company's, and refuses after
	 * the deadline. Shown only on a participant who still has a place.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
	 */
	public function substituteAction(): array {
		return $this->endpoint(
			id: self::SUBSTITUTE_ACTION,
			path: 'substitutions',
			schema: 'enrolment',
			label: 'A colleague in their place',
			fields: ['enrolmentId', 'substituteRef'],
			extra: [
				'rowField' => 'enrolmentId',
				'rowWhen' => ['field' => 'lifecycle', 'in' => ['pending', 'active']],
				'optionsProviders' => ['substituteRef' => $this->options(schema: 'learner-profile', label: 'fullName', value: 'id')],
				'fieldConfigs' => self::SUBSTITUTE_FIELD_CONFIGS,
				'requiredFields' => ['enrolmentId', 'substituteRef'],
				'submitLabel' => 'Send this colleague',
				'successMessage' => 'Your colleague takes the place. The participant you replaced gets a message.',
			]
		);
	}//end substituteAction()

	/**
	 * Her pages: the overview, the bookings with the open one in detail, her
	 * employees, and the open tasks (off the menu, reached from the overview).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-lands-on-what-waits-for-her
	 */
	public function pages(): array {
		return [
			$this->overviewPage(),
			$this->bookingsPage(),
			self::EMPLOYER_EMPLOYEES,
			self::EMPLOYER_CERTIFICATES,
			self::EMPLOYER_OPEN_TASKS,
		];
	}//end pages()

	/**
	 * The overview (board MyOverview): the greeting with the booking
	 * button, the one thing that waits for her, and the coming course days.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-lands-on-what-waits-for-her
	 */
	private function overviewPage(): array {
		return [
			'id' => 'employerOverview',
			'label' => 'Overview',
			'icon' => 'ViewDashboard',
			'group' => self::GROUP_ACADEMY,
			'home' => true,
			'blocks' => [
				['type' => 'greeting', 'label' => 'Book places', 'action' => 'enrolEmployees'],
				self::EMPLOYER_TASKS_BLOCK,
				self::EMPLOYER_COMING_BOOKINGS_BLOCK,
				['type' => 'cta', 'page' => 'employerBookings', 'label' => 'All bookings'],
				$this->certificateRows(),
				['type' => 'cta', 'page' => 'employerCertificates', 'label' => 'All certificates'],
			],
		];
	}//end overviewPage()

	/**
	 * The bookings (boards MyList and Detail): every booking as a dated
	 * row, then the open booking (chosen with the switcher) with its steps,
	 * its participants and its course day, and the two forms.
	 *
	 * Portaliq cannot link a row to a record page, so the list and the
	 * detail share one page, the way the guardian's child page does.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
	 */
	private function bookingsPage(): array {
		return [
			'id' => 'employerBookings',
			'label' => 'Bookings',
			'icon' => 'CalendarAccountOutline',
			'group' => self::GROUP_COURSES,
			'record' => ['collection' => 'employerBookings', 'titleFields' => ['courseName']],
			'blocks' => self::EMPLOYER_BOOKINGS_BLOCKS,
		];
	}//end bookingsPage()

	/**
	 * The certificates on the overview (board MyOverview): the course, who
	 * holds it, the expiry as a pill and in words, and the booked renewal.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sees-her-peoples-certificates-the-first-to-expire-first
	 */
	private function certificateRows(): array {
		return [
			'type' => 'collection',
			'collection' => 'employerCertificates',
			'display' => 'rows',
			'dateField' => 'expiresAt',
			'titleFields' => ['courseName'],
			'subtitleField' => 'learnerName',
			'quoteField' => 'renewalLine',
			'statusField' => 'expiryStatus',
			'statusTones' => self::EXPIRY_TONES,
			'statusNoteField' => 'expiryLabel',
			'limit' => 4,
			'sort' => ['field' => 'expiresAt', 'direction' => 'asc'],
		];
	}//end certificateRows()

	/**
	 * What a booking row shows her.
	 *
	 * @return array<int, string>
	 */
	private function bookingFields(): array {
		return [
			'organisationRef',
			'bookingNumber',
			'bookingLabel',
			'courseName',
			'firstDay',
			'dayLabel',
			'timeLabel',
			'placeLabel',
			'trainerName',
			'participantCount',
			'participantNames',
			'missingDetailsCount',
			'employerStatus',
			'statusNote',
			'detailsDueAt',
			'requestedAt',
			'upcoming',
			'lifecycle',
		];
	}//end bookingFields()

	/**
	 * What a participant row shows her: never the birth date itself.
	 *
	 * @return array<int, string>
	 */
	private function participantFields(): array {
		return [
			'organisationRef',
			'bookingRef',
			'learnerRef',
			'learnerName',
			'courseName',
			'detailsStatus',
			'openTask',
			'openTaskNote',
			'openTaskDueAt',
			'certificateLine',
			'lifecycle',
		];
	}//end participantFields()

	/**
	 * A collection matched directly on her company.
	 *
	 * @param string               $id     The collection id.
	 * @param string               $schema The schema slug.
	 * @param string               $label  The heading.
	 * @param array<int, string>   $fields The projected fields.
	 * @param array<string, mixed> $extra  More keys.
	 *
	 * @return array<string, mixed>
	 */
	private function direct(string $id, string $schema, string $label, array $fields, array $extra=[]): array {
		return array_merge(
			[
				'id' => $id,
				'register' => self::REGISTER,
				'schema' => $schema,
				'scopeField' => self::CLAIM,
				'scopeClaim' => self::CLAIM,
				'label' => $label,
				'listable' => true,
				// An employer is invited by the institute and signs in from her
				// company, like the workplace trainer; her rows are already narrowed
				// to her company.
				'minTrust' => 'low',
				'fields' => $fields,
			],
			$extra
		);
	}//end direct()

	/**
	 * A forward to learniq's employer endpoint with her company stamped.
	 *
	 * @param string               $id     The action id.
	 * @param string               $path   The endpoint under /api/portal/employer/.
	 * @param string               $schema The schema whose properties shape the inputs.
	 * @param string               $label  The label.
	 * @param array<int, string>   $fields The fields the form sends.
	 * @param array<string, mixed> $extra  More keys.
	 *
	 * @return array<string, mixed>
	 */
	private function endpoint(string $id, string $path, string $schema, string $label, array $fields, array $extra): array {
		return array_merge(
			[
				'id' => $id,
				'type' => 'endpoint-forward',
				'label' => $label,
				'endpoint' => '/apps/learniq/api/portal/employer/' . $path,
				'method' => 'POST',
				'register' => self::REGISTER,
				'schema' => $schema,
				'minTrust' => 'low',
				'subjectField' => self::CLAIM,
				'scopeClaim' => self::CLAIM,
				'fields' => $fields,
			],
			$extra
		);
	}//end endpoint()

	/**
	 * A choice list filled from her own collection over a schema.
	 *
	 * @param string $schema The schema slug.
	 * @param string $label  The field a choice reads.
	 * @param string $value  The field a choice sends.
	 *
	 * @return array<string, string>
	 */
	private function options(string $schema, string $label, string $value): array {
		return [
			'type' => 'collection',
			'register' => self::REGISTER,
			'schema' => $schema,
			'labelField' => $label,
			'valueField' => $value,
		];
	}//end options()
}//end class
