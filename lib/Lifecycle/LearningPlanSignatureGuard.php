<?php

/**
 * Learniq Learning Plan Signature Guard
 *
 * Lifecycle guard for the LearningPlan schema's `draft → active` transition.
 * Blocks activation unless every role declared in the template's
 * `requiredSignerRoles` has a Signature on THIS plan version with at least the
 * minimum required assurance level.
 *
 * Assurance minimum rules (configurable via guard constants):
 *   - `parent` role on `opp` plan: SUBSTANTIAL
 *   - all other roles: BASIC
 *
 * Superseding the prior version (identified by `supersedesId`) is not done
 * here: a guard only authorises (learniq#983). The `activate` transition's
 * SupersedePriorLearningPlanAction does it once this guard has allowed.
 *
 * ADR-031 legitimate exception: multi-schema guard logic (LearningPlan →
 * LearningPlanTemplate + Signature) cannot be expressed as
 * schema metadata declarations.
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-16
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Guards the LearningPlan `draft → active` lifecycle transition.
 *
 * Single responsibility: verify that all required signers have signed this
 * version with sufficient assurance, then supersede the prior version.
 */
class LearningPlanSignatureGuard implements LifecycleGuardInterface {

	/**
	 * Reason shown to the caller when the transition is refused.
	 *
	 * @var string
	 */
	private const DENIAL = 'Not every required signer has signed this version of the plan with enough assurance.';

	/**
	 * Learniq register slug.
	 */
	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * Minimum assurance level for most roles.
	 *
	 * Levels ordered ascending: none < basic < substantial < high
	 */
	private const DEFAULT_MINIMUM_ASSURANCE = 'basic';

	/**
	 * Minimum assurance for the `parent` role on an `opp` plan.
	 */
	private const OPP_PARENT_MINIMUM_ASSURANCE = 'substantial';

	/**
	 * Ordered assurance levels for comparison.
	 *
	 * @var string[]
	 */
	private const ASSURANCE_ORDER = ['none', 'basic', 'substantial', 'high'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object query service.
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
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is LifecycleGuardInterface's.
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->allows(plan: $object) === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny(self::DENIAL);
	}//end check()

	/**
	 * Assert all required signers have signed this version; supersede prior on pass.
	 *
	 * Called by OpenRegister's lifecycle engine before executing the
	 * `draft → active` transition. Returns false (HTTP 422) when the
	 * co-sign pre-condition is not yet satisfied.
	 *
	 * @param array<string,mixed> $plan The object at its target state, transition inputs merged in.
	 *
	 * @return bool True when all required roles have signed with sufficient assurance.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function allows(array $plan): bool {
		$planId = $plan['id'] ?? ($plan['uuid'] ?? '');
		$templateId = $plan['templateId'] ?? null;
		$version = (int)($plan['version'] ?? 1);
		$tenantId = $plan['tenant_id'] ?? '';

		if ($planId === '') {
			$this->logger->warning('[LearningPlanSignatureGuard] Plan has no id; blocking activation.');
			return false;
		}

		// Fetch required signer roles from the template (if any).
		$requiredRoles = $this->fetchRequiredRoles(templateId: $templateId, tenantId: $tenantId);

		if (empty($requiredRoles) === true) {
			// No template or template has no requiredSignerRoles → no co-sign needed.
			$this->logger->info(
				'[LearningPlanSignatureGuard] No required signer roles — activating plan {id} v{v}.',
				['id' => $planId, 'v' => $version]
			);
			return true;
		}

		return $this->requiredRolesSigned(plan: $plan, requiredRoles: $requiredRoles);
	}//end allows()

	/**
	 * Whether every required role signed this plan version with sufficient assurance.
	 *
	 * @param array<string,mixed> $plan          The object at its target state, transition inputs merged in.
	 * @param string[]            $requiredRoles The roles the template requires to sign.
	 *
	 * @return bool True when all required roles have signed with sufficient assurance.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function requiredRolesSigned(array $plan, array $requiredRoles): bool {
		$planId = $plan['id'] ?? ($plan['uuid'] ?? '');
		$context = [
			'planId' => $planId,
			'version' => (int)($plan['version'] ?? 1),
			'kind' => $plan['kind'] ?? '',
			'sigsByRole' => $this->signaturesByRole(plan: $plan),
		];

		// Check every required role.
		foreach ($requiredRoles as $role) {
			if ($this->roleSatisfied(role: $role, context: $context) === false) {
				return false;
			}
		}

		$this->logger->info(
			'[LearningPlanSignatureGuard] All {n} required roles satisfied — activating plan {id} v{v}.',
			['n' => count($requiredRoles), 'id' => $planId, 'v' => $context['version']]
		);

		return true;
	}//end requiredRolesSigned()

	/**
	 * The plan version's signatures indexed by role (highest assurance per role).
	 *
	 * #180: 'parent' signatures count only when the signerId is in LearnerProfile.parentIds,
	 * so self-claimed parent roles cannot satisfy the co-sign gate.
	 *
	 * @param array<string,mixed> $plan The plan.
	 *
	 * @return array<string,array<string,mixed>> The signatures by signer role.
	 */
	private function signaturesByRole(array $plan): array {
		$tenantId = $plan['tenant_id'] ?? '';
		$signatures = $this->fetchSignatures(
			planId: ($plan['id'] ?? ($plan['uuid'] ?? '')),
			version: (int)($plan['version'] ?? 1),
			tenantId: $tenantId
		);

		return $this->indexByRole(
			signatures: $this->filterVerifiedParentSignatures(signatures: $signatures, learnerId: ($plan['learnerId'] ?? ''), tenantId: $tenantId)
		);
	}//end signaturesByRole()

