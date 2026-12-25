<?php

/**
 * Learniq Fraud Case Invalidation Guard
 *
 * Lifecycle guard for the GradeEntry schema's `invalidate` transition
 * (`concept → invalidated`). Allows the transition only when the GradeEntry's
 * `fraudCaseId` refers to a FraudCase that is `decided` with
 * `verdict: fraud-proven`. This guard's sole caller in practice is
 * `FraudCaseDecisionHandler` — a user cannot invoke `invalidate` on their own
 * initiative in any scenario where the guard would pass, because the guard's
 * precondition is exactly the state the handler reacts to.
 *
 * This is a legitimate PHP lifecycle seam per ADR-031 §"Lifecycle guards":
 * a cross-schema read guard, the mirror image of `FraudCaseBlockGuard`.
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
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
 * @spec openspec/specs/grading/spec.md#requirement-gradeentry-invalidate-is-a-guarded-terminal-transition
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Guards the GradeEntry `invalidate` lifecycle transition.
 *
 * Passes only when `fraudCaseId` is set and the linked FraudCase is
 * `decided` with `verdict: fraud-proven`. Fails closed otherwise (no
 * `fraudCaseId`, case not found, case not decided, or a non-fraud-proven
 * verdict).
 *
 * @spec openspec/specs/grading/spec.md#requirement-gradeentry-invalidate-is-a-guarded-terminal-transition
 */
class FraudCaseInvalidationGuard implements LifecycleGuardInterface {

	/**
	 * Reason shown to the caller when the transition is refused.
	 *
	 * @var string
	 */
	private const DENIAL = 'A grade can only be invalidated by a decided fraud case with a proven verdict.';

	private const LEARNIQ_REGISTER = 'learniq';
	private const FRAUD_CASE_SCHEMA = 'fraud-case';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Authorise or deny the transition this guard is named on (LifecycleGuardInterface).
	 *
	 * @param array<string,mixed> $object The object at its target state, transition inputs merged in.
	 * @param string $action The transition action being applied.
	 * @param string $userId The uid of the caller.
	 *
	 * @return GuardResult Allow, or deny with the reason shown to the caller.
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-gradeentry-invalidate-is-a-guarded-terminal-transition
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is LifecycleGuardInterface's.
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->allows(entry: $object) === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny(self::DENIAL);
	}//end check()

	/**
	 * Allow the `invalidate` transition only when the linked FraudCase is decided fraud-proven.
	 *
	 * @param array<string,mixed> $entry The object at its target state, transition inputs merged in.
	 *
	 * @return bool True if the transition is allowed; false blocks it (HTTP 422).
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-gradeentry-invalidate-is-a-guarded-terminal-transition
	 */
	private function allows(array $entry): bool {
		$entryId = $entry['id'] ?? ($entry['uuid'] ?? '');
		$fraudCaseId = $entry['fraudCaseId'] ?? null;

		if ($fraudCaseId === null || $fraudCaseId === '') {
			$this->logger->info(
				'[FraudCaseInvalidationGuard] GradeEntry {id} has no fraudCaseId — denying invalidate.',
				['id' => $entryId]
			);
			return false;
		}

		$fraudCase = $this->fetchFraudCase(fraudCaseId: (string)$fraudCaseId);

		if ($fraudCase === null) {
			$this->logger->warning(
				'[FraudCaseInvalidationGuard] GradeEntry {id} links FraudCase {caseId} which was not found — denying invalidate (fail closed).',
				['id' => $entryId, 'caseId' => $fraudCaseId]
			);
			return false;
		}

		return $this->caseAllowsInvalidate(entry: $entry, fraudCase: $fraudCase);
	}//end allows()

	/**
	 * Whether the linked FraudCase lets the GradeEntry be invalidated: only once
	 * it is decided fraud-proven.
	 *
	 * @param array<string,mixed> $entry     The GradeEntry, with a fraudCaseId.
	 * @param array<string,mixed> $fraudCase The linked FraudCase.
	 *
	 * @return bool True if the transition is allowed; false blocks it (HTTP 422).
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-gradeentry-invalidate-is-a-guarded-terminal-transition
	 */
	private function caseAllowsInvalidate(array $entry, array $fraudCase): bool {
		$entryId = $entry['id'] ?? ($entry['uuid'] ?? '');
		$fraudCaseId = $entry['fraudCaseId'];

		$lifecycle = $fraudCase['lifecycle'] ?? '';
		$verdict = $fraudCase['verdict'] ?? '';

		if ($lifecycle !== 'decided' || $verdict !== 'fraud-proven') {
			$this->logger->info(
				'[FraudCaseInvalidationGuard] GradeEntry {id} linked FraudCase {caseId} is not decided '
				. 'fraud-proven ({state}/{verdict}) — denying invalidate.',
				['id' => $entryId, 'caseId' => $fraudCaseId, 'state' => $lifecycle, 'verdict' => $verdict]
			);
			return false;
		}

		return true;
	}//end caseAllowsInvalidate()

	/**
	 * Fetch the linked FraudCase by id.
	 *
	 * @param string $fraudCaseId UUID of the FraudCase.
	 *
	 * @return array<string,mixed>|null The FraudCase data array, or null if not found.
	 */
	private function fetchFraudCase(string $fraudCaseId): ?array {
		$obj = $this->objectService->find(
			id: $fraudCaseId,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::FRAUD_CASE_SCHEMA)
		);

		if ($obj === null) {
			return null;
		}

		return $obj->jsonSerialize();
	}//end fetchFraudCase()
}//end class
