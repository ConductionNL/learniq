<?php

/**
 * Learniq CredentialIssuanceHandler unit tests.
 *
 * A completed enrolment on a course with a certificate template must produce a
 * Credential that is signed when it is saved. OpenRegister runs lifecycle
 * guards and actions on updates only, so nothing signs a credential on create
 * unless the handler does (learniq#182). These tests hand the handler the real
 * ObjectTransitionedEvent, sign with the real CredentialSigningService and a
 * real RSA key, and check the saved object against the Credential schema's own
 * `required` list in learniq_register.json.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-an-issued-certificate-carries-a-signed-europass-form
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\Registrar\EventListenerWiring;
use OCA\Learniq\Listener\CredentialIssuanceHandler;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\ContractImplementations;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\Learniq\Service\EdciPayloadBuilder;
use OCA\Learniq\Service\EuropassIssuer;
use OCA\Learniq\Service\CredentialSigningService;
use OCA\Learniq\Service\CertificatePdfDelegationService;
use OCA\Learniq\Kernel\Contracts\ReadableCopiesInterface;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Service\SigningKeyConfigKey;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionNamedType;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for the Enrolment.completed to signed Credential bridge.
 */
class CredentialIssuanceHandlerTest extends TestCase {
	private const TENANT = 'tenant-kompas';
	private const SCHOOL_NAME = 'Voorbeeld Opleidingscentrum Het Kompas';

	/**
	 * The learner's Nextcloud user id, what Enrolment.learnerId holds.
	 */
	private const LEARNER_UID = 'k.jansen';

	/**
	 * The learner's LearnerProfile uuid in the tenant, what Credential.learnerId must hold.
	 */
	private const LEARNER_PROFILE = 'ee06000c-0000-4000-8000-000000000042';

	/**
	 * Whether the learner has a LearnerProfile in the tenant.
	 *
	 * @var bool
	 */
	private bool $learnerHasProfile = true;

	/**
	 * Whether the tenant has a School record.
	 *
	 * @var bool
	 */
	private bool $tenantHasSchool = true;

	/**
	 * Whether an automatic credential was already issued for the enrolment.
	 *
	 * @var bool
	 */
	private bool $alreadyIssued = false;

	/**
	 * Extra properties of the course under test.
	 * @var array<string, mixed>
	 */
	private array $courseExtra = [];

	/**
	 * The Regulation rows the register holds, as data.
	 * @var array<int, array<string, mixed>>
	 */
	private array $regulations = [];

	/**
	 * When the enrolment under test completed.
	 * @var string
	 */
	private string $completedAt = '2026-09-28T10:00:00+02:00';

	/**
	 * Warnings the handler logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * Errors the handler logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $errors = [];

	/**
	 * PEM private key of the test tenant.
	 *
	 * @var string
	 */
	private string $privateKeyPem = '';

	/**
	 * PEM public key of the test tenant.
	 *
	 * @var string
	 */
	private string $publicKeyPem = '';

	/**
	 * Every saveObject() call the handler made, as [object, schema, uuid].
	 *
	 * @var array<int, array{object: array<string,mixed>, schema: mixed, uuid: ?string, rbac: bool}>
	 */
	private array $saved = [];

	/**
	 * Generate a real RSA keypair for the tenant.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$resource = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
		self::assertNotFalse($resource);
		openssl_pkey_export($resource, $privateKeyPem);
		$this->privateKeyPem = (string)$privateKeyPem;
		$details = openssl_pkey_get_details($resource);
		$this->publicKeyPem = (string)$details['key'];
		$this->saved = [];
		$this->warnings = [];
		$this->errors = [];
		$this->learnerHasProfile = true;
		$this->tenantHasSchool = true;
		$this->alreadyIssued = false;
		$this->courseExtra = [];
		$this->regulations = [];
		$this->completedAt = '2026-09-28T10:00:00+02:00';
	}//end setUp()

	/**
	 * The saved credential carries every property the Credential schema requires.
	 *
	 * Red before the fix: `signature`, `openbadges3Payload` and `issuerDid` were
	 * never sent, because the handler relied on a lifecycle guard that
	 * OpenRegister does not run on a create.
	 *
	 * @return void
	 */
	public function testACompletedEnrolmentSavesACredentialWithEveryRequiredProperty(): void {
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		self::assertCount(1, $this->saved, 'Exactly one credential is saved for one completion.');
		$credential = $this->saved[0]['object'];
		self::assertSame('credential', $this->saved[0]['schema']);

		$missing = [];
		foreach ($this->credentialRequiredProperties() as $property) {
			if (array_key_exists($property, $credential) === false
				|| $credential[$property] === null
				|| $credential[$property] === ''
				|| $credential[$property] === []
			) {
				$missing[] = $property;
			}
		}

		self::assertSame([], $missing, 'The saved credential lacks properties the Credential schema requires.');
		self::assertStringStartsWith('did:', (string)$credential['issuerDid']);
		self::assertIsArray($credential['openbadges3Payload']);
		self::assertArrayHasKey('proof', $credential['openbadges3Payload']);
	}//end testACompletedEnrolmentSavesACredentialWithEveryRequiredProperty()

