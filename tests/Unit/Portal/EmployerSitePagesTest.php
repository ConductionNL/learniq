<?php

/**
 * The employer's portal: her collections, forms and pages, and the claims
 * her invitation writes.
 *
 * Every key used here survives portaliq's own normaliser on development
 * (ca59103), checked by running this manifest through PortalManifestNormaliser;
 * only the `count` widget is dropped until portaliq ships it.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-only-her-own-companys-people-and-bookings
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\EmployerPortalInvitation;
use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\EmployerSitePages;
use OCA\Learniq\Portal\PortalContributionProvider;
use OCA\Learniq\Service\Portal\EmployerBookingSteps;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Stand-in for portaliq's provision event.
 */
class FakeEmployerProvisionEvent extends Event {

	/**
	 * What portaliq answers with.
	 *
	 * @var string
	 */
	public string $subjectRef = 'linda-account';

	/**
	 * Constructor.
	 *
	 * @param string $appId         The asking app.
	 * @param string $audience      The portal audience.
	 * @param string $organisation  The portal organisation.
	 * @param string $identityType  The identity type.
	 * @param string $identityRef   The identity reference.
	 * @param string $email         The address to invite.
	 * @param bool   $verifiedEmail Whether it is verified.
	 * @param string $displayName   The person's name.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $audience,
		public readonly string $organisation,
		public readonly string $identityType = '',
		public readonly string $identityRef = '',
		public readonly string $email = '',
		public readonly bool $verifiedEmail = false,
		public readonly string $displayName = '',
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The account.
	 *
	 * @return string
	 */
	public function getSubjectRef(): string {
		return $this->subjectRef;
	}//end getSubjectRef()
}//end class

/**
 * Stand-in for portaliq's claim event.
 */
class FakeEmployerClaimEvent extends Event {

	/**
	 * Constructor.
	 *
	 * @param string $appId      The asking app.
	 * @param string $subjectRef The account.
	 * @param string $claimName  The claim.
	 * @param string $value      Its value.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $subjectRef,
		public readonly string $claimName,
		public readonly string $value,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Always written.
	 *
	 * @return string
	 */
	public function getResult(): string {
		return 'ok';
	}//end getResult()
}//end class

/**
 * The employer audience.
 */
class EmployerSitePagesTest extends TestCase {

	/**
	 * The employer's manifest, as portaliq receives it.
	 *
	 * @return array<string, mixed>
	 */
	private static function manifest(): array {
		return (new PortalContributionProvider())->getContribution(['audience' => 'employer']);
	}//end manifest()

	/**
	 * Learniq serves the employer, and her manifest is the employer's pages.
	 *
	 * @return void
	 */
	public function testLearniqServesTheEmployer(): void {
		self::assertContains('employer', (new PortalContributionProvider())->getAudiences());
		$pages = array_column(self::manifest()['pages'], null, 'id');
		self::assertTrue($pages['employerOverview']['home']);
		self::assertSame(['greeting', 'tasks', 'collection', 'cta', 'collection', 'cta'], array_column($pages['employerOverview']['blocks'], 'type'));
		self::assertSame('employerBookings', $pages['employerBookings']['record']['collection']);
	}//end testLearniqServesTheEmployer()

	/**
	 * Every read is matched on her company's claim, except the editions she
	 * may book, which are matched on the location claim; nothing is joined.
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-another-companys-messages-stay-out
	 */
	public function testEveryReadIsHerCompanysOwn(): void {
		foreach (self::manifest()['collections'] as $collection) {
			self::assertArrayNotHasKey('via', $collection, $collection['id']);
			if ($collection['id'] === 'employerEditions') {
				self::assertSame(['locationId', 'editionLocationRef'], [$collection['scopeField'], $collection['scopeClaim']]);
				continue;
			}

			if ($collection['id'] === 'employerCompany') {
				// Her company's own row: its id is the organisationRef claim.
				self::assertSame(expected: ['id', 'organisationRef'], actual: [$collection['scopeField'], $collection['scopeClaim']]);
				continue;
			}

			self::assertSame(['organisationRef', 'organisationRef'], [$collection['scopeField'], $collection['scopeClaim']], $collection['id']);
			self::assertContains('organisationRef', $collection['fields'], $collection['id']);
		}
	}//end testEveryReadIsHerCompanysOwn()

