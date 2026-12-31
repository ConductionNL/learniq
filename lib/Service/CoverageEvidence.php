<?php

/**
 * Learniq Coverage Evidence
 *
 * Reads every piece of compliance evidence once (signed attestations, credentials and verified
 * external training records) and answers which learner/regulation pairs it covers, with the
 * rules of ExternalTrainingService::isLearnerCovered(). The compliance roll-up asks this once per
 * request instead of three reads per learner key and regulation.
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
 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use Closure;
use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Service\ObjectService;

/**
 * The learner/regulation pairs the stored evidence covers.
 *
 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
 */
final class CoverageEvidence {

	/**
	 * Rows per read; the reads page until a page comes back short.
	 */
	private const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectService                              $objectService OpenRegister object access.
	 * @param Closure(mixed): bool                       $expired       Whether an expiry value has passed (unparseable counts as passed).
	 * @param list<array<string, mixed>>|null            $credentials   Every credential, when the caller has read them
	 *                                                                  already; null reads them here.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly Closure $expired,
		private readonly ?array $credentials=null,
	) {
	}//end __construct()

	/**
	 * The covered pairs, keyed by ExternalTrainingService::pairKey().
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
	 */
	public function coveredPairs(): array {
		$evidence = [];
		foreach ($this->allRows(schema: 'attestation', filters: ['lifecycle' => 'signed']) as $row) {
			$evidence[] = [$row, ($row['lifecycle'] ?? '') === 'signed'];
		}

		$evidence = array_merge($evidence, $this->credentialEvidence());
		foreach ($this->allRows(schema: 'external-training-record', filters: ['lifecycle' => 'verified']) as $row) {
			$evidence[] = [$row, ($row['lifecycle'] ?? '') === 'verified' && ($this->expired)($row['validUntil'] ?? null) === false];
		}

		return self::pairsOf(evidence: $evidence);
	}//end coveredPairs()

	/**
	 * Every credential with whether it counts: not revoked, not expired by lifecycle or by date.
	 *
	 * A caller that read every credential already hands them in, so they are not read twice.
	 *
	 * @return list<array{0: array<string, mixed>, 1: bool}>
	 */
	private function credentialEvidence(): array {
		$evidence = [];
		foreach (($this->credentials ?? $this->allRows(schema: 'credential', filters: [])) as $row) {
			$open       = in_array(($row['lifecycle'] ?? ''), ['revoked', 'expired'], true) === false;
			$evidence[] = [$row, $open === true && ($this->expired)($row['expiresAt'] ?? null) === false];
		}

		return $evidence;
	}//end credentialEvidence()

	/**
	 * The pairs of the valid evidence rows that name both a learner and a regulation.
	 *
	 * @param list<array{0: array<string, mixed>, 1: bool}> $evidence Row and whether it counts.
	 *
	 * @return array<string, true>
	 */
	private static function pairsOf(array $evidence): array {
		$pairs = [];
		foreach ($evidence as [$row, $valid]) {
			$learner = (string)($row['learnerId'] ?? '');
			$slug    = (string)($row['regulationSlug'] ?? '');
			if ($valid === true && $learner !== '' && $slug !== '') {
				$pairs[$learner . ExternalTrainingService::PAIR_SEPARATOR . $slug] = true;
			}
		}

		return $pairs;
	}//end pairsOf()

	/**
	 * Every row of a schema in the learniq register matching the filters, read in pages.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Field filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function allRows(string $schema, array $filters): array {
		$rows   = [];
		$offset = 0;
		$where  = array_merge(['register' => 'learniq', 'schema' => $schema], $filters);
		do {
			$objects = $this->objectService->findAll(['filters' => $where, 'limit' => self::PAGE, 'offset' => $offset]);
			$page    = array_map(static fn (mixed $row): array => (new ObjectRow())->asArray(object: $row), $objects);
			$rows    = array_merge($rows, $page);
			$offset += self::PAGE;
			$full    = count($page) >= self::PAGE;
		} while ($full === true);

		return $rows;
	}//end allRows()
}//end class