	/**
	 * A course that names a certificate template asks for the PDF on issue; without
	 * filinq the certificate is still issued and signed, with the reason recorded.
	 *
	 * @return void
	 */
	public function testIssuingOnATemplateRecordsThePdfOutcomeWithoutBlocking(): void {
		$this->courseExtra = ['certificateTemplateSlug' => 'bhv-basis'];
		$this->buildHandler(tenantHasKey: true)->handle($this->completionEvent());

		self::assertCount(1, $this->saved);
		$credential = $this->saved[0]['object'];
		self::assertSame('unavailable', $credential['pdfRenderStatus']);
		self::assertStringContainsString('filinq', (string)$credential['pdfRenderError']);
		self::assertArrayHasKey('proof', $credential['openbadges3Payload']);
	}//end testIssuingOnATemplateRecordsThePdfOutcomeWithoutBlocking()

	/**
	 * The template slug alone is enough to issue: a course that names its filinq
	 * template and no file path gets its certificate.
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function testACourseWithOnlyTheTemplateSlugIssues(): void {
		$this->courseExtra = ['certificateTemplate' => null, 'certificateTemplateSlug' => 'bhv-basis'];
		$this->buildHandler(tenantHasKey: true)->handle($this->completionEvent());

		self::assertCount(expectedCount: 1, haystack: $this->saved);
		self::assertSame(expected: 'credential', actual: $this->saved[0]['schema']);
	}//end testACourseWithOnlyTheTemplateSlugIssues()

	/**
	 * A course that still carries only the retired file path issues nothing
	 * once the path has left the register: the slug is the only gate.
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.2
	 *
	 * @return void
	 */
	public function testACourseWithOnlyTheRetiredPathIssuesNothing(): void {
		$this->courseExtra = ['certificateTemplate' => '/Certificaten/bhv.pdf', 'certificateTemplateSlug' => null];
		$this->buildHandler(tenantHasKey: true)->handle($this->completionEvent());

		self::assertSame(expected: [], actual: $this->saved);
	}//end testACourseWithOnlyTheRetiredPathIssuesNothing()

	/**
	 * A course that names no template (a blank slug) issues nothing.
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function testACourseWithNoTemplateIssuesNothing(): void {
		$this->courseExtra = ['certificateTemplate' => '  ', 'certificateTemplateSlug' => null];
		$this->buildHandler(tenantHasKey: true)->handle($this->completionEvent());

		self::assertSame(expected: [], actual: $this->saved);
	}//end testACourseWithNoTemplateIssuesNothing()

	/**
	 * The gate reads only the slug and ignores blank or non-string values; a
	 * course that carries only the retired path names no template.
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.2
	 *
	 * @return void
	 */
	public function testTheGateReadsOnlyTheSlug(): void {
		self::assertTrue(condition: CredentialIssuanceHandler::namesACertificateTemplate(course: ['certificateTemplateSlug' => 'vca-basis']));
		self::assertFalse(condition: CredentialIssuanceHandler::namesACertificateTemplate(course: ['certificateTemplate' => '/Certificaten/vca.pdf']));
		self::assertFalse(condition: CredentialIssuanceHandler::namesACertificateTemplate(course: []));
		self::assertFalse(condition: CredentialIssuanceHandler::namesACertificateTemplate(course: ['certificateTemplateSlug' => ' ']));
		self::assertFalse(condition: CredentialIssuanceHandler::namesACertificateTemplate(course: ['certificateTemplateSlug' => ['x']]));
	}//end testTheGateReadsOnlyTheSlug()

