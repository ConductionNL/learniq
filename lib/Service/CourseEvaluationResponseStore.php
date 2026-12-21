<?php

/**
 * Learniq course evaluation response store
 *
 * Saves and removes the draft response of an evaluation answer as the system.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-anonymous-answers-cannot-be-linked
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\ObjectService;

/**
 * The draft course-evaluation response: saved unowned, so the answer cannot
 * be linked to the learner, and removed again when its submit is refused.
 *
 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-anonymous-answers-cannot-be-linked
 */
final class CourseEvaluationResponseStore {

	/**
	 * The register.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The response schema.
	 */
	private const SCHEMA = 'course-evaluation-response';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * Save the draft response as the system, with no owner.
	 *
	 * @param array<string, mixed> $payload The response object.
	 *
	 * @return string The saved response's uuid, or '' when it has none.
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-anonymous-answers-cannot-be-linked
	 */
	public function saveDraft(array $payload): string {
		$response = $this->objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
				actor: new SaveActor(unowned: true)
			),
			_rbac: false
		);

		return (string)($response->getUuid() ?? '');
	}//end saveDraft()

	/**
	 * Remove a draft response as the system.
	 *
	 * @param string $responseId The draft response's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-answers-an-invitation
	 */
	public function removeDraft(string $responseId): void {
		$this->objectService->deleteObject(
			new ObjectDeletion(uuid: $responseId, target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: false
		);
	}//end removeDraft()
}//end class
