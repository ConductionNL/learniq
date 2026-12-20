<?php

/**
 * Learniq Credential Issuance Handler
 *
 * Listens for OpenRegister's ObjectTransitionedEvent on the Enrolment schema.
 * When the transition is `active → completed` and the associated Course names a
 * certificate template (`certificateTemplateSlug`), this handler calls CredentialSigningService
 * to build and sign an OB3 payload, then writes the signed Credential via OR.
 * OR sets `lifecycle` to the schema's initial `issued`, and the created object
 * triggers the declared `issuedToLearner` notification.
 *
 * The signing happens here, before the save, because OpenRegister runs
 * lifecycle guards and actions on updates only: nothing signs a credential on
 * create otherwise, and the schema requires the signed fields (learniq#182).
 *
 * Legitimate PHP per ADR-031: "Lifecycle handler — event-to-object-write bridge
 * that cannot be expressed as a schema declaration." Single responsibility:
 * translate the Enrolment transition event into a Credential save. All subsequent
 * state management (expiry detection, notifications, lifecycle transitions) is
 * declared in the Credential schema in learniq_register.json.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\CertificatePdfDelegationServiceInterface;
use OCA\Learniq\Kernel\Contracts\CredentialSigningServiceInterface;
use OCA\Learniq\Kernel\Contracts\EuropassIssuerInterface;
use OCA\Learniq\Kernel\Contracts\LearnerRefResolverInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Bridges the OpenRegister Enrolment.completed transition to Credential issuance.
 *
 * @implements IEventListener<Event>
 */
class CredentialIssuanceHandler implements IEventListener {
	private const ENROLMENT_SCHEMA = 'enrolment';
	private const LEARNIQ_REGISTER = 'learniq';
	private const COMPLETED_STATE = 'completed';