	/**
	 * A certificate is saved with its Europass form, signed with the same key
	 * and key id as the Open Badges payload, naming the school as issuer.
	 *
	 * @return void
	 */
	public function testACertificateIsIssuedWithASignedEuropassForm(): void {
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		$credential = $this->saved[0]['object'];
		self::assertIsArray($credential['edciPayload']);
		$edci = $credential['edciPayload'];
		self::assertSame(EdciPayloadBuilder::ELM_CONTEXT, $edci['@context'][1]);
		self::assertSame('urn:uuid:' . $this->saved[0]['uuid'], $edci['id']);
		self::assertSame(self::SCHOOL_NAME, $edci['issuer']['legalName']['en']);
		self::assertSame('00X6', $edci['issuer']['registration']['notation']);
		self::assertSame($credential['openbadges3Payload']['proof']['verificationMethod'], $edci['proof']['verificationMethod']);
		self::assertSame('BHV basisopleiding', $edci['credentialSubject']['hasClaim'][0]['title']['en']);
	}//end testACertificateIsIssuedWithASignedEuropassForm()

	/**
	 * The signature verifies against the tenant's public key, and the payload
	 * names the id the credential is saved under, so the public verify route
	 * can find it and check it.
	 *
	 * @return void
	 */
	public function testTheSignatureVerifiesAndThePayloadNamesTheSavedId(): void {
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		self::assertCount(1, $this->saved);
		$uuid = $this->saved[0]['uuid'];
		$credential = $this->saved[0]['object'];

		self::assertIsString($uuid, 'The credential is saved under the id it was signed with.');
		self::assertNotSame('', $uuid);
		self::assertSame('https://example.test/apps/learniq/api/credentials/' . $uuid . '/verify', $credential['verificationUrl']);
		self::assertSame($credential['verificationUrl'], $credential['openbadges3Payload']['id']);

		$payload = $credential['openbadges3Payload'];
		unset($payload['proof']);
		[$headerB64, $sigB64] = explode('..', (string)$credential['signature'], 2);
		$signingInput = $headerB64 . '.' . json_encode($this->sortKeysRecursive($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$padded = str_pad($sigB64, (int)ceil(strlen($sigB64) / 4) * 4, '=');
		$signature = base64_decode(strtr($padded, '-_', '+/'), true);
		self::assertIsString($signature);

		$valid = openssl_verify($signingInput, $signature, (string)$this->publicKeyPem, OPENSSL_ALGO_SHA256);
		self::assertSame(1, $valid, 'The saved signature must verify against the tenant public key.');
	}//end testTheSignatureVerifiesAndThePayloadNamesTheSavedId()

	/**
	 * `issuedBy` is the name of the tenant's School record, a declared field,
	 * and the signed payload names the same issuer.
	 *
	 * Red before the fix: the handler read `Course.issuerName`, which the Course
	 * schema does not declare, so `issuedBy` was always empty.
	 *
	 * @return void
	 */
	public function testIssuedByIsTheNameOfTheTenantsSchool(): void {
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		self::assertCount(1, $this->saved);
		$credential = $this->saved[0]['object'];
		self::assertSame(self::SCHOOL_NAME, $credential['issuedBy']);
		self::assertSame(self::SCHOOL_NAME, $credential['openbadges3Payload']['issuer']['name']);
	}//end testIssuedByIsTheNameOfTheTenantsSchool()

	/**
	 * Without a signing key for the tenant, no credential is saved at all: an
	 * unsigned credential is one the public verify route can never verify.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-no-signing-key-is-set-up
	 */
	public function testNoCredentialIsSavedWhenTheTenantHasNoSigningKey(): void {
		$handler = $this->buildHandler(tenantHasKey: false);
		$handler->handle($this->completionEvent());

		self::assertSame([], $this->saved, 'An unsigned credential must not be saved.');
	}//end testNoCredentialIsSavedWhenTheTenantHasNoSigningKey()

	/**
	 * Completing the enrolment issues the certificate with no staff action: the
	 * credential is saved as issued (the Credential lifecycle's initial state,
	 * which the handler does not override) at the moment the enrolment completed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-completing-a-course-issues-its-certificate-without-a-staff-action
	 * @spec   openspec/specs/certification/spec.md#scenario-a-learner-finishes-a-course-with-a-certificate
	 */
	public function testTheCertificateIsIssuedAtTheCompletionMoment(): void {
		$json      = (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/learniq_register.json');
		$register  = json_decode(json: $json, associative: true);
		$lifecycle = $register['components']['schemas']['Credential']['x-openregister-lifecycle'];
		self::assertSame(expected: 'issued', actual: $lifecycle['initial']);

		$this->buildHandler(tenantHasKey: true)->handle(event: $this->completionEvent());

		self::assertCount(expectedCount: 1, haystack: $this->saved);
		$credential = $this->saved[0]['object'];
		self::assertArrayNotHasKey(key: 'lifecycle', array: $credential, message: 'The state is left to the initial issued.');
		self::assertSame(expected: $this->completedAt, actual: $credential['issuedAt']);
		self::assertSame(expected: 'auto', actual: $credential['source']);
		self::assertSame(expected: 'certificate', actual: $credential['kind']);
	}//end testTheCertificateIsIssuedAtTheCompletionMoment()

	/**
	 * Without a signing key nothing is saved and the log names the missing key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-completing-a-course-issues-its-certificate-without-a-staff-action
	 */
	public function testWithoutASigningKeyTheLogNamesTheMissingKey(): void {
		$this->buildHandler(tenantHasKey: false)->handle(event: $this->completionEvent());

		self::assertSame(expected: [], actual: $this->saved);
		self::assertCount(expectedCount: 1, haystack: $this->errors);
		self::assertStringContainsString(needle: 'signing key', haystack: $this->errors[0][0]);
		self::assertSame(expected: self::TENANT, actual: $this->errors[0][1]['tenant']);
	}//end testWithoutASigningKeyTheLogNamesTheMissingKey()

	/**
	 * The credential names the learner by LearnerProfile uuid, as its schema
	 * declares, and carries the Nextcloud user id as learnerUserId. Red before
	 * the fix: the enrolment's user id was copied into learnerId, which fails
	 * the schema's format uuid for every real user.
	 *
	 * @return void
	 */
	public function testTheCredentialNamesTheProfileAndCarriesTheUserId(): void {
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		self::assertCount(1, $this->saved);
		$credential = $this->saved[0]['object'];
		self::assertSame(self::LEARNER_PROFILE, $credential['learnerId']);
		self::assertSame(self::LEARNER_UID, $credential['learnerUserId']);
		self::assertSame('urn:learniq:learner:' . self::LEARNER_PROFILE, $credential['openbadges3Payload']['credentialSubject']['id']);
		self::assertStringNotContainsString(self::LEARNER_UID, (string)json_encode($credential['openbadges3Payload']), 'The user id never enters the signed payload.');
	}//end testTheCredentialNamesTheProfileAndCarriesTheUserId()

	/**
	 * The credential is saved as the system, not under the rights of the
	 * teacher whose transition completed the enrolment. Credential `create`
	 * belongs to hr and compliance officers only; saving with RBAC made
	 * OpenRegister refuse every live issue.
	 *
	 * @return void
	 */
	public function testTheCredentialIsSavedAsTheSystemNotAsTheTeacher(): void {
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		self::assertCount(1, $this->saved);
		self::assertFalse($this->saved[0]['rbac'], 'saveObject() must run with _rbac: false');
	}//end testTheCredentialIsSavedAsTheSystemNotAsTheTeacher()

	/**
	 * A learner without a LearnerProfile in the tenant gets no credential,
	 * and the warning names the learner and the course.
	 *
	 * @return void
	 */
	public function testNoCredentialIsIssuedToALearnerWithoutAProfile(): void {
		$this->learnerHasProfile = false;
		$handler = $this->buildHandler(tenantHasKey: true);
		$handler->handle($this->completionEvent());

		self::assertSame([], $this->saved, 'No credential is saved without a profile to name.');
		self::assertCount(1, $this->warnings);
		self::assertSame(self::LEARNER_UID, $this->warnings[0][1]['learner']);
		self::assertSame('course-bhv', $this->warnings[0][1]['course']);
	}//end testNoCredentialIsIssuedToALearnerWithoutAProfile()

	/**
	 * A logger that records warnings and errors.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->warnings[] = [(string)$message, $context];
			}
		);
		$logger->method('error')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->errors[] = [(string)$message, $context];
			}
		);

		return $logger;
	}//end logger()

	/**
	 * The handler is registered for the event OpenRegister dispatches on a
	 * transition, through the app's real listener wiring.
	 *
	 * @return void
	 */
	public function testTheHandlerIsRegisteredForTheTransitionEvent(): void {
		$pairs = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$pairs): void {
				$pairs[] = $event . ' => ' . $listener;
			}
		);

		ObjectEventSubscription::reset();
		$wiring = new EventListenerWiring();
		$wiring->registerAll(context: $context);
		$wiring->bootFilteredListeners(dispatcher: $this->createMock(IEventDispatcher::class), appId: 'learniq');
		foreach (ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class) as $entry) {
			$pairs[] = ObjectTransitionedEvent::class . ' => ' . $entry['listener'];
		}

		self::assertContains(ObjectTransitionedEvent::class . ' => ' . CredentialIssuanceHandler::class, $pairs);
	}//end testTheHandlerIsRegisteredForTheTransitionEvent()