	/**
	 * The birth date is written, never read: no collection projects it, and
	 * no read of a profile shows more than names and department.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-supplies-a-missing-birth-date-and-never-reads-it
	 */
	public function testTheBirthDateIsNeverRead(): void {
		foreach (self::manifest()['collections'] as $collection) {
			self::assertNotContains('birthDate', $collection['fields'], $collection['id']);
			if ($collection['schema'] === 'learner-profile') {
				self::assertSame([], array_diff($collection['fields'], ['organisationRef', 'fullName', 'givenName', 'familyName', 'department', 'lifecycle']));
			}
		}
	}//end testTheBirthDateIsNeverRead()

	/**
	 * Every form posts to learniq with her company stamped from the claim,
	 * and every choice list reads a collection she has over that schema; where
	 * two collections share a schema the narrower one comes first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function testTheFormsStampHerCompanyAndPickFromHerOwnRows(): void {
		$manifest = self::manifest();
		$firstBySchema = [];
		foreach ($manifest['collections'] as $collection) {
			$firstBySchema[$collection['schema']] ??= $collection;
		}

		self::assertSame('employerComingBookings', $firstBySchema['course-booking']['id']);
		self::assertSame('employerOpenTasks', $firstBySchema['enrolment']['id']);
		$actions = array_column($manifest['actions'], null, 'id');
		self::assertSame(
			expected: ['enrolEmployees', 'addBookingParticipant', 'substituteParticipant', 'supplyBirthDate', 'employerCertificatesDownload'],
			actual: array_keys($actions)
		);
		foreach ($actions as $action) {
			self::assertSame('endpoint-forward', $action['type']);
			self::assertStringStartsWith('/apps/learniq/api/portal/employer/', $action['endpoint']);
			self::assertSame('organisationRef', $action['subjectField']);
			self::assertSame('organisationRef', $action['scopeClaim']);
			self::assertNotContains('organisationRef', $action['fields'], 'the company is never a form field');
			foreach (($action['optionsProviders'] ?? []) as $field => $provider) {
				$source = $firstBySchema[$provider['schema']];
				self::assertContains($provider['labelField'], $source['fields'], $action['id'] . '.' . $field);
				if ($provider['valueField'] !== 'id') {
					self::assertContains($provider['valueField'], $source['fields'], $action['id'] . '.' . $field);
				}
			}
		}
	}//end testTheFormsStampHerCompanyAndPickFromHerOwnRows()

	/**
	 * "Alle geldige certificaten downloaden": the certificates page offers
	 * the bundle and lists what was kept on her company's own row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
	 */
	public function testTheCertificatesPageOffersOneDownloadOfEveryValidCertificate(): void {
		$manifest = self::manifest();
		$action   = array_column($manifest['actions'], null, 'id')['employerCertificatesDownload'];
		self::assertSame(expected: '/apps/learniq/api/portal/employer/certificates-archive', actual: $action['endpoint']);
		self::assertSame(expected: 'POST', actual: $action['method']);
		self::assertSame(expected: [], actual: $action['fields'], message: 'nothing to fill in: the company comes from the claim');

		$company = array_column($manifest['collections'], null, 'id')['employerCompany'];
		self::assertSame(expected: 'client-organisation', actual: $company['schema']);
		self::assertFalse(condition: $company['listable']);
		self::assertSame(expected: ['name'], actual: $company['fields']);
		self::assertSame(expected: 'employerDocuments', actual: $company['documents']['provider']);

		$page   = array_column($manifest['pages'], null, 'id')['employerCertificates'];
		$blocks = array_column($page['blocks'], 'type');
		self::assertSame(expected: ['collection', 'action', 'documents'], actual: $blocks);
		self::assertSame(expected: 'employerCertificatesDownload', actual: $page['blocks'][1]['action']);
		self::assertSame(expected: 'employerCompany', actual: $page['blocks'][2]['collection']);
	}//end testTheCertificatesPageOffersOneDownloadOfEveryValidCertificate()

