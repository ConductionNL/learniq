<?php

/**
 * Learniq Attendance Threshold Crossing Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lifecycle guard for the AttendanceThreshold schema's `check-threshold`
 * transition (an `active` -> `active` self-loop, mirroring
 * `Session.substitute-teacher`'s established self-loop precedent). Refuses
 * the transition unless the caller-supplied `checkedMetricValue` (a
 * per-learner unexcused-lesuren figure OpenRegister's aggregation DSL cannot
 * compute declaratively on a shared threshold definition — see
 * openspec/changes/archive/2026-09-29-attendance-threshold-calculation/design.md) meets or
 * exceeds the threshold's own `limit`, and that a `checkedLearnerId` was
 * supplied at all.
 *
 * This is the "guarded" half of the guarded-manual-transition bridge that
 * lets `AttendanceFlagCreationHandler` create a real AttendanceFlag today,
 * without a caller being able to force a flag by submitting an
 * under-threshold value.
 *
 * Legitimate PHP per ADR-031: "Lifecycle guard — business rule that must run
 * before a state transition and cannot be expressed as a schema declaration."
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md#scenario-a-guarded-manual-check-below-the-limit-is-refused
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use Psr\Log\LoggerInterface;

/**
 * Guards the AttendanceThreshold `check-threshold` lifecycle transition.
 *
 * Returns true only when `checkedLearnerId` is set and `checkedMetricValue`
 * meets or exceeds `limit`.
 *
 * @spec openspec/specs/attendance/spec.md#scenario-a-guarded-manual-check-records-a-real-per-learner-crossing-and-creates-an-attendanceflag
 * @spec openspec/specs/attendance/spec.md#scenario-a-guarded-manual-check-below-the-limit-is-refused
 */
class AttendanceThresholdCrossingGuard implements LifecycleGuardInterface {

	/**
	 * Reason shown to the caller when the transition is refused.
	 *
	 * @var string
	 */
	private const DENIAL = 'The checked learner has not reached the limit of this attendance threshold.';

	/**
	 * Keys the caller sends with the transition that this guard reads; each is a
	 * declared `inputs` entry on the transition (tests/Unit/Register/LifecycleTransitionInputsTest.php).
	 *
	 * @var list<string>
	 */
	public const TRANSITION_INPUTS = ['checkedLearnerId', 'checkedMetricValue'];
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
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
	 * @spec openspec/specs/attendance/spec.md#scenario-a-guarded-manual-check-below-the-limit-is-refused
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is LifecycleGuardInterface's.
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->allows(threshold: $object) === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny(self::DENIAL);
	}//end check()

	/**
	 * The rule behind check(), answered as a boolean.
	 *
	 * @param array<string,mixed> $threshold The object at its target state, transition inputs merged in.
	 *
	 * @return bool True if the transition is allowed; false blocks it (HTTP 422).
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-a-guarded-manual-check-below-the-limit-is-refused
	 */
	private function allows(array $threshold): bool {
		$refusal = $this->refusalOf(threshold: $threshold);
		if ($refusal === null) {
			return true;
		}

		$this->logger->log($refusal['level'], $refusal['message'], $refusal['context']);

		return false;
	}//end allows()

	/**
	 * Why the check is refused, as a log entry, or null when the learner's metric reaches the limit.
	 *
	 * @param array<string,mixed> $threshold The object at its target state, transition inputs merged in.
	 *
	 * @return array{level: string, message: string, context: array<string,mixed>}|null
	 */
	private function refusalOf(array $threshold): ?array {
		$prefix = '[AttendanceThresholdCrossingGuard] Blocking check-threshold';
		$learnerId = (string)($threshold['checkedLearnerId'] ?? '');
		$metricValue = ($threshold['checkedMetricValue'] ?? null);
		$limit = ($threshold['limit'] ?? null);
		if ($learnerId === '') {
			return ['level' => 'info', 'message' => $prefix . ': checkedLearnerId is required.', 'context' => []];
		}

		if (is_numeric($metricValue) === false) {
			return ['level' => 'info', 'message' => $prefix . ': checkedMetricValue is required.', 'context' => []];
		}

		if (is_numeric($limit) === false) {
			return ['level' => 'warning', 'message' => $prefix . ': threshold has no numeric limit.', 'context' => []];
		}

		if ((float)$metricValue >= (float)$limit) {
			return null;
		}

		return [
			'level' => 'info',
			'message' => $prefix . ' for learner {learner}: checkedMetricValue {value} is below limit {limit}.',
			'context' => ['learner' => $learnerId, 'value' => $metricValue, 'limit' => $limit],
		];
	}//end refusalOf()
}//end class