	/**
	 * The expiry of the one credential a completion saved.
	 *
	 * @return string|null
	 */
	private function issuedExpiry(): ?string {
		$this->buildHandler(tenantHasKey: true)->handle($this->completionEvent());
		self::assertCount(1, $this->saved);

		return $this->saved[0]['object']['expiresAt'];
	}//end issuedExpiry()

	/**
	 * A published rule in the tenant.
	 *
	 * @param array<string, mixed> $overrides Properties to set on it.
	 *
	 * @return array<string, mixed>
	 */
	private static function rule(array $overrides=[]): array {
		return array_merge(
			['slug' => 'BHV', 'name' => 'Bedrijfshulpverlening', 'renewalCycleMonths' => 24, 'lifecycle' => 'published', 'tenant_id' => self::TENANT],
			$overrides
		);
	}//end rule()

	/**
	 * A course bound to a rule, with no validity of its own, expires after the rule's cycle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-a-rule-says-how-often-retraining-is-due
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#scenario-a-rule-with-a-two-year-cycle
	 */
	public function testARulesRenewalCycleSetsTheExpiry(): void {
		$this->completedAt = '2026-03-01T09:00:00+01:00';
		$this->courseExtra = ['regulationSlug' => 'BHV'];
		$this->regulations = [self::rule()];

		self::assertSame('2028-03-01T09:00:00+01:00', $this->issuedExpiry());
	}//end testARulesRenewalCycleSetsTheExpiry()

