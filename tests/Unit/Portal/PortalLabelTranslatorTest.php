<?php

/**
 * Learniq PortalLabelTranslator tests
 *
 * The guardian's portal labels arrive in her language: every visible string
 * of the parent manifest has a Dutch entry in l10n/source/nl.json, the provider
 * hands the Dutch catalogue's words to portaliq, and identifiers never move.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\EmployerSitePages;
use OCA\Learniq\Portal\PortalContributionProvider;
use OCA\Learniq\Portal\PortalLabelTranslator;
use OCA\Learniq\Portal\PortalValueLabels;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PortalLabelTranslator and its use on the parent manifest.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class PortalLabelTranslatorTest extends TestCase {

	/**
	 * The Dutch catalogue the app ships.
	 *
	 * @var array<string, string>
	 */
	private array $dutch;

	/**
	 * Load the real Dutch catalogue.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$file = dirname(__DIR__, 3).'/l10n/source/nl.json';
		$this->dutch = json_decode((string) file_get_contents($file), true)['translations'];
	}//end setUp()

	/**
	 * An IL10N that answers from the shipped Dutch catalogue, the way
	 * Nextcloud's own does: a missing key comes back as the English source.
	 *
	 * @return IL10N The Dutch translator.
	 */
	private function dutchL10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			fn (string $text): string => ($this->dutch[$text] ?? $text)
		);
		return $l10n;
	}//end dutchL10n()

	/**
	 * Every visible string of a manifest, keyed by its path.
	 *
	 * @param array<array-key, mixed> $manifest The manifest.
	 * @param string                  $path     The path so far.
	 *
	 * @return array<string, string> Path => string.
	 */
	private static function visibleStrings(array $manifest, string $path=''): array {
		$found = [];
		foreach ($manifest as $key => $value) {
			$here = $path.'/'.$key;
			// A range question's open end is a rule, not words (portaliq REQ-SDR-001).
			if ($key === 'openEndWhen') {
				continue;
			}

			// A lookup's fallback without `values` stands in for a stored value, not words.
			if ($key === 'fallback' && preg_match('#/lookups/\d+$#', $path) === 1 && array_key_exists('values', $manifest) === false) {
				continue;
			}

			if (in_array($key, ['valueLabels', 'statusLabels'], true) === true && is_array($value) === true) {
				foreach ($value as $stored => $label) {
					$found[$here.'/'.$stored] = $label;
				}

				continue;
			}

			if (is_array($value) === true) {
				$found = array_merge($found, self::visibleStrings(manifest: $value, path: $here));
				continue;
			}

			if (is_string($value) === true && self::isVisible(path: $here) === true) {
				$found[$here] = $value;
			}
		}

		return $found;
	}//end visibleStrings()

	/**
	 * Whether the string at a path is one a reader sees: a label, button
	 * text, message, unit or fallback anywhere; the kind and fixed title of a
	 * calendar source; every label of a lookup's `values`.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function isVisible(string $path): bool {
		$keys = implode(
			separator: '|',
			array: [
				'label', 'submitLabel', 'successMessage', 'unit', 'fallback', 'group', 'otherLabel',
				'requiredMessage', 'buttonLabel', 'template', 'eyebrow', 'soonLabel', 'noteLabel', 'help',
				'composeLabel', 'composeHint', 'firstLabel', 'titleTemplate', 'subtitle', 'emptyLabel',
				'labelWhenEmpty', 'markdown',
			]
		);

		return preg_match(pattern: '#/(' . $keys . ')$#', subject: $path) === 1
			|| preg_match('#/confirmation/(title|body|next)$#', $path) === 1
			|| preg_match('#/phrases/[^/]+/[^/]+$#', $path) === 1
			|| preg_match('#/(label|unit)/(one|other)$#', $path) === 1
			|| preg_match('#/sources/\d+/(kind|title)$#', $path) === 1
			|| preg_match('#/values/[^/]+$#', $path) === 1;
	}//end isVisible()

	/**
	 * A range question's open end keeps its answer values in every language,
	 * so the site still compares them with the chosen kind.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-says-when-in-one-question
	 *
	 * @return void
	 */
	public function testARangeOpenEndIsNotTranslated(): void {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL '.$text);
		$rule   = ['field' => 'reasonKind', 'values' => ['illness']];
		$config = (new PortalLabelTranslator(l10n: $l10n))->translate(manifest: ['label' => 'When?', 'openEndWhen' => $rule]);

		self::assertSame(expected: ['label' => 'NL When?', 'openEndWhen' => $rule], actual: $config);
	}//end testARangeOpenEndIsNotTranslated()

	/**
	 * Every visible parent string has a Dutch entry, so no guardian on a
	 * Dutch portal reads an English label.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-overview-reads-dutch
	 */
	public function testEveryParentLabelHasADutchEntry(): void {
		$english = (new PortalContributionProvider())->getContribution(['audience' => 'parent']);
		$strings = self::visibleStrings(manifest: $english);

		self::assertNotEmpty($strings);
		$missing = array_values(array_filter($strings, fn (string $text): bool => isset($this->dutch[$text]) === false));
		self::assertSame([], $missing, 'Parent portal strings without a Dutch entry in l10n/source/nl.json');
	}//end testEveryParentLabelHasADutchEntry()

	/**
	 * Through the container's l10n factory the parent manifest comes out in
	 * Dutch: section, column, action and form labels.
	 *
	 * @return void
	 */
	public function testTheParentManifestArrivesInDutch(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects(self::once())->method('get')->with('learniq')->willReturn($this->dutchL10n());

		$manifest = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'parent']);
		$labels = array_column($manifest['collections'], 'label', 'id');

		self::assertSame('Mijn kinderen', $labels['parentChildren']);
		self::assertSame('Cijfers van mijn kind', $labels['parentGrades']);
		self::assertSame('Aanwezigheid van mijn kind', $labels['parentAttendance']);
		self::assertSame('Afwezigheidsmeldingen van mijn kind', $labels['parentExcuseRequests']);
		self::assertSame('Rapporten van mijn kind', $labels['parentReportCards']);
		self::assertSame('Uw geboekte oudergesprekken', $labels['parentConferenceSignups']);
		self::assertSame('Uw gesprekstijden', $labels['parentConferenceSlots']);

		$children = array_values(array_filter($manifest['collections'], fn (array $c): bool => $c['id'] === 'parentChildren'))[0];
		self::assertSame(['Voornaam', 'Achternaam'], array_column($children['columns'], 'label'));

		$actions = array_column($manifest['actions'], null, 'id');
		self::assertSame('Afwezigheid van uw kind melden', $actions['createExcuseRequest']['label']);
		self::assertSame('Kind', $actions['createExcuseRequest']['fieldConfigs']['learnerRef']['label']);
		self::assertSame('Afwezigheid melden', $actions['createExcuseRequest']['submitLabel']);
		self::assertSame('Voorkeur versturen', $actions['createConferenceSignup']['submitLabel']);
	}//end testTheParentManifestArrivesInDutch()

	/**
	 * Every visible string of the employer's manifest, and every step of a
	 * booking, has a Dutch entry (employer-portal-audience).
	 *
	 * @return void
	 */
	public function testEveryEmployerLabelHasADutchEntry(): void {
		$strings = self::visibleStrings(manifest: (new PortalContributionProvider())->getContribution(['audience' => 'employer']));
		$strings = array_merge(
			$strings,
			['Booked', 'Confirmed', 'Details complete', 'Course day', 'Result and certificate', 'Within 10 working days after the course', '%s place', '%s places']
		);

		$missing = array_values(array_filter($strings, fn (string $text): bool => isset($this->dutch[$text]) === false));
		self::assertSame([], $missing, 'Employer portal strings without a Dutch entry in l10n/source/nl.json');
	}//end testEveryEmployerLabelHasADutchEntry()

	/**
	 * Linda opens a booking in Dutch: every field the booking projects carries
	 * a label, the fields read "Inschrijvingsnummer", "Dagen", "Tijd", "Waar"
	 * and "Ingeschreven op", and its state reads "Bevestigd", never a stored
	 * value or an English schema title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-opened-booking-names-its-fields-in-the-readers-language
	 */
	public function testAnOpenedBookingNamesItsFieldsInDutch(): void {
		$factory = $this->createMock(type: IFactory::class);
		$factory->expects(self::once())->method('get')->with('learniq')->willReturn($this->dutchL10n());

		$manifest = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'employer']);
		$bookings = array_column($manifest['collections'], null, 'id')['employerBookings'];
		$configs = $bookings['fieldConfigs'];

		$unlabelled = array_values(
			array_filter(
				$bookings['fields'],
				static fn (string $field): bool => $field !== $bookings['scopeField'] && isset($configs[$field]['label']) === false
			)
		);
		// The scope field is her own company's reference, which scopes the read.
		self::assertSame(expected: [], actual: $unlabelled, message: 'booking fields without a label fall back to their schema title');

		self::assertSame(
			expected: ['Inschrijvingsnummer', 'Dagen', 'Tijd', 'Waar', 'Ingeschreven op'],
			actual: [
				$configs['bookingNumber']['label'],
				$configs['dayLabel']['label'],
				$configs['timeLabel']['label'],
				$configs['placeLabel']['label'],
				$configs['requestedAt']['label'],
			]
		);
		self::assertSame(expected: 'Bevestigd', actual: $configs['lifecycle']['valueLabels']['confirmed']);
		self::assertSame(expected: 'Bevestigd', actual: $configs['employerStatus']['valueLabels']['confirmed']);
	}//end testAnOpenedBookingNamesItsFieldsInDutch()

	/**
	 * Every visible string of the participant's manifest has a Dutch entry (participant-portal).
	 *
	 * @return void
	 */
	public function testEveryParticipantLabelHasADutchEntry(): void {
		$strings = self::visibleStrings(manifest: (new PortalContributionProvider())->getContribution(['audience' => 'participant']));

		self::assertNotEmpty($strings);
		$missing = array_values(array_filter($strings, fn (string $text): bool => isset($this->dutch[$text]) === false));
		self::assertSame([], $missing, 'Participant portal strings without a Dutch entry in l10n/source/nl.json');
	}//end testEveryParticipantLabelHasADutchEntry()

	/**
	 * Every visible string of the student manifest has a Dutch entry
	 * (site-pupil-portal-design).
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-pupil-site-reads-dutch
	 */
	public function testEveryStudentLabelHasADutchEntry(): void {
		$english = (new PortalContributionProvider())->getContribution(['audience' => 'student']);
		$strings = self::visibleStrings(manifest: $english);

		self::assertNotEmpty($strings);
		$missing = array_values(array_filter($strings, fn (string $text): bool => isset($this->dutch[$text]) === false));
		self::assertSame([], $missing, 'Pupil portal strings without a Dutch entry in l10n/source/nl.json');
	}//end testEveryStudentLabelHasADutchEntry()

	/**
	 * Through the container's l10n factory the student manifest comes out in
	 * Dutch, in the "je" form, and its ids stay as they were.
	 *
	 * @return void
	 */
	public function testTheStudentManifestArrivesInDutch(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects(self::once())->method('get')->with('learniq')->willReturn($this->dutchL10n());

		$manifest = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'student']);
		$labels = array_column($manifest['collections'], 'label', 'id');

		self::assertSame('Mijn cijfers', $labels['studentGrades']);
		self::assertSame('Mijn ingeleverde werk', $labels['studentSubmissions']);
		self::assertSame('Mijn toetsen', $labels['studentTests']);

		$actions = array_column($manifest['actions'], null, 'id');
		self::assertSame('Werk inleveren', $actions['createSubmission']['label']);
		self::assertSame('Je werk', $actions['createSubmission']['fieldConfigs']['attachmentRefs']['label']);
		self::assertSame('Toetsen die je kunt maken', $actions['listTests']['label']);
		self::assertSame('Afwezig melden', $actions['createExcuseRequest']['label']);

		// Her timetable (site-pupil-portal-design T5b): the label over the first lesson and the word of a change.
		$pages = array_column($manifest['pages'], null, 'id');
		self::assertSame('Je rooster vandaag', $pages['studentOverview']['blocks'][2]['label']);
		self::assertSame('Je eerste les', $pages['studentOverview']['blocks'][2]['firstLabel']);
		// Today's hours on her overview (bpv-hours-per-day T4, board esdoornveen/MijnOverzicht).
		self::assertSame(
			expected: ['Je uren van vandaag zijn nog niet geschreven', 'Uren van vandaag schrijven'],
			actual: [$pages['studentOverview']['blocks'][4]['titleTemplate'], $pages['studentOverview']['blocks'][4]['buttonLabel']]
		);
		// Her homework's pill in Dutch, its stored values and the lookup's stand-in kept (homework-reads-where-her-work-stands).
		$homework = $pages['studentOverview']['blocks'][5];
		self::assertSame('Huiswerk en toetsen', $homework['label']);
		self::assertSame(
			expected: ['not-handed-in' => 'Open', 'draft' => 'Open', 'submitted' => 'Ingeleverd', 'late' => 'Te laat ingeleverd', 'returned' => 'Nagekeken'],
			actual: $homework['statusLabels']
		);
		self::assertSame('not-handed-in', $homework['lookups'][0]['fallback']);
		self::assertSame('Alles van deze week', $pages['studentOverview']['blocks'][6]['label']);
		self::assertSame('Rooster', $pages['studentSessions']['label']);
		$sessions = array_column($manifest['collections'], null, 'id')['studentSessions'];
		self::assertSame('Ander lokaal', $sessions['fieldConfigs']['changeReasonKind']['valueLabels']['room-unavailable']);
	}//end testTheStudentManifestArrivesInDutch()

	/**
	 * A pupil who opens the absence form on a Dutch portal reads its first
	 * day as "Eerste dag dat je afwezig bent", and no word of the form
	 * addresses her with "u" or "uw".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-milan-reports-an-absence
	 */
	public function testThePupilsAbsenceFormAddressesHerWithJe(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($this->dutchL10n());

		$manifest = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'student']);
		$form = array_column($manifest['actions'], null, 'id')['createExcuseRequest'];

		self::assertSame('Eerste dag dat je afwezig bent', $form['fieldConfigs']['dateFrom']['label']);
		foreach (self::visibleStrings($form) as $path => $text) {
			self::assertDoesNotMatchRegularExpression('/\b(u|uw)\b/iu', $text, 'The absence form addresses her with "u" at '.$path);
		}
	}//end testThePupilsAbsenceFormAddressesHerWithJe()

	/**
	 * Every visible string of the trainer's and the assessor's manifests has a
	 * Dutch entry, and both arrive in Dutch through the container's factory.
	 *
	 * @return void
	 */
	public function testTheTrainerAndAssessorReadDutch(): void {
		foreach (['praktijkopleider', 'external-assessor'] as $audience) {
			$english = (new PortalContributionProvider())->getContribution(['audience' => $audience]);
			$strings = self::visibleStrings(manifest: $english);
			self::assertNotEmpty($strings, $audience);
			$missing = array_values(array_filter($strings, fn (string $text): bool => isset($this->dutch[$text]) === false));
			self::assertSame([], $missing, $audience . ' strings without a Dutch entry in l10n/source/nl.json');
		}

		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($this->dutchL10n());
		$provider = new PortalContributionProvider(l10nFactory: $factory);

		$trainer = array_column($provider->getContribution(['audience' => 'praktijkopleider'])['collections'], 'label', 'id');
		self::assertSame('Mijn stageplaatsen', $trainer['poBpvPlacements']);
		self::assertSame('Beoordelingen die u schreef', $trainer['poWerkprocesAssessments']);

		$assessor = $provider->getContribution(['audience' => 'external-assessor'])['collections'][0];
		self::assertSame('Gedeeld met u', $assessor['label']);
		self::assertSame(['Kandidaat', 'Portfolio', 'Toegang tot en met'], array_column($assessor['columns'], 'label'));
	}//end testTheTrainerAndAssessorReadDutch()

	/**
	 * The trainer's assessment form names its save-for-later button as the
	 * board draws it: "Bewaren voor later" (portaliq action-draft-label).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/trainer-saves-an-assessment-for-later/tasks.md#T2
	 */
	public function testTheTrainersSaveForLaterButtonReadsAsTheBoard(): void {
		$english = array_column((new PortalContributionProvider())->getContribution(['audience' => 'praktijkopleider'])['actions'], null, 'id');
		self::assertSame('Keep for later', $english['createWerkprocesAssessment']['draftLabel']);

		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($this->dutchL10n());
		$dutch = array_column((new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'praktijkopleider'])['actions'], null, 'id');
		self::assertSame('Bewaren voor later', $dutch['createWerkprocesAssessment']['draftLabel']);
	}//end testTheTrainersSaveForLaterButtonReadsAsTheBoard()

	/**
	 * Only visible strings move: ids, field names, schemas, the `labelField`
	 * a dropdown reads, and every scope value stay exactly as they were.
	 *
	 * @return void
	 */
	public function testOnlyVisibleStringsAreTranslated(): void {
		$english = (new PortalContributionProvider())->getContribution(['audience' => 'parent']);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);

		$translated = (new PortalLabelTranslator(l10n: $l10n))->translate(manifest: $english);

		$strip = static function (array $manifest, string $path='') use (&$strip): array {
			foreach ($manifest as $key => $value) {
				if ($key === 'valueLabels') {
					$manifest[$key] = array_keys($value);
				} else if (is_array($value) === true) {
					$manifest[$key] = $strip($value, $path.'/'.$key);
				} else if (self::isVisible(path: $path.'/'.$key) === true) {
					unset($manifest[$key]);
				}
			}

			return $manifest;
		};
		self::assertSame($strip($english), $strip($translated));
		foreach (self::visibleStrings(manifest: $translated) as $path => $text) {
			self::assertStringStartsWith('NL:', $text, $path);
		}
	}//end testOnlyVisibleStringsAreTranslated()

	/**
	 * A guardian reads statuses and the kinds of absence in Dutch, while the
	 * stored values they are keyed by stay exactly as the schema has them.
	 *
	 * @return void
	 */
	public function testStatusesAndAbsenceKindsArriveInDutch(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($this->dutchL10n());

		$manifest    = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'parent']);
		$collections = array_column($manifest['collections'], null, 'id');
		$statusOf    = static function (array $collection, string $field): array {
			return array_column($collection['columns'], 'valueLabels', 'field')[$field];
		};

		self::assertSame(
			['submitted' => 'Ingediend', 'approved' => 'Goedgekeurd', 'rejected' => 'Afgewezen'],
			$statusOf($collections['parentExcuseRequests'], 'lifecycle')
		);
		self::assertSame('Afwezig (geoorloofd)', $statusOf($collections['parentAttendance'], 'status')['absent-excused']);
		self::assertSame('Op de wachtlijst', $statusOf($collections['parentConferenceSignups'], 'lifecycle')['waitlisted']);
		self::assertSame('Niet verschenen', $statusOf($collections['parentConferenceSlots'], 'lifecycle')['no-show']);

		$kinds = array_column($manifest['actions'], null, 'id')['createExcuseRequest']['fieldConfigs']['reasonKind']['valueLabels'];
		self::assertSame('Ziekte', $kinds['illness']);
		self::assertSame('Medische afspraak', $kinds['medical-appointment']);
	}//end testStatusesAndAbsenceKindsArriveInDutch()

	/**
	 * The figure cards arrive in Dutch singular and plural: "1 dag" and
	 * "5 dagen", "1 keer", and "1 minuut in totaal" (lq-polish, 2026-10-03).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/parent-figures-singular-and-plural/specs/portal-contribution/spec.md#requirement-the-figure-cards-count-in-singular-and-plural
	 */
	public function testTheFigureCardsArriveInDutchSingularAndPlural(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($this->dutchL10n());

		$manifest = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'parent']);
		$record   = array_column($manifest['pages'], null, 'id')['parentChildren'];
		$kpi      = array_values(array_filter($record['blocks'], static fn (array $b): bool => $b['type'] === 'kpi'))[0];

		self::assertSame(['one' => 'dag', 'other' => 'dagen'], $kpi['cards'][0]['unit']);
		self::assertSame(['one' => 'keer', 'other' => 'keer'], $kpi['cards'][1]['unit']);
		self::assertSame(['one' => 'minuut in totaal', 'other' => 'minuten in totaal'], $kpi['cards'][1]['details'][0]['label']);
		self::assertSame('met toestemming', $kpi['cards'][0]['details'][0]['label']);
	}//end testTheFigureCardsArriveInDutchSingularAndPlural()

	/**
	 * Every labelled value is a value the schema stores, and every value the
	 * schema stores has a label, so a renamed enum value cannot slip past.
	 *
	 * @return void
	 */
	public function testEveryValueLabelMatchesTheSchemaEnum(): void {
		$register   = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/lib/Settings/learniq_register.json'), true);
		$schemas    = array_column($register['components']['schemas'], null, 'slug');
		$enumOf     = static fn (string $schema, string $property): array => $schemas[$schema]['properties'][$property]['enum'];
		$labelSets  = [
			[PortalValueLabels::EXCUSE_STATUS, 'excuse-request', 'lifecycle'],
			[PortalValueLabels::ABSENCE_KIND, 'excuse-request', 'reasonKind'],
			[PortalValueLabels::LEAVE_STATUS, 'leave-request', 'lifecycle'],
			[PortalValueLabels::LEAVE_KIND, 'leave-request', 'kind'],
			[PortalValueLabels::ATTENDANCE_STATUS, 'attendance-record', 'status'],
			[PortalValueLabels::SIGNUP_STATUS, 'conference-signup', 'lifecycle'],
			[PortalValueLabels::SLOT_STATUS, 'conference-slot', 'lifecycle'],
			[PortalValueLabels::WERKPROCES_ASSESSMENT, 'werkproces-assessment', 'assessment'],
			[EmployerSitePages::BOOKING_STATUS, 'course-booking', 'employerStatus'],
			[EmployerSitePages::DETAILS_STATUS, 'enrolment', 'detailsStatus'],
		];
		foreach ($labelSets as [$labels, $schema, $property]) {
			self::assertSame($enumOf($schema, $property), array_keys($labels), $schema.'.'.$property);
		}
	}//end testEveryValueLabelMatchesTheSchemaEnum()

	/**
	 * Without a translator the manifest is returned untouched.
	 *
	 * @return void
	 */
	public function testWithoutATranslatorTheManifestStaysEnglish(): void {
		$manifest = ['label' => 'My children', 'columns' => [['field' => 'givenName', 'label' => 'First name']]];

		self::assertSame($manifest, (new PortalLabelTranslator())->translate(manifest: $manifest));
	}//end testWithoutATranslatorTheManifestStaysEnglish()

	/**
	 * The child-card chip and the other words the school boards brought in
	 * (school-portals-match-their-boards, student-portal-reads-like-the-boards)
	 * reach a Dutch guardian and pupil in Dutch: "Ziek gemeld", "Op school",
	 * "BPV en uren", "Teruggestuurd", the grade columns and the conversation tile.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-childs-card-says-where-the-child-is-today
	 * @spec   openspec/specs/bpv/spec.md#scenario-the-dentist-on-tuesday
	 */
	public function testTheBoardWordsArriveInDutch(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($this->dutchL10n());
		$provider = new PortalContributionProvider(l10nFactory: $factory);

		$parent   = $provider->getContribution(['audience' => 'parent']);
		$overview = array_column($parent['pages'], null, 'id')['parentOverview'];
		$cards    = array_values(array_filter($overview['blocks'], static fn (array $b): bool => ($b['display'] ?? '') === 'cards'))[0];
		self::assertSame(['Ziek gemeld', 'Op school'], [$cards['status']['label'], $cards['status']['otherLabel']]);
		$calendar = array_values(array_filter($overview['blocks'], static fn (array $b): bool => $b['type'] === 'calendar'))[0];
		$slots    = array_values(array_filter($calendar['sources'], static fn (array $src): bool => $src['collection'] === 'parentConferenceSlots'))[0];
		self::assertSame($this->dutch['Parent-teacher conversation'], $slots['title']);
		self::assertNotSame('Parent-teacher conversation', $slots['title']);

		$student = $provider->getContribution(['audience' => 'student']);
		$pages   = array_column($student['pages'], null, 'id');
		self::assertSame('BPV en uren', $pages['studentHourWeeks']['label']);
		$collections = array_column($student['collections'], null, 'id');
		self::assertSame(['Vak', 'Datum', 'Cijfer'], array_column($collections['studentGrades']['columns'], 'label'));
		$status = array_column($collections['studentHourWeeks']['columns'], null, 'field')['lifecycle'];
		self::assertSame('Teruggestuurd', $status['valueLabels']['rejected']);
	}//end testTheBoardWordsArriveInDutch()
}//end class