	/**
	 * Whether one required role signed with sufficient assurance; a shortfall is logged.
	 *
	 * @param string              $role    The required signer role.
	 * @param array<string,mixed> $context The plan's `planId`, `version`, `kind` and `sigsByRole`.
	 *
	 * @return bool
	 */
	private function roleSatisfied(string $role, array $context): bool {
		['planId' => $id, 'version' => $v] = $context;
		$minimum = $this->minimumAssurance(role: $role, kind: $context['kind']);
		$sig = ($context['sigsByRole'][$role] ?? null);
		if ($sig === null) {
			$this->logger->info(
				'[LearningPlanSignatureGuard] Missing signature for role {role} on plan {id} v{v}.',
				['role' => $role, 'id' => $id, 'v' => $v]
			);
			return false;
		}

		$actual = ($sig['assuranceLevel'] ?? 'none');
		if ($this->assuranceSatisfies(actual: $actual, minimum: $minimum) === false) {
			$this->logger->info(
				'[LearningPlanSignatureGuard] Role {role}: assurance {actual} < minimum {min} on plan {id} v{v}.',
				['role' => $role, 'actual' => $actual, 'min' => $minimum, 'id' => $id, 'v' => $v]
			);
			return false;
		}

		return true;
	}//end roleSatisfied()

