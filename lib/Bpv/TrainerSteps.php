<?php

/**
 * Learniq Trainer Steps
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Works out, from a placement and what was written about it, which steps its
 * workplace trainer still has to take (design "Open steps"): an assessment to
 * write while the placement is active and she submitted none, and each
 * placement agreement waiting for her signature. Pure: the rows come in, the
 * steps go out.
 *
 * @category Bpv
 * @package  OCA\Learniq\Bpv
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Bpv;

/**
 * Derives a trainer's steps on one placement.
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */
final class TrainerSteps {

	/**
	 * The assessment states that count as written.
	 *
	 * @var array<int, string>
	 */
	private const WRITTEN = ['submitted', 'confirmed'];

	/**
	 * The signer role a trainer signs an agreement as.
	 */
	private const SIGNER_ROLE = 'praktijkopleider';

	/**
	 * Constructor.
	 *
	 * @param string $trainerId The trainer whose steps these are.
	 *
	 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
	 */
	public function __construct(
		private readonly string $trainerId,
	) {
	}//end __construct()

	/**
	 * The steps of this trainer on this placement.
	 *
	 * @param array<string, mixed>                            $placement The placement row (with `id`).
	 * @param array<string, array<int, array<string, mixed>>> $written   What was written about the placement:
	 *                                                                   `assessments` (its work process assessments),
	 *                                                                   `agreements` (its agreements) and `signatures`
	 *                                                                   (the signatures on those agreements).
	 *
	 * @return array<int, TrainerStep>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 */
	public function forPlacement(array $placement, array $written): array {
		$steps = [$this->assessment(placement: $placement, assessments: ($written['assessments'] ?? []))];
		foreach (($written['agreements'] ?? []) as $agreement) {
			$steps[] = $this->agreement(agreement: $agreement, signatures: ($written['signatures'] ?? []));
		}

		return $steps;
	}//end forPlacement()

	/**
	 * The same steps, every one moot: what a trainer who no longer has the
	 * placement leaves behind.
	 *
	 * @param array<string, mixed>             $placement  The placement row.
	 * @param array<int, array<string, mixed>> $agreements The placement's agreements.
	 *
	 * @return array<int, TrainerStep>
	 *
	 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
	 */
	public function mootFor(array $placement, array $agreements): array {
		$steps = [
			new TrainerStep(
				kind: TrainerStep::ASSESSMENT,
				key: $this->assessmentKey(placement: $placement),
				state: TrainerStep::MOOT,
				subject: (string)($placement['id'] ?? '')
			),
		];
		foreach ($agreements as $agreement) {
			$steps[] = new TrainerStep(
				kind: TrainerStep::AGREEMENT,
				key: $this->agreementKey(agreement: $agreement),
				state: TrainerStep::MOOT,
				subject: (string)($agreement['id'] ?? '')
			);
		}

		return $steps;
	}//end mootFor()

	/**
	 * The assessment step: open while the placement is active and she wrote
	 * none, done once she submitted one, moot when the placement is not
	 * active and she wrote none.
	 *
	 * @param array<string, mixed>             $placement   The placement row.
	 * @param array<int, array<string, mixed>> $assessments The placement's assessments.
	 *
	 * @return TrainerStep
	 */
	private function assessment(array $placement, array $assessments): TrainerStep {
		$state = TrainerStep::MOOT;
		if (($placement['lifecycle'] ?? '') === 'active') {
			$state = TrainerStep::OPEN;
		}

		foreach ($assessments as $assessment) {
			if ((string)($assessment['assessorId'] ?? '') === $this->trainerId
				&& in_array(($assessment['lifecycle'] ?? ''), self::WRITTEN, true) === true
			) {
				$state = TrainerStep::DONE;
				break;
			}
		}

		return new TrainerStep(
			kind: TrainerStep::ASSESSMENT,
			key: $this->assessmentKey(placement: $placement),
			state: $state,
			subject: (string)($placement['id'] ?? '')
		);
	}//end assessment()

	/**
	 * The signing step of one agreement version: open while it waits for
	 * signatures and she has not signed, done once she signed, moot otherwise.
	 *
	 * @param array<string, mixed>             $agreement  The agreement row.
	 * @param array<int, array<string, mixed>> $signatures The signatures.
	 *
	 * @return TrainerStep
	 */
	private function agreement(array $agreement, array $signatures): TrainerStep {
		$state = TrainerStep::MOOT;
		if (($agreement['lifecycle'] ?? '') === 'pending-signatures') {
			$state = TrainerStep::OPEN;
		}

		foreach ($signatures as $signature) {
			if ((string)($signature['subjectId'] ?? '') === (string)($agreement['id'] ?? '')
				&& (int)($signature['subjectVersion'] ?? 0) === (int)($agreement['version'] ?? 0)
				&& ($signature['signerRole'] ?? '') === self::SIGNER_ROLE
			) {
				$state = TrainerStep::DONE;
				break;
			}
		}

		return new TrainerStep(
			kind: TrainerStep::AGREEMENT,
			key: $this->agreementKey(agreement: $agreement),
			state: $state,
			subject: (string)($agreement['id'] ?? '')
		);
	}//end agreement()

	/**
	 * The assessment step's key.
	 *
	 * @param array<string, mixed> $placement The placement row.
	 *
	 * @return string
	 */
	private function assessmentKey(array $placement): string {
		return 'learniq:trainer-step:assessment:' . (string)($placement['id'] ?? '') . ':' . $this->trainerId;
	}//end assessmentKey()

	/**
	 * The signing step's key: one per agreement version, so a new version is
	 * asked again.
	 *
	 * @param array<string, mixed> $agreement The agreement row.
	 *
	 * @return string
	 */
	private function agreementKey(array $agreement): string {
		return 'learniq:trainer-step:agreement:' . (string)($agreement['id'] ?? '') . ':v' . (int)($agreement['version'] ?? 0) . ':' . $this->trainerId;
	}//end agreementKey()
}//end class