	/**
	 * "Collega in zijn plaats" is a row action on her participants: the row
	 * stamps its enrolment, she picks the colleague from her own employees,
	 * and the button shows only on a participant who still has a place.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-employer-substitutes-a-colleague/tasks.md#T4
	 */
	public function testAParticipantRowOffersAColleagueInTheirPlace(): void {
		$manifest = self::manifest();
		$collections = array_column($manifest['collections'], null, 'id');
		$actions = array_column($manifest['actions'], null, 'id');

		self::assertSame([EmployerSitePages::SUBSTITUTE_ACTION], $collections['employerParticipants']['rowActions']);
		$action = $actions[EmployerSitePages::SUBSTITUTE_ACTION];
		self::assertSame('/apps/learniq/api/portal/employer/substitutions', $action['endpoint']);
		self::assertSame('POST', $action['method']);
		self::assertSame('enrolmentId', $action['rowField']);
		self::assertSame(['enrolmentId', 'substituteRef'], $action['fields']);
		self::assertSame(['enrolmentId', 'substituteRef'], $action['requiredFields']);
		self::assertSame(['field' => 'lifecycle', 'in' => ['pending', 'active']], $action['rowWhen']);
		self::assertContains('lifecycle', $collections['employerParticipants']['fields'], 'the row condition reads a projected field');
		self::assertSame('learner-profile', $action['optionsProviders']['substituteRef']['schema']);
		self::assertSame('id', $action['optionsProviders']['substituteRef']['valueField']);
	}//end testAParticipantRowOffersAColleagueInTheirPlace()

	/**
	 * Every block names a collection or action of this manifest, and each
	 * field a block reads is projected by its collection.
	 *
	 * @return void
	 */
	public function testEveryBlockReadsWhatExists(): void {
		$manifest = self::manifest();
		$collections = array_column($manifest['collections'], null, 'id');
		$actions = array_column($manifest['actions'], 'id');
		foreach ($manifest['pages'] as $page) {
			foreach ($page['blocks'] as $block) {
				if (isset($block['collection']) === true) {
					self::assertArrayHasKey($block['collection'], $collections, $page['id']);
					$fields = $collections[$block['collection']]['fields'];
					foreach (['dateField', 'subtitleField', 'statusField', 'statusNoteField', 'dueField', 'recordField'] as $key) {
						if (isset($block[$key]) === true) {
							self::assertContains($block[$key], $fields, $page['id'] . ' ' . $key);
						}
					}

					foreach (array_merge(($block['titleFields'] ?? []), ($block['subtitleFields'] ?? [])) as $field) {
						self::assertContains($field, $fields, $page['id']);
					}
				}

				if (isset($block['action']) === true) {
					self::assertContains($block['action'], $actions, $page['id']);
				}
			}
		}

		self::assertSame(EmployerSitePages::STEPS_PROVIDER, $collections['employerBookings']['steps']['provider']);
		self::assertSame('cases', $collections['employerBookings']['kind']);
		self::assertTrue(method_exists(PortalContributionProvider::class, EmployerSitePages::STEPS_PROVIDER));
	}//end testEveryBlockReadsWhatExists()