	/**
	 * Fetch the requiredSignerRoles from the LearningPlanTemplate.
	 *
	 * @param string|null $templateId Template UUID or null.
	 * @param string $tenantId Tenant UUID for H1 scope filter.
	 *
	 * @return string[] Empty array when no template or no roles defined.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function fetchRequiredRoles(?string $templateId, string $tenantId = ''): array {
		if ($templateId === null || $templateId === '') {
			return [];
		}

		// H1: scope template lookup to the same tenant. The template is found by
		// `ids`: LearningPlanTemplate declares no `uuid` property, and a filter on
		// an undeclared property matches nothing, which read as "no required
		// signers" and let every plan activate unsigned.
		$templateFilters = [];
		if ($tenantId !== '') {
			$templateFilters['tenant_id'] = $tenantId;
		}

		$templates = $this->objectService->findAll(
			[
				'ids' => [$templateId],
				'filters' => array_merge(
					$templateFilters,
					[
						'register' => self::LEARNIQ_REGISTER,
						'schema' => 'learning-plan-template',
					]
				),
				'limit' => 1,
			]
		);

		return $this->requiredRolesOf(templates: $templates);
	}//end fetchRequiredRoles()

	/**
	 * The requiredSignerRoles of the found template, or none without one.
	 *
	 * @param array<int,mixed> $templates The templates found, at most one.
	 *
	 * @return string[] Empty array when no template or no roles defined.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function requiredRolesOf(array $templates): array {
		if (empty($templates) === true) {
			return [];
		}

		$template = $templates[0];
		if (is_array($templates[0]) === false) {
			$template = $templates[0]->jsonSerialize();
		}

		return $template['requiredSignerRoles'] ?? [];
	}//end requiredRolesOf()

	/**
	 * Fetch all Signature objects for the given plan and version.
	 *
	 * @param string $planId LearningPlan UUID.
	 * @param int $version Plan version number.
	 * @param string $tenantId Tenant UUID for H1 scope filter.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function fetchSignatures(string $planId, int $version, string $tenantId = ''): array {
		// H1: scope Signature lookup to the same tenant.
		$sigFilters = ['subjectId' => $planId, 'subjectVersion' => $version];
		if ($tenantId !== '') {
			$sigFilters['tenant_id'] = $tenantId;
		}

		$raw = $this->objectService->findAll(
			[
				'filters' => array_merge(
					$sigFilters,
					[
						'register' => self::LEARNIQ_REGISTER,
						'schema' => 'signature',
					]
				),
				'limit' => 200,
			]
		);

		$result = [];
		foreach ($raw as $item) {
			$row = $item;
			if (is_array($item) === false) {
				$row = $item->jsonSerialize();
			}

			$result[] = $row;
		}

		return $result;
	}//end fetchSignatures()

	/**
	 * Verify that signers claiming the 'parent' role are registered parents of the learner.
	 *
	 * Filters the signature list so only signatures where the signerId appears in the
	 * learner's LearnerProfile.parentIds array count as valid 'parent' co-signs. Fixes #180.
	 *
	 * Other roles (teacher, student, supervisor, etc.) are passed through unchanged.
	 *
	 * @param array<int,array<string,mixed>> $signatures Raw signature objects.
	 * @param string $learnerId The learner's ID from the LearningPlan.
	 * @param string $tenantId Tenant UUID for H1 scope filter.
	 *
	 * @return array<int,array<string,mixed>> Filtered signature objects.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function filterVerifiedParentSignatures(array $signatures, string $learnerId, string $tenantId = ''): array {
		if ($learnerId === '' || empty($signatures) === true) {
			return $signatures;
		}

		$authorisedParentIds = $this->authorisedParentIds(learnerId: $learnerId, tenantId: $tenantId);

		$filtered = [];
		foreach ($signatures as $sig) {
			$signerId = ($sig['signerId'] ?? ($sig['userId'] ?? ''));
			// Only 'parent' signatures need join-verification; a registered parent is accepted.
			if (($sig['signerRole'] ?? '') !== 'parent' || in_array($signerId, $authorisedParentIds, strict: true) === true) {
				$filtered[] = $sig;
				continue;
			}

			$this->logRejectedParent(signerId: $signerId, learnerId: $learnerId);
		}

		return $filtered;
	}//end filterVerifiedParentSignatures()

	/**
	 * Log a parent co-sign that was rejected for not being in the learner's parentIds.
	 *
	 * @param mixed  $signerId  The signer.
	 * @param string $learnerId The learner.
	 *
	 * @return void
	 */
	private function logRejectedParent(mixed $signerId, string $learnerId): void {
		$this->logger->warning(
			'[LearningPlanSignatureGuard] Parent co-sign from {signer} rejected — not in LearnerProfile.parentIds for learner {learner}.',
			['signer' => $signerId, 'learner' => $learnerId]
		);
	}//end logRejectedParent()

