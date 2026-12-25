<?php

/**
 * Learniq Course Evaluation Response Submitted Handler
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Listens for OpenRegister's ObjectTransitionedEvent, filtered to the
 * CourseEvaluationResponse schema's `submit` transition. Re-resolves the
 * SAME session-caller identity CourseEvaluationEligibilityGuard used
 * (IUserSession — never read from the event payload, because it was never
 * written there) and flips that learner's own EvaluationInvitation to
 * hasResponded:true / respondedAt:now.
 *
 * This is the second half of design.md Decision 2's "crux mechanism": the
 * identity is used transiently, at request time, exactly twice (once by the
 * guard to authorise, once here to flip the invitation) and is never
 * persisted onto CourseEvaluationResponse or into EvaluationInvitation in a
 * form that points back to a specific response — this handler writes ONLY
 * hasResponded/respondedAt onto the invitation, never a field referencing
 * the submitted response's identity or content.
 *
 * ADR-031 legitimate exception: "Lifecycle handler — event-to-object-write
 * bridge that cannot be expressed as a schema declaration." Mirrors
 * GradeRollupHandler's find-and-update shape.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-evaluation/spec.md#requirement-a-successful-submission-flips-the-invitation-without-linking-to-the-response
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Bridges CourseEvaluationResponse `submit` → the caller's own EvaluationInvitation flip.
 *
 * @implements IEventListener<Event>
 */
class CourseEvaluationResponseSubmittedHandler implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const COURSE_EVALUATION_RESPONSE_SCHEMA = 'course-evaluation-response';
	private const EVALUATION_INVITATION_SCHEMA = 'evaluation-invitation';

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Current NC user session (server-resolved caller identity).
	 * @param ObjectService $objectService OpenRegister object access.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-a-successful-submission-flips-the-invitation-without-linking-to-the-response
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->isResponseSubmission(event: $event) === false) {
			return;
		}

		$invitation = $this->invitationFor(event: $event);
		if ($invitation === null) {
			return;
		}

		// Only hasResponded/respondedAt change — no field referencing the
		// response's identity or content is ever added. Written as the system
		// (live pass D12): the learner reads their own invitation but holds no
		// update right on it, and must not, or they could set hasResponded
		// back to false and answer again. The invitation was found with the
		// caller's own rights, filtered on the session uid, so this write
		// only ever touches the caller's invitation.
		$this->objectService->saveObject(
			object: array_merge(
				$invitation,
				[
					'hasResponded' => true,
					'respondedAt' => (new DateTimeImmutable())->format(\DATE_ATOM),
				]
			),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(
					register: self::LEARNIQ_REGISTER,
					schema: self::EVALUATION_INVITATION_SCHEMA
				)),
			_rbac: false
		);

	}//end handle()

	/**
	 * The submitting caller's EvaluationInvitation for the response's campaign, or null (logged).
	 *
	 * @param ObjectTransitionedEvent $event The response's submit transition.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-a-successful-submission-flips-the-invitation-without-linking-to-the-response
	 */
	private function invitationFor(ObjectTransitionedEvent $event): ?array {
		// The response itself carries no identity field to read — the caller
		// is re-resolved from the session, exactly as CourseEvaluationEligibilityGuard
		// did moments earlier for the same request.
		$user = $this->userSession->getUser();
		if ($user === null) {
			$this->logger->warning(
				'[CourseEvaluationResponseSubmittedHandler] No authenticated user in session after a '
				. 'CourseEvaluationResponse submit; cannot flip any EvaluationInvitation.'
			);
			return null;
		}

		$callerUid = $user->getUID();

		$response = $event->getObject()->jsonSerialize();
		$campaignId = $response['campaignId'] ?? '';

		if ($campaignId === '') {
			$this->logger->warning(
				'[CourseEvaluationResponseSubmittedHandler] Submitted CourseEvaluationResponse has no '
				. 'campaignId; cannot resolve which EvaluationInvitation to flip.'
			);
			return null;
		}

		$caller = ['callerUid' => $callerUid, 'tenantId' => (string)($response['tenant_id'] ?? '')];
		$invitation = $this->findInvitation(campaignId: (string)$campaignId, args: $caller);

		if ($invitation === null) {
			// The guard already required this invitation to exist; a miss here
			// means it was removed between the guard check and this listener
			// firing — log and no-op rather than fabricate one.
			$message = '[CourseEvaluationResponseSubmittedHandler] No EvaluationInvitation found for caller '
				. '{caller} / campaign {campaignId} at submit-handling time.';
			$this->logger->warning($message, ['caller' => $callerUid, 'campaignId' => $campaignId]);
			return null;
		}

		return $invitation;
	}//end invitationFor()

	/**
	 * Whether this transition is a CourseEvaluationResponse entering `submitted`.
	 *
	 * @param ObjectTransitionedEvent $event The transition event.
	 *
	 * @return bool True when this handler should act on it.
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-a-successful-submission-flips-the-invitation-without-linking-to-the-response
	 */
	private function isResponseSubmission(ObjectTransitionedEvent $event): bool {
		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return false;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::COURSE_EVALUATION_RESPONSE_SCHEMA) {
			return false;
		}

		return ($event->getTo() === 'submitted');
	}//end isResponseSubmission()

	/**
	 * Find the caller's EvaluationInvitation for a campaign.
	 *
	 * @param string $campaignId The campaign the response belongs to.
	 * @param array{callerUid: string, tenantId: string} $args The callerUid, tenantId.
	 *
	 * @return array<string,mixed>|null The invitation, or null when there is none.
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-a-successful-submission-flips-the-invitation-without-linking-to-the-response
	 */
	private function findInvitation(string $campaignId, array $args): ?array {
		$callerUid = $args['callerUid'];
		$tenantId = $args['tenantId'];

		$filters = [
			'campaignId' => $campaignId,
			'learnerId' => $callerUid,
		];
		if ($tenantId !== '') {
			$filters['tenant_id'] = $tenantId;
		}

		$invitations = $this->objectService->findAll(
			[
				'filters' => array_merge(
					$filters,
					[
						'register' => self::LEARNIQ_REGISTER,
						'schema' => self::EVALUATION_INVITATION_SCHEMA,
					]
				),
				'limit' => 1,
			]
		);

		return $this->callersInvitation(invitations: $invitations, callerUid: $callerUid);
	}//end findInvitation()

	/**
	 * The first invitation found, when it names the caller as its learner.
	 *
	 * @param array<int,mixed> $invitations The invitations the query found.
	 * @param string           $callerUid   The submitting user.
	 *
	 * @return array<string,mixed>|null The invitation, or null when there is none.
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-a-successful-submission-flips-the-invitation-without-linking-to-the-response
	 */
	private function callersInvitation(array $invitations, string $callerUid): ?array {
		if (empty($invitations) === true) {
			return null;
		}

		$invitation = $invitations[0];
		if (is_array($invitation) === false) {
			$invitation = $invitation->jsonSerialize();
		}

		// The flip is written without RBAC, so the row must name the caller
		// whatever the query did with its filters.
		if (($invitation['learnerId'] ?? null) !== $callerUid) {
			return null;
		}

		return (array)$invitation;
	}//end callersInvitation()
}//end class