	/**
	 * Her people's issued certificates, the first to expire first, with the
	 * expiry as a pill and in words (portal-certificates).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sees-her-peoples-certificates-the-first-to-expire-first
	 */
	public function testHerPeoplesCertificatesExpireFirstOnTop(): void {
		$manifest = self::manifest();
		$certificates = array_column($manifest['collections'], null, 'id')['employerCertificates'];
		self::assertSame('credential', $certificates['schema']);
		self::assertSame(['lifecycle' => 'issued', 'kind' => 'certificate'], $certificates['filter']);
		self::assertSame(['field' => 'expiresAt', 'direction' => 'asc'], $certificates['defaultSort']);
		self::assertNotContains('signature', $certificates['fields']);
		self::assertNotContains('openbadges3Payload', $certificates['fields']);

		$overview = array_column($manifest['pages'], null, 'id')['employerOverview'];
		$rows = array_values(array_filter($overview['blocks'], static fn (array $b): bool => ($b['collection'] ?? '') === 'employerCertificates'))[0];
		self::assertSame(['expiryStatus', 'expiryLabel', 'renewalLine'], [$rows['statusField'], $rows['statusNoteField'], $rows['quoteField']]);
		self::assertSame('warning', $rows['statusTones']['expiring']);
		self::assertArrayHasKey('employerCertificates', array_column($manifest['pages'], null, 'id'));
	}//end testHerPeoplesCertificatesExpireFirstOnTop()

	/**
	 * The steps provider answers through the service, and nothing without it.
	 *
	 * @return void
	 */
	public function testTheStepsProviderAsksTheService(): void {
		self::assertSame([], (new PortalContributionProvider())->employerBookingSteps(id: 'b-1'));
		$steps = $this->createMock(EmployerBookingSteps::class);
		$steps->expects(self::once())->method('forBooking')->with('b-1')->willReturn([['label' => 'Booked', 'state' => 'done']]);
		self::assertSame([['label' => 'Booked', 'state' => 'done']], (new PortalContributionProvider(bookingSteps: $steps))->employerBookingSteps(id: 'b-1'));
	}//end testTheStepsProviderAsksTheService()