	/**
	 * The course's own validity wins over the rule's cycle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-a-rule-says-how-often-retraining-is-due
	 * @spec   openspec/specs/compliance-rule-coverage/spec.md#scenario-the-courses-own-validity-wins
	 */
	public function testTheCoursesOwnValidityWins(): void {
		$this->completedAt = '2026-03-01T09:00:00+01:00';
		$this->courseExtra = ['regulationSlug' => 'BHV', 'defaultExpiresAfterDays' => 365];
		$this->regulations = [self::rule()];

		self::assertSame('2027-03-01T09:00:00+01:00', $this->issuedExpiry());
	}//end testTheCoursesOwnValidityWins()

	/**
	 * A course with neither a validity nor a rule issues a credential that does not expire.
	 *
	 * @return void
	 */
	public function testNeitherValidityNorRuleMeansNoExpiry(): void {
		$this->regulations = [self::rule()];

		self::assertNull($this->issuedExpiry());
	}//end testNeitherValidityNorRuleMeansNoExpiry()

	/**
	 * Only a published rule of the enrolment's own tenant counts.
	 *
	 * @return void
	 */
	public function testADraftRuleOrAnotherTenantsRuleSetsNoExpiry(): void {
		$this->courseExtra = ['regulationSlug' => 'BHV'];
		$this->regulations = [self::rule(['lifecycle' => 'draft']), self::rule(['tenant_id' => 'tenant-other'])];

		self::assertNull($this->issuedExpiry());
	}//end testADraftRuleOrAnotherTenantsRuleSetsNoExpiry()

