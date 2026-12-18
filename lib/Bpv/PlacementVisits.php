<?php

/**
 * Learniq BPV placement visits
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the assessment visits of one BPV placement, the facts its phase is
 * worked out from.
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
 * @spec openspec/specs/bpv/spec.md#requirement-a-placement-has-a-phase-that-follows-its-facts-and-says-when-it-is-late
 */

declare(strict_types=1);

namespace OCA\Learniq\Bpv;

use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The visits of a placement, or null when they could not be read.
 *
 * @spec openspec/specs/bpv/spec.md#requirement-a-placement-has-a-phase-that-follows-its-facts-and-says-when-it-is-late
 */
final class PlacementVisits {

	/**
	 * The register.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The visit schema.
	 */
	private const VISIT_SCHEMA = 'bpv-visit';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads the placement's visits.
	 * @param LoggerInterface $logger        Reports a visit lookup that failed.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The placement's visits, or null when they could not be read (the stored phase then stays).
	 *
	 * @param string $placementId The placement id ('' for a new placement).
	 *
	 * @return array<int, array<string, mixed>>|null The visits.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-placement-has-a-phase-that-follows-its-facts-and-says-when-it-is-late
	 */
	public function forPlacement(string $placementId): ?array {
		if ($placementId === '') {
			return [];
		}

		try {
			$found = $this->objectService->findAll(
				config: [
					'filters' => ['register' => self::REGISTER, 'schema' => self::VISIT_SCHEMA, 'bpvPlacementId' => $placementId],
					'limit' => 200,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[BpvPlacementPhaseStamp] Could not read the visits of placement {id}: {msg}',
				['id' => $placementId, 'msg' => $exception->getMessage()]
			);
			return null;
		}

		$rows = [];
		foreach ($found as $object) {
			$rows[] = (new SerialisedRow())->asArray(object: $object);
		}

		return $rows;

	}//end forPlacement()
}//end class