	/**
	 * The invitation provisions an `employer` account with the company's
	 * eHerkenning reference, and writes exactly the claims the collections
	 * are scoped by, plus the company's name for the session.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
	 * @spec   openspec/specs/portal-identity/spec.md#scenario-jansens-contact-person-is-invited
	 */
	public function testTheInvitationWritesTheClaimsTheCollectionsRead(): void {
		$store = new RegisterFaithfulStore();
		$store->rows = [
			'client-organisation' => [
				[
					'id' => 'co-jansen',
					'name' => 'Jansen Installatietechniek BV',
					'eherkenningRef' => 'eherkenning-jansen',
					'contactName' => 'Linda Jansen',
					'contactEmail' => 'linda@jansen.example',
					'locationId' => 'loc-1',
					'lifecycle' => 'active',
					'@self' => ['organisation' => 'uuid-default'],
				],
				[
					'id' => 'co-gone',
					'name' => 'Weg BV',
					'contactEmail' => 'x@weg.example',
					'lifecycle' => 'inactive',
					'@self' => ['organisation' => 'uuid-default']
				],
				['id' => 'co-elsewhere', 'name' => 'Elders BV', 'contactEmail' => 'y@elders.example', '@self' => ['organisation' => 'uuid-other']],
			],
		];
		$objectService = $this->createMock(ObjectService::class);
		$context = null;
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config = []) use ($store, &$context): array {
				// Acting for an organisation, OpenRegister returns only that organisation's rows.
				$rows = $store->findAll($config, false, false);
				if ($context === null) {
					return $rows;
				}

				$inContext = [];
				foreach ($rows as $row) {
					$serialised = $row;
					if (is_array(value: $row) === false) {
						$serialised = (array)$row->jsonSerialize();
					}

					if (($serialised['@self']['organisation'] ?? null) === $context) {
						$inContext[] = $row;
					}
				}

				return $inContext;
			}
		);
		$objectService->method('runForOrganisation')->willReturnCallback(
			static function (string $organisationUuid, callable $operation) use (&$context): mixed {
				$context = $organisationUuid;
				try {
					return $operation();
				} finally {
					$context = null;
				}
			}
		);
		$dispatched = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event) use (&$dispatched): void {
			$dispatched[] = $event;
		});
		$invitation = new EmployerPortalInvitation(
			objectService: $objectService,
			dispatcher: $dispatcher,
			logger: new NullLogger(),
			provisionEventClass: FakeEmployerProvisionEvent::class,
			claimEventClass: FakeEmployerClaimEvent::class
		);

		$tenant = new PortalTenant(slug: 'default-organisation', uuid: 'uuid-default');
		self::assertSame(
			expected: ['status' => 'invited', 'subjectRef' => 'linda-account'],
			actual: $invitation->invite(organisationRef: 'co-jansen', tenant: $tenant)
		);
		self::assertSame(expected: 'default-organisation', actual: $dispatched[0]->organisation);
		self::assertSame(['employer', 'eherkenning', 'eherkenning-jansen', 'linda@jansen.example', 'Linda Jansen'], [$dispatched[0]->audience, $dispatched[0]->identityType, $dispatched[0]->identityRef, $dispatched[0]->email, $dispatched[0]->displayName]);
		$claims = [];
		foreach (array_slice($dispatched, 1) as $claim) {
			$claims[$claim->claimName] = $claim->value;
		}

		self::assertSame(['organisationRef' => 'co-jansen', 'organisationName' => 'Jansen Installatietechniek BV', 'editionLocationRef' => 'loc-1'], $claims);
		$read = array_unique(array_column(self::manifest()['collections'], 'scopeClaim'));
		self::assertSame([], array_diff($read, array_keys($claims)), 'every claim a collection reads is written');

		$unknown = ['status' => 'refused', 'reason' => 'company-unknown'];
		self::assertSame(expected: $unknown, actual: $invitation->invite(organisationRef: 'co-gone', tenant: $tenant));
		self::assertSame(expected: $unknown, actual: $invitation->invite(organisationRef: 'co-none', tenant: $tenant));
		self::assertSame(
			expected: $unknown,
			actual: $invitation->invite(organisationRef: 'co-elsewhere', tenant: $tenant),
			message: 'a company of another organisation'
		);
		$invalid = $invitation->invite(organisationRef: 'co-jansen', tenant: $tenant, email: 'geen-adres');
		self::assertSame(expected: ['status' => 'refused', 'reason' => 'email-invalid'], actual: $invalid);
	}//end testTheInvitationWritesTheClaimsTheCollectionsRead()

	/**
	 * A booking shows its participants as the board does (name, certificate
	 * line, details pill), and the certificates group per certificate
	 * (REPORT-2, item 9).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/placement-and-bookings-follow-the-boards/specs/portal-contribution/spec.md#requirement-a-booking-lists-its-participants-and-the-certificates-group-per-certificate
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-linda-opens-the-f-gassen-booking
	 */
	public function testABookingListsItsParticipantsAndCertificatesGroup(): void {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => EmployerSitePages::AUDIENCE]);
		$bookings = array_column($manifest['pages'], null, 'id')['employerBookings'];
		$people   = array_values(array_filter($bookings['blocks'], static fn (array $b): bool => ($b['collection'] ?? '') === 'employerParticipants'))[0];
		// A table, so portaliq draws the participants' row action ("Collega in zijn plaats").
		self::assertArrayNotHasKey('display', $people);
		self::assertSame('bookingRef', $people['recordField']);

		$collections = array_column($manifest['collections'], null, 'id');
		self::assertSame(['learnerName', 'certificateLine', 'detailsStatus'], array_column($collections['employerParticipants']['columns'], 'field'));
		self::assertSame(array_keys(EmployerSitePages::DETAILS_STATUS), array_keys($collections['employerParticipants']['fieldConfigs']['detailsStatus']['valueLabels']));
		self::assertSame('courseName', $collections['employerCertificates']['groupByField']);
		self::assertContains('courseName', $collections['employerCertificates']['fields']);
		foreach (['learnerName', 'certificateLine', 'detailsStatus'] as $field) {
			self::assertContains($field, $collections['employerParticipants']['fields']);
		}
	}//end testABookingListsItsParticipantsAndCertificatesGroup()

	/**
	 * The certificate groups read in expiry order: the group whose first holder's
	 * certificate expires first stands on top (portaliq `groupOrder: 'rows'`).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-certificates-group-the-first-to-expire-first/tasks.md#T1
	 */
	public function testTheCertificateGroupsReadTheFirstToExpireFirst(): void {
		$manifest     = (new PortalContributionProvider())->getContribution(['audience' => EmployerSitePages::AUDIENCE]);
		$certificates = array_column($manifest['collections'], null, 'id')['employerCertificates'];
		self::assertSame(expected: 'courseName', actual: $certificates['groupByField']);
		self::assertSame(expected: 'rows', actual: $certificates['groupOrder']);
		self::assertSame(expected: ['field' => 'expiresAt', 'direction' => 'asc'], actual: $certificates['defaultSort']);
	}//end testTheCertificateGroupsReadTheFirstToExpireFirst()

	/**
	 * Each certificate row links to its own check page with a word, not with
	 * the bare address: the column carries a `linkLabel` the translator moves.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-certificates-group-the-first-to-expire-first/tasks.md#T2
	 */
	public function testEachCertificateRowLinksToItsCheckPageWithAWord(): void {
		$manifest     = (new PortalContributionProvider())->getContribution(['audience' => EmployerSitePages::AUDIENCE]);
		$certificates = array_column($manifest['collections'], null, 'id')['employerCertificates'];
		$columns      = array_column($certificates['columns'], null, 'field');
		self::assertSame(expected: 'link', actual: $columns['verificationUrl']['render']);
		self::assertSame(expected: 'Check', actual: $columns['verificationUrl']['linkLabel']);
	}//end testEachCertificateRowLinksToItsCheckPageWithAWord()

	/**
	 * An opened booking names every field it shows in words the translator
	 * moves: no field falls back to its English schema title. The state reads
	 * as words, not as `confirmed`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-opened-booking-names-its-fields-in-the-readers-language
	 */
	public function testAnOpenedBookingNamesEveryField(): void {
		$collections = array_column(self::manifest()['collections'], null, 'id');
		$dutch = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true)['translations'];
		foreach (['employerBookings', 'employerComingBookings'] as $id) {
			$configs = $collections[$id]['fieldConfigs'];
			foreach (array_diff($collections[$id]['fields'], ['organisationRef']) as $field) {
				self::assertArrayHasKey('label', ($configs[$field] ?? []), $id . '.' . $field);
				self::assertArrayHasKey($configs[$field]['label'], $dutch, $configs[$field]['label']);
			}

			self::assertSame('Confirmed', $configs['lifecycle']['valueLabels']['confirmed']);
		}
	}//end testAnOpenedBookingNamesEveryField()

	/**
	 * The institute's messages about her enrolments reach her Berichten: an
	 * inbox over course notices, scoped to her company, naming the sender
	 * line, the enrolment line and its link as message fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-linda-reads-that-one-birth-date-is-still-missing
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-another-companys-messages-stay-out
	 */
	public function testTheAcademysMessagesNameTheirSenderAndEnrolment(): void {
		$notices = array_column(self::manifest()['collections'], null, 'id')['employerNotices'];
		self::assertSame(expected: ['inbox', 'course-notice'], actual: [$notices['kind'], $notices['schema']]);
		self::assertSame(expected: ['organisationRef', 'organisationRef'], actual: [$notices['scopeField'], $notices['scopeClaim']]);
		self::assertSame(expected: ['subject' => 'noticeSubject', 'body' => 'noticeText', 'receivedAt' => 'noticeAt'], actual: $notices['messageFields']);
		self::assertSame(
			expected: ['senderLine', 'aboutLine', 'aboutLink'],
			actual: [$notices['senderRoleField'], $notices['aboutField'], $notices['aboutLinkField']]
		);
		foreach (['senderLine', 'aboutLine', 'aboutLink', 'noticeSubject', 'noticeText', 'noticeAt'] as $field) {
			self::assertContains(needle: $field, haystack: $notices['fields']);
		}
	}//end testTheAcademysMessagesNameTheirSenderAndEnrolment()
}//end class