	/**
	 * A rule whose cycle is zero months is no cycle: the credential does not expire.
	 *
	 * @return void
	 */
	public function testARuleWithAZeroMonthCycleSetsNoExpiry(): void {
		$this->completedAt = '2026-03-01T09:00:00+01:00';
		$this->courseExtra = ['regulationSlug' => 'BHV'];
		$this->regulations = [self::rule(['renewalCycleMonths' => 0])];

		self::assertNull($this->issuedExpiry());
	}//end testARuleWithAZeroMonthCycleSetsNoExpiry()

	/**
	 * A course naming no rule never looks one up, even when a rule with an empty slug exists.
	 *
	 * @return void
	 */
	public function testACourseNamingNoRuleLooksUpNone(): void {
		$this->completedAt = '2026-03-01T09:00:00+01:00';
		$this->courseExtra = ['regulationSlug' => ''];
		$this->regulations = [self::rule(['slug' => ''])];

		self::assertNull($this->issuedExpiry());
	}//end testACourseNamingNoRuleLooksUpNone()

	/**
	 * A rule that leaves its cycle unset renews yearly, as the schema defaults it.
	 *
	 * @return void
	 */
	public function testARuleWithoutACycleRenewsYearly(): void {
		$this->completedAt = '2026-03-01T09:00:00+01:00';
		$this->courseExtra = ['regulationSlug' => 'BHV'];
		$rule = self::rule();
		unset($rule['renewalCycleMonths']);
		$this->regulations = [$rule];

		self::assertSame('2027-03-01T09:00:00+01:00', $this->issuedExpiry());
	}//end testARuleWithoutACycleRenewsYearly()

	/**
	 * A completion on the 31st expires on the last day of a shorter month, not in the month after.
	 *
	 * @return void
	 */
	public function testACycleEndingInAShorterMonthKeepsToItsLastDay(): void {
		$this->completedAt = '2026-01-31T09:00:00+01:00';
		$this->courseExtra = ['regulationSlug' => 'BHV'];
		$this->regulations = [self::rule(['renewalCycleMonths' => 1])];

		self::assertSame('2026-02-28T09:00:00+01:00', $this->issuedExpiry());
	}//end testACycleEndingInAShorterMonthKeepsToItsLastDay()

	/**
	 * A migrated certificate moving through its own lifecycle (here: it
	 * expires) is not an enrolment completion: nothing is signed or saved
	 * (credentials-migrate-with-validity task 2.3).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-a-migrated-certificate-keeps-its-dates-and-is-not-signed-as-learniqs-own
	 */
	public function testAMigratedCertificatesTransitionIssuesNothing(): void {
		$migrated = OrEntityFactory::make(
			[
				'id' => 'cred-migrated-1',
				'courseId' => 'course-bhv',
				'learnerId' => self::LEARNER_UID,
				'tenant_id' => self::TENANT,
				'source' => 'migrated',
				'legacyNumber' => 'VCA-2023-0112',
				'lifecycle' => 'expired',
			],
			'credential',
			'learniq'
		);
		$event = new ObjectTransitionedEvent(object: $migrated, move: new TransitionMove(action: 'expire', from: 'issued', to: 'expired'), scope: new RegisterSchemaRef(register: 'learniq', schema: 'credential'), actor: new TransitionActor(userId: 'system'));

		$this->buildHandler(tenantHasKey: true)->handle($event);

		self::assertSame([], $this->saved);
	}//end testAMigratedCertificatesTransitionIssuesNothing()

	/**
	 * Another event, an unknown course, or an enrolment that already has its
	 * automatic credential issues nothing.
	 *
	 * @return void
	 */
	public function testNothingIsIssuedTwiceOrForAnUnknownCourseOrAnotherEvent(): void {
		$handler = $this->buildHandler(tenantHasKey: true);

		$handler->handle(new \OCP\EventDispatcher\Event());
		$handler->handle($this->completionEvent(overrides: ['courseId' => 'course-gone']));
		$this->alreadyIssued = true;
		$handler->handle($this->completionEvent());

		self::assertSame([], $this->saved);
	}//end testNothingIsIssuedTwiceOrForAnUnknownCourseOrAnotherEvent()

