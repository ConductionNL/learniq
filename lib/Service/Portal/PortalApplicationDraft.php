<?php

/**
 * Learniq Portal Application Draft
 *
 * Stores a portal applicant's application and submits it through the
 * guarded `submit` transition (capability-rows-say-what-they-do 2.2).
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCA\Learniq\Lifecycle\ApplicationRoundOpenGuard;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves the draft unowned as the system in the round's organisation and
 * moves it to `submitted` with TransitionEngine::transitionAsSystem(), so
 * ApplicationRoundOpenGuard still decides and ApplicationSubmittedAtStamp
 * writes `submittedAt`. A refused submit removes the draft it just wrote
 * again, so no personal data of a refused applicant stays behind.
 *
 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */
class PortalApplicationDraft {

	private const REGISTER = 'learniq';

	private const SCHEMA = 'admission';

	/**
	 * The app that approves the caller of the system submit.
	 */
	private const APP = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService    $objectService    Stores and removes the draft.
	 * @param TransitionEngine $transitionEngine Runs the guarded submit as the system.
	 * @param LoggerInterface  $logger           PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly TransitionEngine $transitionEngine,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Store the application in the organisation and submit it.
	 *
	 * @param array<string, mixed> $application      The application row, in `draft`.
	 * @param string               $organisationUuid The round's OpenRegister organisation.
	 *
	 * @return array{id: string}|string The submitted application's id, or 'closed' / 'not-submitted'.
	 *
	 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	public function submit(array $application, string $organisationUuid): array|string {
		$target = new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA);
		$save = fn () => $this->objectService->saveObject(
			object: $application,
			options: new ObjectSaveOptions(target: $target, actor: new SaveActor(unowned: true)),
			_rbac: false,
			_multitenancy: false
		);
		$saved = $this->objectService->runForOrganisation(organisationUuid: $organisationUuid, operation: $save);
		$applicationId = (string)($saved->getUuid() ?? '');

		try {
			$this->transitionEngine->transitionAsSystem(objectId: $applicationId, action: 'submit', app: self::APP);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[PortalApplicationDraft] The submit of a portal application was refused; the draft is removed: {error}',
				['error' => $exception->getMessage(), 'exception' => $exception]
			);
			$this->objectService->deleteObject(new ObjectDeletion(uuid: $applicationId, target: $target), _rbac: false);
			if (str_contains($exception->getMessage(), ApplicationRoundOpenGuard::DENIAL) === true) {
				return 'closed';
			}

			return 'not-submitted';
		}//end try

		return ['id' => $applicationId];
	}//end submit()
}//end class