	/**
	 * The renewal cycle a rule has when it sets none, as the Regulation schema defaults it.
	 */
	private const DEFAULT_RENEWAL_CYCLE_MONTHS = 12;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads Course and School, writes Credential via OpenRegister.
	 * @param CredentialSigningServiceInterface $signingService Signs the credential before it is saved.
	 * @param LoggerInterface $logger Records a credential that could not be signed.
	 * @param EuropassIssuerInterface $europass Adds the signed Europass form.
	 * @param LearnerRefResolverInterface $profiles Finds the learner's LearnerProfile in the enrolment's tenant.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 * @param CertificatePdfDelegationServiceInterface $certificatePdf Prints the signed certificate on the course's template, fail soft.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly CredentialSigningServiceInterface $signingService,
		private readonly LoggerInterface $logger,
		private readonly EuropassIssuerInterface $europass,
		private readonly LearnerRefResolverInterface $profiles,
		private readonly ListenerSchemaResolverInterface $schemas,
		private readonly CertificatePdfDelegationServiceInterface $certificatePdf,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * Only acts on Enrolment objects transitioning to `completed` within the
	 * learniq register. When the related Course names a certificate template
	 * (`certificateTemplateSlug`),
	 * signs a Credential and creates it via OR. A credential that cannot be
	 * signed is not saved: the public verify route could never verify it.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.1
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectTransitionedEvent === false) {
			return;
		}

		// Only handle Enrolment transitions within the learniq register.
		if ($this->isEnrolmentCompletion(event: $event) === false) {
			return;
		}

		$enrolment = $event->getObject()->jsonSerialize();
		$courseId = $enrolment['courseId'] ?? null;
		$learnerId = $enrolment['learnerId'] ?? '';
		$tenantId = $enrolment['tenant_id'] ?? '';
		$completedAt = $enrolment['completedAt'] ?? (new DateTimeImmutable())->format(\DATE_ATOM);

		if ($courseId === null || $learnerId === '' || $tenantId === '') {
			return;
		}

		// Read the Course to check for a certificate template.
		$courseObj = $this->objectService->find(
			id: $courseId,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: 'course')
		);

		if ($courseObj === null) {
			return;
		}

		$course = $courseObj->jsonSerialize();

		if (self::namesACertificateTemplate(course: $course) === false) {
			// No certificate template — do not issue (REQ-CE-001-B).
			return;
		}

		$enrolmentId = $enrolment['id'] ?? ($enrolment['uuid'] ?? null);

		// #181: idempotency guard — an admin re-save or an event replay must not
		// issue a duplicate credential.
		if ($this->credentialAlreadyIssued(enrolmentId: $enrolmentId) === true) {
			return;
		}

		$this->issue(enrolment: $enrolment, course: $course, enrolmentId: $enrolmentId, completedAt: (string)$completedAt);
	}//end handle()

	/**
	 * Whether a course names the template its certificates are issued on.
	 *
	 * The filinq template slug (`certificateTemplateSlug`) is the gate. The
	 * retired `certificateTemplate` file path left the register one release
	 * after the slug arrived (coordinator decision 29 Nov 2026, option (a));
	 * a course that still carries only that path issues nothing, and the
	 * LogCoursesWithOnlyTemplatePath repair step names it.
	 *
	 * @param array<string, mixed> $course The course.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.2
	 */
	public static function namesACertificateTemplate(array $course): bool {
		$value = ($course['certificateTemplateSlug'] ?? null);

		return is_string($value) === true && trim($value) !== '';
	}//end namesACertificateTemplate()

	/**
	 * Issue the credential for a completed enrolment to the learner's profile.
	 *
	 * Enrolment.learnerId is the Nextcloud user id; Credential.learnerId is the
	 * LearnerProfile uuid (format uuid, $ref LearnerProfile), found in the
	 * enrolment's tenant. The user id travels along as learnerUserId, which
	 * the register's read rule matches on. A learner without a profile gets
	 * no credential and a warning naming the learner and the course.
	 *
	 * @param array<string, mixed> $enrolment   The completed enrolment.
	 * @param array<string, mixed> $course      The course being certified.
	 * @param mixed                $enrolmentId The enrolment id, when it has one.
	 * @param string               $completedAt When the enrolment completed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-3
	 */
	private function issue(array $enrolment, array $course, mixed $enrolmentId, string $completedAt): void {
		$learnerId = (string)$enrolment['learnerId'];
		$courseId = $enrolment['courseId'];
		$tenantId = (string)$enrolment['tenant_id'];

		$profileId = $this->profiles->resolveInTenant(learnerId: $learnerId, tenantId: $tenantId);
		if ($profileId === null) {
			$this->logger->warning(
				'Learniq: no credential issued to learner {learner} for course {course}: '
				. 'the learner has no LearnerProfile in tenant {tenant}.',
				['learner' => $learnerId, 'course' => $courseId, 'enrolment' => $enrolmentId, 'tenant' => $tenantId]
			);
			return;
		}

		$expiresAt = $this->resolveExpiresAt(course: $course, completedAt: $completedAt, tenantId: $tenantId);

		$this->saveSignedCredential(
			course: $course,
			credential: [
				'learnerId' => $profileId,
				'learnerUserId' => $learnerId,
				'courseId' => $courseId,
				'enrolmentId' => $enrolmentId,
				'kind' => 'certificate',
				'issuedAt' => $completedAt,
				'expiresAt' => $expiresAt,
				'issuedBy' => $this->resolveIssuerName(tenantId: $tenantId),
				'source' => 'auto',
				'regulationSlug' => $course['regulationSlug'] ?? null,
				'tenant_id' => $tenantId,
			]
		);
	}//end issue()

	/**
	 * Sign a credential and save it under the uuid the signature covers.
	 *
	 * Signs before the save: OR runs no lifecycle guard or action on a create
	 * (learniq#182), and `signature`, `openbadges3Payload` and `issuerDid` are
	 * required. `lifecycle` is left to OR's declared initial `issued`. A
	 * credential that cannot be signed is logged and not saved.
	 *
	 * The PDF is asked for after signing and before the save, on the course's
	 * `certificateTemplateSlug`; a render that fails is recorded on the
	 * credential and never stops the issue.
	 *
	 * @param array<string, mixed> $course     The course being certified.
	 * @param array<string, mixed> $credential The unsigned credential fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-issuing-a-certificate-renders-its-pdf-fail-soft
	 */
	private function saveSignedCredential(array $course, array $credential): void {
		$signed = $this->signingService->sign(credential: $credential);

		if ($signed === null) {
			$this->logger->error(
				'Learniq: no credential issued for enrolment {enrolment}: it could not be signed. '
				. 'Generate the credential signing key for tenant {tenant} in the Learniq admin settings.',
				['enrolment' => $credential['enrolmentId'], 'tenant' => $credential['tenant_id']]
			);
			return;
		}

		// The Europass form (credentials-europass-edci-export), signed with the
		// same key, for a certificate, diploma or microcredential.
		$signed = $this->europass->withEuropass(credential: $signed);
		$signed = $this->certificatePdf->render(credential: $signed, course: $course);
		$credentialId = (string)$signed['id'];
		unset($signed['id']);

		// Issuance is the system's act, not the act of the teacher whose
		// transition completed the enrolment: Credential `create` is granted to
		// hr and compliance officers only, so saving under the caller's rights
		// refused every live issue (NotAuthorizedException, 2026-09-30).
		$this->objectService->saveObject(
			object: $signed,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: 'credential'),
				uuid: $credentialId
			),
			_rbac: false
		);
	}//end saveSignedCredential()

	/**
	 * The issuing organisation's display name: the tenant's School `name`.
	 *
	 * Every segment's organisation is a School record (the company and training
	 * example sets included). The Course schema declares no issuer field, so the
	 * former read of `Course.issuerName` always gave an empty `issuedBy`.
	 *
	 * @param string $tenantId The tenant the credential is issued in.
	 *
	 * @return string The School name, or '' when the tenant has no School record.
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-an-issued-certificate-carries-a-signed-europass-form
	 */
	private function resolveIssuerName(string $tenantId): string {
		$schools = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => 'school',
					'tenant_id' => $tenantId,
				],
				'limit' => 1,
			]
		);

		if (empty($schools) === true) {
			return '';
		}

		$school = $schools[0];
		if (is_array($school) === false) {
			$school = $school->jsonSerialize();
		}

		return (string)($school['name'] ?? '');
	}//end resolveIssuerName()

	/**
	 * Whether this transition is a learniq Enrolment entering `completed`.
	 *
	 * @param ObjectTransitionedEvent $event The transition event.
	 *
	 * @return bool True when this handler should act on it.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-11
	 */
	private function isEnrolmentCompletion(ObjectTransitionedEvent $event): bool {
		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return false;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::ENROLMENT_SCHEMA) {
			return false;
		}

		return ($event->getTo() === self::COMPLETED_STATE);
	}//end isEnrolmentCompletion()

	/**
	 * Whether an auto-issued Credential already exists for this enrolment.
	 *
	 * #181: without this, an admin re-save or a replayed event mints a second
	 * certificate for the same completion. An enrolment with no id cannot be
	 * checked, so it is allowed through rather than blocked.
	 *
	 * @param mixed $enrolmentId The Enrolment id, when it has one.
	 *
	 * @return bool True when a credential has already been issued.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-11
	 */
	private function credentialAlreadyIssued(mixed $enrolmentId): bool {
		if ($enrolmentId === null) {
			return false;
		}

		$existing = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => 'credential',
					'enrolmentId' => $enrolmentId,
					'source' => 'auto',
				],
				'limit' => 1,
			]
		);

		return (empty($existing) === false);
	}//end credentialAlreadyIssued()

	/**
	 * Calculate the credential's expiry: the course's own validity, else the
	 * renewal cycle of the rule the course is bound to.
	 *
	 * A course's own validity wins. A course without one that names a rule in
	 * `regulationSlug` expires after that rule's `renewalCycleMonths` (12 when
	 * the rule leaves it unset), counted from completion, provided the rule is
	 * published in the enrolment's tenant. Anything else expires never.
	 *
	 * @param array<string,mixed> $course      The Course being certified.
	 * @param string              $completedAt When the enrolment completed.
	 * @param string              $tenantId    The enrolment's tenant, where the rule is read.
	 *
	 * @return string|null The expiry timestamp, or null when neither sets a validity.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-11
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-a-rule-says-how-often-retraining-is-due
	 */
	private function resolveExpiresAt(array $course, string $completedAt, string $tenantId): ?string {
		if (empty($course['defaultExpiresAfterDays']) === false) {
			return (new DateTimeImmutable($completedAt))
				->modify('+' . (int)$course['defaultExpiresAfterDays'] . ' days')
				->format(\DATE_ATOM);
		}

		$months = $this->renewalCycleMonths(slug: (string)($course['regulationSlug'] ?? ''), tenantId: $tenantId);
		if ($months === null) {
			return null;
		}

		return self::addMonths(from: new DateTimeImmutable($completedAt), months: $months)->format(\DATE_ATOM);
	}//end resolveExpiresAt()

	/**
	 * The renewal cycle of the published rule with this slug in the tenant, or null.
	 *
	 * Read as the system: the teacher completing the enrolment need not be
	 * able to read the rule for its cycle to apply. Scoped to the tenant, so
	 * another tenant's rule with the same slug never counts.
	 *
	 * @param string $slug     The rule's slug, '' when the course names none.
	 * @param string $tenantId The tenant.
	 *
	 * @return int|null The cycle in months, or null when no published rule applies.
	 *
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-a-rule-says-how-often-retraining-is-due
	 */
	private function renewalCycleMonths(string $slug, string $tenantId): ?int {
		foreach ($this->rulesNamed(slug: $slug, tenantId: $tenantId) as $rule) {
			$months = self::monthsOf(rule: $rule, slug: $slug);
			if ($months !== null) {
				return $months;
			}
		}

		return null;
	}//end renewalCycleMonths()

	/**
	 * The tenant's rules carrying the slug, read as the system.
	 *
	 * @param string $slug     The rule's slug.
	 * @param string $tenantId The tenant.
	 *
	 * @return iterable<mixed> The rows found, none when the slug or the tenant is empty.
	 */
	private function rulesNamed(string $slug, string $tenantId): iterable {
		if ($slug === '' || $tenantId === '') {
			return [];
		}

		return $this->objectService->findAll(config: self::ruleQuery(slug: $slug, tenantId: $tenantId), _rbac: false);
	}//end rulesNamed()

	/**
	 * The register query for the tenant's rules carrying the slug.
	 *
	 * @param string $slug     The rule's slug.
	 * @param string $tenantId The tenant.
	 *
	 * @return array{filters: array<string,string>}
	 */
	private static function ruleQuery(string $slug, string $tenantId): array {
		return [
			'filters' => [
				'register' => self::LEARNIQ_REGISTER,
				'schema' => 'regulation',
				'slug' => $slug,
				'tenant_id' => $tenantId,
			],
		];
	}//end ruleQuery()

	/**
	 * A rule row as an array, or null when it is neither an array nor serialisable.
	 *
	 * @param mixed $rule A row from the register.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function dataOf(mixed $rule): ?array {
		if (is_object($rule) === true && method_exists($rule, 'jsonSerialize') === true) {
			$rule = $rule->jsonSerialize();
		}

		if (is_array($rule) === true) {
			return $rule;
		}

		return null;
	}//end dataOf()

	/**
	 * The renewal cycle of a published rule with the slug, or null when the row is not one.
	 *
	 * @param mixed  $rule A row from the register.
	 * @param string $slug The rule's slug.
	 *
	 * @return int|null The cycle in months.
	 */
	private static function monthsOf(mixed $rule, string $slug): ?int {
		$data = self::publishedData(rule: $rule, slug: $slug);
		if ($data === null) {
			return null;
		}

		$months = (int)($data['renewalCycleMonths'] ?? self::DEFAULT_RENEWAL_CYCLE_MONTHS);
		if ($months > 0) {
			return $months;
		}

		return null;
	}//end monthsOf()

	/**
	 * The row of a published rule with the slug, or null for any other row.
	 *
	 * @param mixed  $rule A row from the register.
	 * @param string $slug The rule's slug.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function publishedData(mixed $rule, string $slug): ?array {
		$data = self::dataOf(rule: $rule);
		if ($data === null || ($data['slug'] ?? null) !== $slug) {
			return null;
		}

		if (($data['lifecycle'] ?? '') !== 'published') {
			return null;
		}

		return $data;
	}//end publishedData()

	/**
	 * A moment some whole months later, kept on the last day of a shorter month.
	 *
	 * `modify('+1 month')` runs 31 January into March; a certificate earned on
	 * the 31st expires on the last day of the target month instead.
	 *
	 * @param DateTimeImmutable $from   The start.
	 * @param int               $months The number of months.
	 *
	 * @return DateTimeImmutable The moment.
	 */
	private static function addMonths(DateTimeImmutable $from, int $months): DateTimeImmutable {
		$first = $from->modify('first day of this month')->modify('+' . $months . ' months');
		$day = min((int)$from->format('j'), (int)$first->format('t'));

		return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), $day);
	}//end addMonths()
}//end class