	/**
	 * A tenant without a School issues with an empty issuer name; an enrolment
	 * without an id skips the duplicate check and still issues.
	 *
	 * @return void
	 */
	public function testATenantWithoutASchoolIssuesWithoutAnIssuerName(): void {
		$this->tenantHasSchool = false;
		$handler = $this->buildHandler(tenantHasKey: true);

		$handler->handle($this->completionEvent(overrides: ['id' => null]));

		self::assertCount(1, $this->saved);
		self::assertSame('', $this->saved[0]['object']['issuedBy'] ?? '');
	}//end testATenantWithoutASchoolIssuesWithoutAnIssuerName()

	/**
	 * The real event OpenRegister dispatches when an enrolment completes.
	 *
	 * @param array<string, mixed> $overrides Enrolment fields to change.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function completionEvent(array $overrides=[]): ObjectTransitionedEvent {
		$enrolment = OrEntityFactory::make(
			array_merge(
				[
					'id' => 'enrol-0001',
					'courseId' => 'course-bhv',
					'learnerId' => self::LEARNER_UID,
					'tenant_id' => self::TENANT,
					'completedAt' => $this->completedAt,
					'lifecycle' => 'completed',
				],
				$overrides
			),
			'enrolment',
			'learniq'
		);

		return new ObjectTransitionedEvent(object: $enrolment, move: new TransitionMove(action: 'complete', from: 'active', to: 'completed'), scope: new RegisterSchemaRef(register: 'learniq', schema: 'enrolment'), actor: new TransitionActor(userId: 'teacher-1'));
	}//end completionEvent()

	/**
	 * Build the handler with whatever collaborators its constructor declares:
	 * the ObjectService double, the REAL signing service over a real key, and a
	 * logger stub.
	 *
	 * @param bool $tenantHasKey Whether the tenant has a signing keypair.
	 *
	 * @return CredentialIssuanceHandler
	 */
	private function buildHandler(bool $tenantHasKey): CredentialIssuanceHandler {
		$class = new ReflectionClass(CredentialIssuanceHandler::class);
		$arguments = [];
		foreach (($class->getConstructor()?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			self::assertInstanceOf(ReflectionNamedType::class, $type);
			$arguments[$parameter->getName()] = match (ContractImplementations::concrete($type->getName())) {
				ObjectService::class => $this->objectService(),
				CredentialSigningService::class => $this->signingService(tenantHasKey: $tenantHasKey),
				EuropassIssuer::class => new EuropassIssuer(
					objects: $this->objectService(),
					builder: new EdciPayloadBuilder(),
					signer: $this->signingService(tenantHasKey: $tenantHasKey),
					config: $this->createStub(IAppConfig::class)
				),
				LoggerInterface::class => $this->logger(),
				LearnerRefResolver::class => new LearnerRefResolver(objectService: $this->objectService()),
				// The real render service on an instance without filinq: every render is unavailable.
				CertificatePdfDelegationService::class => new CertificatePdfDelegationService(
					$this->createStub(IClientService::class),
					$this->createStub(IURLGenerator::class),
					$this->createStub(IAppConfig::class),
					$this->createStub(IAppManager::class),
					$this->logger(),
					$this->createStub(ReadableCopiesInterface::class)
				),
				ListenerSchemaResolver::class => TransitionScope::resolver(),
				default => $this->createStub($type->getName()),
			};
		}

		return $class->newInstanceArgs($arguments);
	}//end buildHandler()

	/**
	 * An ObjectService double that answers with OpenRegister's real method names:
	 * the course, no earlier credential, the tenant's school, and a capture of
	 * every save.
	 *
	 * @return ObjectService
	 */
	private function objectService(): ObjectService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (mixed $id): ?ObjectEntity {
				if ($id !== 'course-bhv') {
					return null;
				}

				return OrEntityFactory::make(
					array_merge(
						[
							'id' => 'course-bhv',
							'code' => 'BHV-BASIS',
							'name' => 'BHV basisopleiding',
							'certificateTemplateSlug' => 'bhv-basis',
							'tenant_id' => self::TENANT,
						],
						$this->courseExtra
					),
					'course'
				);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config): array {
				$filters = ($config['filters'] ?? []);
				if ($this->learnerHasProfile === true
					&& ($filters['schema'] ?? null) === 'learner-profile'
					&& ($filters['ncUserId'] ?? null) === self::LEARNER_UID
					&& ($filters['tenant_id'] ?? null) === self::TENANT
				) {
					return [OrEntityFactory::make(['id' => self::LEARNER_PROFILE, 'ncUserId' => self::LEARNER_UID, 'tenant_id' => self::TENANT], 'learner-profile')];
				}

				if (($filters['schema'] ?? null) === 'regulation') {
					$rows = [];
					foreach ($this->regulations as $index => $rule) {
						if (($rule['slug'] ?? null) === ($filters['slug'] ?? null) && ($rule['tenant_id'] ?? null) === ($filters['tenant_id'] ?? null)) {
							$rows[] = OrEntityFactory::make(array_merge(['id' => 'regulation-' . $index], $rule), 'regulation');
						}
					}

					return $rows;
				}

				// Only an automatically issued credential of the enrolment counts.
				if ($this->alreadyIssued === true && ($filters['schema'] ?? null) === 'credential' && ($filters['source'] ?? null) === 'auto') {
					return [OrEntityFactory::make(['id' => 'cred-earlier', 'enrolmentId' => ($filters['enrolmentId'] ?? null)], 'credential')];
				}

				if ($this->tenantHasSchool === true && ($filters['schema'] ?? null) === 'school' && ($filters['tenant_id'] ?? null) === self::TENANT) {
					return [
						OrEntityFactory::make(
							['id' => 'school-1', 'name' => self::SCHOOL_NAME, 'brin' => '00X6', 'tenant_id' => self::TENANT],
							'school'
						),
					];
				}

				return [];
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$data = $object;
				if ($object instanceof ObjectEntity) {
					$data = (array)$object->getObject();
				}

				$this->saved[] = ['object' => $data, 'schema' => $schema, 'uuid' => $uuid, 'rbac' => $_rbac];
				return OrEntityFactory::make($data, (string)$schema, 'learniq', $uuid);
			}
		);

