<?php

/**
 * Learniq Admissions Waitlist Promoter
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IEventListener for Application lifecycle -> withdrawn/rejected FROM placed
 * (the OR ObjectTransitionedEvent with register=learniq, schema=application).
 * A freed seat promotes the single oldest-submittedAt waitlisted Application
 * for the same admissionsRoundId to placed, re-running its normal `promote`
 * transition so AdmissionsDecisionGuard's capacity branch still applies —
 * promotion cannot silently over-fill a round.
 *
 * Reuses ConferenceScheduleGenerator's "an event handler reacts to a freed
 * resource and promotes the next waitlisted row, oldest-first, without
 * disturbing already-confirmed rows" shape (design.md "Waitlist promotion
 * reuses ConferenceScheduleGenerator's shape, not its algorithm"). Unlike
 * ConferenceScheduleGenerator this is a single-row promotion, not a batch
 * solver — admissions capacity is a plain integer, not a calendar.
 *
 * Closes the gap enrolment/spec.md named as deferred ("Waitlist
 * auto-promotion (V1 enhancement)").
 *
 * ADR-031 legitimate exception: cross-object write bridge — promoting the
 * next waitlisted Application on a freed seat cannot be expressed as a
 * schema declaration.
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
 * @spec openspec/specs/enrolment/spec.md#requirement-placement-capacity-is-enforced-and-a-waitlisted-application-is-auto-promoted-when-a-seat-frees-up
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Support\EntityRow;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Promotes the oldest waitlisted Application when a placed seat frees up.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-placement-capacity-is-enforced-and-a-waitlisted-application-is-auto-promoted-when-a-seat-frees-up
 */
class AdmissionsWaitlistPromoter implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const APPLICATION_SCHEMA = 'admission';

	/**
	 * Target states that free a placed seat.
	 *
	 * @var string[]
	 */
	private const FREED_TARGETS = ['withdrawn', 'rejected'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param TransitionEngine $transitionEngine OR lifecycle engine used to dispatch the `promote` transition.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly TransitionEngine $transitionEngine,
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
	 * @spec openspec/specs/enrolment/spec.md#requirement-placement-capacity-is-enforced-and-a-waitlisted-application-is-auto-promoted-when-a-seat-frees-up
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::APPLICATION_SCHEMA) {
			return;
		}

		if ($event->getFrom() !== 'placed') {
			return;
		}

		if (in_array($event->getTo(), self::FREED_TARGETS, true) === false) {
			return;
		}

		$this->promoteOldestWaitlisted(freed: $event->getObject()->jsonSerialize());

	}//end handle()

	/**
	 * Promote the oldest-submittedAt waitlisted Application for the same round.
	 *
	 * @param array<string,mixed> $freed The Application that just freed its seat.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-withdrawal-promotes-the-oldest-waitlisted-applicant
	 */
	private function promoteOldestWaitlisted(array $freed): void {
		$roundId = (string)($freed['admissionsRoundId'] ?? '');
		$tenantId = (string)($freed['tenant_id'] ?? '');

		if ($roundId === '') {
			$this->logger->warning('[AdmissionsWaitlistPromoter] Freed Application has no admissionsRoundId; skipping promotion.');
			return;
		}

		$waitlisted = $this->waitlistedOldestFirst(roundId: $roundId, tenantId: $tenantId);
		if (count($waitlisted) === 0) {
			return;
		}

		$oldest = $waitlisted[0];
		$oldestId = (string)($oldest['id'] ?? ($oldest['uuid'] ?? ''));

		if ($oldestId === '') {
			$this->logger->warning('[AdmissionsWaitlistPromoter] Oldest waitlisted Application has no id; skipping promotion.');
			return;
		}

		$this->transitionEngine->transition((string)$oldestId, 'promote');

		$this->logger->info(
			'[AdmissionsWaitlistPromoter] Promoted oldest waitlisted Application {id} for round {round}.',
			['id' => $oldestId, 'round' => $roundId]
		);

	}//end promoteOldestWaitlisted()

	/**
	 * The waitlisted Applications of a round (and tenant, when known), oldest submittedAt first.
	 *
	 * @param string $roundId  The admissions round.
	 * @param string $tenantId The tenant, or '' for any.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function waitlistedOldestFirst(string $roundId, string $tenantId): array {
		$filters = [
			'admissionsRoundId' => $roundId,
			'lifecycle' => 'waitlisted',
		];
		if ($tenantId !== '') {
			$filters['tenant_id'] = $tenantId;
		}

		$waitlisted = $this->objectService->findAll(
			[
				'filters' => array_merge(
					$filters,
					[
						'register' => self::LEARNIQ_REGISTER,
						'schema' => self::APPLICATION_SCHEMA,
					]
				),
				'limit' => 2000,
			]
		);
		$waitlisted = array_values(array_map(fn (mixed $row): array => $this->normalise(row: $row), $waitlisted));

		usort(
			$waitlisted,
			static fn (array $a, array $b): int => strcmp((string)($a['submittedAt'] ?? ''), (string)($b['submittedAt'] ?? ''))
		);

		return $waitlisted;
	}//end waitlistedOldestFirst()

	/**
	 * Normalise an ObjectService row to a plain array.
	 *
	 * @param mixed $row Raw row from ObjectService::findAll().
	 *
	 * @return array<string,mixed>
	 */
	private function normalise(mixed $row): array {
		return (new EntityRow())->asArray(row: $row);
	}//end normalise()
}//end class
