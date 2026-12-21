<?php

/**
 * Learniq Credential Renewal Listener
 *
 * Listens for OpenRegister's ObjectTransitionedEvent and, when a Credential
 * transitions to `expired` (via its `expire` transition), creates a new
 * Enrolment for the same learner/course the expiring credential attests
 * (`source: credential-renewal`, `mandatory: true`), then writes the new
 * Enrolment's id back onto `Credential.renewalEnrolmentId`.
 *
 * Credential.renewalEnrolmentId previously named a write path ("Written back
 * by OR batch") that did not exist anywhere in this codebase — the four
 * expiry-adjacent notifications (issuedToLearner/expiringSoon/expired/revoked)
 * were all real, only this side effect was missing.
 *
 * ADR-031 legitimate exception: cross-object create+link bridge — a
 * Credential expiring must create a new Enrolment. This cannot be expressed
 * as schema metadata declarations. Same category as ExemptionGrantHandler's
 * ExemptionCase-granted -> GradeEntry bridge.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec openspec/specs/certification/spec.md#requirement-auto-enrol-on-renewal-or-content-version-change
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\CredentialLearnerInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Bridges Credential.expire -> renewal Enrolment create + link-back.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/certification/spec.md#requirement-auto-enrol-on-renewal-or-content-version-change
 */
class CredentialRenewalListener implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const CREDENTIAL_SCHEMA = 'credential';
	private const ENROLMENT_SCHEMA = 'enrolment';
	private const ACTION_EXPIRE = 'expire';
	private const ENROLMENT_SOURCE = 'credential-renewal';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param LoggerInterface $logger PSR logger.
	 * @param CredentialLearnerInterface $learners The credential's learner as a Nextcloud user id.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly CredentialLearnerInterface $learners,
		private readonly ListenerSchemaResolverInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-auto-enrol-on-credential-expiry
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER
			|| $this->schemas->eventSchema(event: $event) !== self::CREDENTIAL_SCHEMA
			|| $event->getAction() !== self::ACTION_EXPIRE
		) {
			return;
		}

		$this->createRenewalEnrolment(credential: $event->getObject()->jsonSerialize());

	}//end handle()

	/**
	 * Create the renewal Enrolment and link it back onto the Credential.
	 *
	 * @param array<string,mixed> $credential The Credential data after the `expire` transition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-auto-enrol-on-credential-expiry
	 */
	private function createRenewalEnrolment(array $credential): void {
		$credentialId = (string)($credential['id'] ?? ($credential['uuid'] ?? ''));
		$learnerId = (string)($credential['learnerId'] ?? '');
		$courseId = (string)($credential['courseId'] ?? '');
		$tenantId = (string)($credential['tenant_id'] ?? '');

		if ($learnerId === '' || $courseId === '' || $tenantId === '') {
			$this->logger->warning(
				'[CredentialRenewalListener] Credential {id} missing learnerId/courseId/tenant_id — skipping renewal.',
				['id' => $credentialId]
			);
			return;
		}

		// Credential.learnerId is the LearnerProfile uuid; Enrolment.learnerId
		// is the Nextcloud user id, and the uuid goes to Enrolment.learnerRef.
		$userId = $this->learners->userIdOf(credential: $credential);
		if ($userId === null) {
			$this->logger->warning(
				'[CredentialRenewalListener] Credential {id}: learner {learner} has no Nextcloud user — skipping renewal.',
				['id' => $credentialId, 'learner' => $learnerId, 'course' => $courseId]
			);
			return;
		}

		$this->saveRenewalEnrolment(credential: $credential, userId: $userId);

	}//end createRenewalEnrolment()

	/**
	 * Save the renewal Enrolment for a learner with a Nextcloud user and link
	 * it back onto the Credential.
	 *
	 * @param array<string,mixed> $credential The Credential data after the `expire` transition.
	 * @param string              $userId     The learner's Nextcloud user id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-auto-enrol-on-credential-expiry
	 */
	private function saveRenewalEnrolment(array $credential, string $userId): void {
		$credentialId = (string)($credential['id'] ?? ($credential['uuid'] ?? ''));
		$enrolmentTarget = new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::ENROLMENT_SCHEMA);
		$enrolment = $this->renewalEnrolment(credential: $credential, userId: $userId);
		$saved = $this->objectService->saveObject(object: $enrolment, options: new ObjectSaveOptions(target: $enrolmentTarget));

		$savedData = $saved->jsonSerialize();
		$enrolmentId = $savedData['id'] ?? ($savedData['uuid'] ?? null);
		if ($enrolmentId === null) {
			$message = '[CredentialRenewalListener] Credential {id} — created renewal Enrolment has no id; not linking.';
			$this->logger->warning($message, ['id' => $credentialId]);
			return;
		}

		$credentialTarget = new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::CREDENTIAL_SCHEMA);
		$linked = array_merge($credential, ['renewalEnrolmentId' => $enrolmentId]);
		$this->objectService->saveObject(object: $linked, options: new ObjectSaveOptions(target: $credentialTarget));

		$logContext = ['id' => $credentialId, 'enrolmentId' => $enrolmentId];
		$this->logger->info('[CredentialRenewalListener] Credential {id} expired — created renewal Enrolment {enrolmentId}.', $logContext);

	}//end saveRenewalEnrolment()

	/**
	 * The mandatory renewal Enrolment of an expired Credential, referring to the learner profile when it names one.
	 *
	 * @param array<string,mixed> $credential The Credential data after the `expire` transition.
	 * @param string              $userId     The learner's Nextcloud user id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-auto-enrol-on-credential-expiry
	 */
	private function renewalEnrolment(array $credential, string $userId): array {
		$enrolment = [
			'learnerId' => $userId,
			'courseId' => (string)($credential['courseId'] ?? ''),
			'source' => self::ENROLMENT_SOURCE,
			'mandatory' => true,
			'regulationSlug' => $credential['regulationSlug'] ?? null,
			'tenant_id' => (string)($credential['tenant_id'] ?? ''),
		];
		$learnerId = (string)($credential['learnerId'] ?? '');
		if ($this->learners->isUuid(value: $learnerId) === true) {
			$enrolment['learnerRef'] = $learnerId;
		}

		return $enrolment;
	}//end renewalEnrolment()
}//end class
