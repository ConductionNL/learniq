<?php

/**
 * Learniq Support Request Submit Handler
 *
 * IEventListener for SupportRequest lifecycle → `submitted`
 * (the OR ObjectTransitionedEvent with schema=support-request, to=submitted).
 *
 * Algorithm:
 * 1. Ask integriq for an `swv` exchange job over this support request, with
 *    the integriq mapping `learniq-swv-export-zorgvraag`.
 * 2. Stamp the job's id back onto the SupportRequest's dataExchangeJobId.
 * 3. Open a pending DossierReview for the parents: the exchange gate refuses
 *    the job until a parent approved the file.
 *
 * The file itself is composed when integriq asks learniq's gate
 * (ExchangeGateService, DataExchangePayloadBuilder::composeSwvFile()), not
 * here. Without integriq nothing is requested and nothing is opened.
 *
 * ADR-031 legitimate exception: cross-app work in response to a lifecycle
 * transition cannot be expressed as schema metadata declarations.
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
 * @spec openspec/changes/archive/2026-07-13-zorgvraag-swv-tlv-chain/tasks.md#task-4.5
 * @spec openspec/specs/data-exchange/spec.md#requirement-learniq-asks-integriq-to-carry-an-exchange
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\IntegriqExchangeClientInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\SupportRequestSubmitHandlerInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks integriq for the SWV exchange job when a SupportRequest is submitted.
 *
 * @spec openspec/specs/data-exchange/spec.md#requirement-learniq-asks-integriq-to-carry-an-exchange
 */
class SupportRequestSubmitHandler implements IEventListener, SupportRequestSubmitHandlerInterface {

	private const LEARNIQ_REGISTER = 'learniq';
	private const SUPPORT_REQUEST_SCHEMA = 'support-request';
	private const DOSSIER_REVIEW_SCHEMA = 'dossier-review';
	private const SWV_TARGET = 'swv';
	public const SWV_MAPPING = 'learniq-swv-export-zorgvraag';

	/**
	 * Constructor.
	 *
	 * @param ObjectService          $objectService OR object access service.
	 * @param IntegriqExchangeClientInterface $integriq      Asks integriq for the job.
	 * @param IAppConfig             $appConfig     Reads the school's SWV receiver.
	 * @param LoggerInterface        $logger        PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IntegriqExchangeClientInterface $integriq,
		private readonly IAppConfig $appConfig,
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
	 * @spec openspec/specs/data-exchange/spec.md#requirement-learniq-asks-integriq-to-carry-an-exchange
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER
			|| $this->schemas->eventSchema(event: $event) !== self::SUPPORT_REQUEST_SCHEMA
			|| $event->getTo() !== 'submitted'
		) {
			return;
		}

		$this->requestSwvJob(event: $event);

	}//end handle()

	/**
	 * Ask integriq for the SWV job, stamp it, and open the parents' review.
	 *
	 * @param ObjectTransitionedEvent $event The submitted-state transition event.
	 *
	 * @return void
	 */
	private function requestSwvJob(ObjectTransitionedEvent $event): void {
		$supportRequest = $event->getObject()->jsonSerialize();
		$supportRequestId = (string)($supportRequest['id'] ?? ($supportRequest['uuid'] ?? ''));
		$learnerId = (string)($supportRequest['learnerId'] ?? '');

		if ($supportRequestId === '' || $learnerId === '') {
			$this->logger->warning(
				'[SupportRequestSubmitHandler] SupportRequest {id} has no id or learnerId, so no SWV exchange is requested.',
				['id' => $supportRequestId]
			);
			return;
		}

		$jobId = $this->askSwvJob(supportRequest: $supportRequest, supportRequestId: $supportRequestId);
		if ($jobId === null) {
			return;
		}

		$this->objectService->saveObject(
			object: array_merge($supportRequest, ['dataExchangeJobId' => $jobId]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::SUPPORT_REQUEST_SCHEMA),
				uuid: $supportRequestId
			)
		);

		$this->openParentReview(jobId: $jobId, learnerId: $learnerId, tenantId: (string)($supportRequest['tenant_id'] ?? ''));

	}//end requestSwvJob()

	/**
	 * Ask integriq for the SWV export job of one support request.
	 *
	 * @param array<string, mixed> $supportRequest   The support request.
	 * @param string               $supportRequestId Its id.
	 *
	 * @return string|null The job id, or null when integriq refused (logged).
	 */
	private function askSwvJob(array $supportRequest, string $supportRequestId): ?string {
		$requestedBy = (string)($supportRequest['raisedBy'] ?? '');
		if ($requestedBy === '') {
			$requestedBy = 'system';
		}

		try {
			return $this->integriq->requestJob(
				target: self::SWV_TARGET,
				direction: 'export',
				ownerRef: self::SUPPORT_REQUEST_SCHEMA . '/' . $supportRequestId,
				scope: [
					'schema' => self::SUPPORT_REQUEST_SCHEMA,
					'recordIds' => [$supportRequestId],
					'tenantId' => (string)($supportRequest['tenant_id'] ?? ''),
					'receiverId' => $this->appConfig->getValueString('learniq', self::RECEIVER_CONFIG_KEY, ''),
				],
				mappingSlug: self::SWV_MAPPING,
				requestedBy: $requestedBy,
				name: 'SWV zorgvraag'
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[SupportRequestSubmitHandler] No SWV exchange for SupportRequest {id}: {msg}',
				['id' => $supportRequestId, 'msg' => $exception->getMessage()]
			);
			return null;
		}

	}//end askSwvJob()

	/**
	 * Open the parents' review of the exchange.
	 *
	 * System context (dossier-review): hr, compliance officers and team leads may submit a
	 * support request, and DossierReview create is administration managers, coordinators and
	 * instructors only.
	 *
	 * @param string $jobId     The exchange job.
	 * @param string $learnerId The learner's user id.
	 * @param string $tenantId  The tenant.
	 *
	 * @return void
	 */
	private function openParentReview(string $jobId, string $learnerId, string $tenantId): void {
		$this->objectService->saveObject(
			object: [
				'exchangeJobId' => $jobId,
				'target' => self::SWV_TARGET,
				'learnerUserId' => $learnerId,
				'status' => 'pending',
				'tenant_id' => $tenantId,
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::DOSSIER_REVIEW_SCHEMA)),
			_rbac: false
		);

	}//end openParentReview()
}//end class
