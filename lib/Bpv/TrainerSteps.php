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
 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Bpv;

/**
 * Derives a trainer's steps on one placement.
 *
 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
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
	 * The steps of this trainer on this placement.
	 *
	 * @param array<string, mixed>                                $placement The placement row (with `id`).
	 * @param string                                              $trainerId The trainer whose steps these are.
	 * @param array<string, array<int, array<string, mixed>>>     $written   What was written about the placement:
	 *                                                                       `assessments` (its work process assessments),
	 *                                                                       `agreements` (its agreements) and `signatures`
	 *                                                                       (the signatures on those agreements).
	 *
	 * @return array<int, TrainerStep>
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 */
	public function forPlacement(array $placement, string $trainerId, array $written): array {
		$steps = [$this->assessment(placement: $placement, trainerId: $trainerId, assessments: ($written['assessments'] ?? []))];
		foreach (($written['agreements'] ?? []) as $agreement) {
			$steps[] = $this->agreement(agreement: $agreement, trainerId: $trainerId, signatures: ($written['signatures'] ?? []));
		}

		return $steps;
	}//end forPlacement()

	/**
	 * The same steps, every one moot: what a trainer who no longer has the
	 * placement leaves behind.
	 *
	 * @param array<string, mixed>             $placement  The placement row.
	 * @param string                           $trainerId  The former trainer.
	 * @param array<int, array<string, mixed>> $agreements The placement's agreements.
	 *
	 * @return array<int, TrainerStep>
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
	 */
	public function mootFor(array $placement, string $trainerId, array $agreements): array {
		$steps = [
			new TrainerStep(
				kind: TrainerStep::ASSESSMENT,
				key: self::assessmentKey(placement: $placement, trainerId: $trainerId),
				state: TrainerStep::MOOT,
				subject: (string)($placement['id'] ?? '')
			),
		];
		foreach ($agreements as $agreement) {
			$steps[] = new TrainerStep(
				kind: TrainerStep::AGREEMENT,
				key: self::agreementKey(agreement: $agreement, trainerId: $trainerId),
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
	 * @param string                           $trainerId   The trainer.
	 * @param array<int, array<string, mixed>> $assessments The placement's assessments.
	 *
	 * @return TrainerStep
	 */
	private function assessment(array $placement, string $trainerId, array $assessments): TrainerStep {
		$state = TrainerStep::MOOT;
		if (($placement['lifecycle'] ?? '') === 'active') {
			$state = TrainerStep::OPEN;
		}

		foreach ($assessments as $assessment) {
			if ((string)($assessment['assessorId'] ?? '') === $trainerId
				&& in_array(($assessment['lifecycle'] ?? ''), self::WRITTEN, true) === true
			) {
				$state = TrainerStep::DONE;
				break;
			}
		}

		return new TrainerStep(
			kind: TrainerStep::ASSESSMENT,
			key: self::assessmentKey(placement: $placement, trainerId: $trainerId),
			state: $state,
			subject: (string)($placement['id'] ?? '')
		);
	}//end assessment()

	/**
	 * The signing step of one agreement version: open while it waits for
	 * signatures and she has not signed, done once she signed, moot otherwise.
	 *
	 * @param array<string, mixed>             $agreement  The agreement row.
	 * @param string                           $trainerId  The trainer.
	 * @param array<int, array<string, mixed>> $signatures The signatures.
	 *
	 * @return TrainerStep
	 */
	private function agreement(array $agreement, string $trainerId, array $signatures): TrainerStep {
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
			key: self::agreementKey(agreement: $agreement, trainerId: $trainerId),
			state: $state,
			subject: (string)($agreement['id'] ?? '')
		);
	}//end agreement()

	/**
	 * The assessment step's key.
	 *
	 * @param array<string, mixed> $placement The placement row.
	 * @param string               $trainerId The trainer.
	 *
	 * @return string
	 */
	private static function assessmentKey(array $placement, string $trainerId): string {
		return 'learniq:trainer-step:assessment:' . (string)($placement['id'] ?? '') . ':' . $trainerId;
	}//end assessmentKey()

	/**
	 * The signing step's key: one per agreement version, so a new version is
	 * asked again.
	 *
	 * @param array<string, mixed> $agreement The agreement row.
	 * @param string               $trainerId The trainer.
	 *
	 * @return string
	 */
	private static function agreementKey(array $agreement, string $trainerId): string {
		return 'learniq:trainer-step:agreement:' . (string)($agreement['id'] ?? '') . ':v' . (int)($agreement['version'] ?? 0) . ':' . $trainerId;
	}//end agreementKey()
}//end class