	/**
	 * The parentIds on the learner's LearnerProfile in the tenant, or [] when there is no profile.
	 *
	 * @param string $learnerId The learner's Nextcloud user id.
	 * @param string $tenantId  The tenant, or '' for any.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function authorisedParentIds(string $learnerId, string $tenantId): mixed {
		// Load the LearnerProfile to resolve the authoritative parentIds.
		// H1: scope to the same tenant.
		// LearnerProfile keys the pupil on ncUserId; it has no learnerId, and a
		// filter on an undeclared property matches nothing, which rejected every
		// parent co-sign. Read without RBAC: the signer (often the parent) may not
		// read LearnerProfile, and only parentIds is used.
		$profileFilters = ['ncUserId' => $learnerId];
		if ($tenantId !== '') {
			$profileFilters['tenant_id'] = $tenantId;
		}

		$profiles = $this->objectService->findAll(
			[
				'filters' => array_merge(
					$profileFilters,
					[
						'register' => self::LEARNIQ_REGISTER,
						'schema' => 'learner-profile',
					]
				),
				'limit' => 1,
			],
			_rbac: false
		);

		$authorisedParentIds = [];
		if (empty($profiles) === false) {
			$profile = $profiles[0];
			if (is_array($profiles[0]) === false) {
				$profile = $profiles[0]->jsonSerialize();
			}

			$authorisedParentIds = $profile['parentIds'] ?? [];
		}

		return $authorisedParentIds;
	}//end authorisedParentIds()

	/**
	 * Index signatures by signerRole, keeping the highest assurance per role.
	 *
	 * #198: when multiple signatures exist for the same role and the later one has a
	 * higher assurance level than an existing one, we log a warning so the audit trail
	 * preserves evidence of the potential forgery. The guard still uses the highest
	 * assurance for the gate check (so legitimate upgrades also work), but the warning
	 * makes the replacement visible in server logs for compliance review.
	 *
	 * @param array<int,array<string,mixed>> $signatures Raw signature objects.
	 *
	 * @return array<string,array<string,mixed>> Map of role → signature.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-15
	 */
	private function indexByRole(array $signatures): array {
		$byRole = [];
		foreach ($signatures as $sig) {
			$role = $sig['signerRole'] ?? 'other';
			$assurance = $sig['assuranceLevel'] ?? 'none';

			if (isset($byRole[$role]) === false) {
				$byRole[$role] = $sig;
				continue;
			}

			// Keep the signature with the higher assurance.
			$existing = $byRole[$role]['assuranceLevel'] ?? 'none';
			if ($this->assuranceRank(level: $assurance) > $this->assuranceRank(level: $existing)) {
				// #198: log when a higher-assurance signature supersedes an existing one.
				// This may indicate a legitimate upgrade (DigiD step-up) or a forged
				// over-ride; the compliance officer can review both signatures in OR's
				// audit trail.
				$this->logger->warning(
					'[LearningPlanSignatureGuard] Higher-assurance signature for role {role} supersedes existing '
					. '(old={old}, new={new}) — verify this is a legitimate assurance upgrade.',
					[
						'role' => $role,
						'old' => $existing,
						'new' => $assurance,
					]
				);
				$byRole[$role] = $sig;
			}
		}//end foreach

		return $byRole;
	}//end indexByRole()

	/**
	 * Determine the minimum required assurance for a role.
	 *
	 * @param string $role The signer role.
	 * @param string $kind The plan kind.
	 *
	 * @return string Assurance level string.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-16
	 */
	private function minimumAssurance(string $role, string $kind): string {
		if ($role === 'parent' && $kind === 'opp') {
			return self::OPP_PARENT_MINIMUM_ASSURANCE;
		}

		return self::DEFAULT_MINIMUM_ASSURANCE;
	}//end minimumAssurance()

	/**
	 * Check whether actual assurance level satisfies the minimum.
	 *
	 * @param string $actual The actual assurance level on the signature.
	 * @param string $minimum The minimum required assurance level.
	 *
	 * @return bool True when actual >= minimum.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-16
	 */
	private function assuranceSatisfies(string $actual, string $minimum): bool {
		return $this->assuranceRank(level: $actual) >= $this->assuranceRank(level: $minimum);
	}//end assuranceSatisfies()

	/**
	 * Return numeric rank for an assurance level (higher = stronger).
	 *
	 * @param string $level Assurance level string.
	 *
	 * @return int Rank (0–3). Unknown levels map to 0.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-16
	 */
	private function assuranceRank(string $level): int {
		$rank = array_search($level, self::ASSURANCE_ORDER, strict: true);
		if ($rank === false) {
			return 0;
		}

		return (int)$rank;
	}//end assuranceRank()
}//end class