		return $objectService;
	}//end objectService()

	/**
	 * The real signing service over a real tenant keypair.
	 *
	 * @param bool $tenantHasKey Whether the tenant has a signing keypair.
	 *
	 * @return CredentialSigningService
	 */
	private function signingService(bool $tenantHasKey): CredentialSigningService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use ($tenantHasKey): string {
				if ($tenantHasKey === false || in_array($key, [SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PRIVATE, tenantId: self::TENANT), SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PUBLIC, tenantId: self::TENANT)], true) === false) {
					return $default;
				}

				if (str_contains($key, '.private.') === true) {
					return 'encrypted-private-key';
				}

				if (str_contains($key, '.public.') === true) {
					return $this->publicKeyPem;
				}

				return $default;
			}
		);

		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->willReturn($this->privateKeyPem);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $parameters = []): string => 'https://example.test/apps/learniq/api/credentials/' . ($parameters['id'] ?? '') . '/verify'
		);

		return new CredentialSigningService($appConfig, $crypto, $urlGenerator);
	}//end signingService()

	/**
	 * The Credential schema's `required` list, read from the register file.
	 *
	 * @return list<string>
	 */
	private function credentialRequiredProperties(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$required = ($register['components']['schemas']['Credential']['required'] ?? []);
		self::assertNotSame([], $required, 'The Credential schema declares no required properties; the register was not read.');

		return array_values($required);
	}//end credentialRequiredProperties()

	/**
	 * Sort keys recursively (RFC 8785 JCS), as the signer does.
	 *
	 * @param array<mixed> $data The payload.
	 *
	 * @return array<mixed>
	 */
	private function sortKeysRecursive(array $data): array {
		$isObject = count(array_filter(array_keys($data), 'is_string')) > 0;
		if ($isObject === true) {
			ksort($data, SORT_STRING);
		}

		foreach ($data as $key => $value) {
			if (is_array($value) === true) {
				$data[$key] = $this->sortKeysRecursive($value);
			}
		}

		return $data;
	}//end sortKeysRecursive()

	/**
	 * Completing a course bound to no rule saves a certificate that names no
	 * rule and takes no rule's cycle, so no rule's coverage changes: the
	 * coverage reads credentials by `regulationSlug`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#scenario-an-unbound-course-does-not-count
	 */
	public function testAnUnboundCourseCountsForNoRule(): void {
		$this->regulations = [self::rule()];

		self::assertNull($this->issuedExpiry());
		self::assertNull($this->saved[0]['object']['regulationSlug']);
	}//end testAnUnboundCourseCountsForNoRule()
}//end class
