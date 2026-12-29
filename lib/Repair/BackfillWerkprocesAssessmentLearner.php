<?php

/**
 * Repair step that back-fills WerkprocesAssessment.learnerId on assessments
 * written before the server started stamping it.
 *
 * @category Repair
 * @package  OCA\Learniq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-learningrecordaggregationservice-composes-a-learner-s-trajectory-live-with-no-materialized-rollup
 */

declare(strict_types=1);

namespace OCA\Learniq\Repair;

use OCA\Learniq\Kernel\Contracts\WerkprocesLearnerStampInterface;
use OCA\Learniq\Repair\Support\RepairRowSave;
use OCA\Learniq\Repair\Support\RepairRowWalk;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Stamps `learnerId` on every existing WerkprocesAssessment that has none, from
 * its placement, so assessments written before WerkprocesAssessmentLearnerStamp
 * existed reach the learner's own record too.
 *
 * Idempotent: rows that carry a `learnerId` are skipped without a lookup, and
 * rows whose placement names nobody are left alone. A second run saves
 * nothing new. Runs without a session, so every read and write passes
 * `_rbac: false` and `_multitenancy: false`.
 *
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-learningrecordaggregationservice-composes-a-learner-s-trajectory-live-with-no-materialized-rollup
 */
class BackfillWerkprocesAssessmentLearner implements IRepairStep {

	private const ASSESSMENT_SCHEMA = 'werkproces-assessment';

	/**
	 * Pages through the schema this step back-fills.
	 *
	 * @var RepairRowWalk
	 */
	private readonly RepairRowWalk $rows;

	/**
	 * Saves the derived `learnerId` over one row.
	 *
	 * @var RepairRowSave
	 */
	private readonly RepairRowSave $save;

	/**
	 * Constructor.
	 *
	 * @param ObjectService                    $objectService OpenRegister object access.
	 * @param WerkprocesLearnerStampInterface $stamp         Placement to learner, the same derivation as on every write.
	 * @param LoggerInterface                  $logger        PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		ObjectService $objectService,
		private readonly WerkprocesLearnerStampInterface $stamp,
		LoggerInterface $logger,
	) {
		$this->rows = new RepairRowWalk(objectService: $objectService, logger: $logger, label: 'BackfillWerkprocesAssessmentLearner');
		$this->save = new RepairRowSave(
			objectService: $objectService,
			logger: $logger,
			label: 'BackfillWerkprocesAssessmentLearner',
			schema: self::ASSESSMENT_SCHEMA,
			noun: 'assessment'
		);
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portable-learning-record/spec.md#requirement-learningrecordaggregationservice-composes-a-learner-s-trajectory-live-with-no-materialized-rollup
	 */
	#[\Override]
	public function getName(): string {
		return 'Stamp the learner on existing werkproces assessments so learners can see their own';
	}//end getName()

	/**
	 * Page through every WerkprocesAssessment and stamp the ones missing learnerId.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portable-learning-record/spec.md#requirement-learningrecordaggregationservice-composes-a-learner-s-trajectory-live-with-no-materialized-rollup
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$cache = [];
		$counts = $this->rows->walk(
			schema: self::ASSESSMENT_SCHEMA,
			visit: function (array $row) use (&$cache): ?string {
				return $this->stampRow(row: $row, cache: $cache);
			}
		);

		$output->info(
			'BackfillWerkprocesAssessmentLearner: ' . $counts->countOf(key: 'stamped') . ' stamped, ' . $counts->countOf(key: 'noLearner')
			. ' whose placement names no learner, ' . $counts->countOf(key: 'failed') . ' failed, of ' . $counts->countOf(key: 'scanned') . ' scanned.'
		);
	}//end run()

	/**
	 * Stamp one row when it needs it.
	 *
	 * @param array<string, mixed>       $row   The WerkprocesAssessment.
	 * @param array<string, string|null> $cache Placement id to learner, per run.
	 *
	 * @return string|null Counter to bump, or null when the row needed nothing.
	 */
	private function stampRow(array $row, array &$cache): ?string {
		$candidate = $this->candidate(row: $row);
		if ($candidate === null) {
			return null;
		}

		[$placementId, $uuid] = $candidate;

		return $this->save->stamp(
			row: $row,
			uuid: $uuid,
			derive: function () use ($placementId, &$cache): array|string {
				if (array_key_exists($placementId, $cache) === false) {
					$cache[$placementId] = $this->stamp->learnerOfPlacement(placementId: $placementId);
				}

				if ($cache[$placementId] === null) {
					return 'noLearner';
				}

				return ['learnerId' => $cache[$placementId]];
			}
		);
	}//end stampRow()

	/**
	 * The placement id and uuid of a row that still needs a learnerId, or
	 * null when it already has one or lacks either value.
	 *
	 * @param array<string, mixed> $row The WerkprocesAssessment.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function candidate(array $row): ?array {
		$existing = ($row['learnerId'] ?? null);
		if (is_string($existing) === true && $existing !== '') {
			return null;
		}

		$placementId = ($row['bpvPlacementId'] ?? null);
		$uuid = ($row['id'] ?? ($row['uuid'] ?? null));
		if (is_string($placementId) === false || $placementId === '' || is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return [$placementId, $uuid];
	}//end candidate()
}//end class
