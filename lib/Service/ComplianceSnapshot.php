<?php

/**
 * Learniq Compliance Snapshot
 *
 * What one compliance roll-up counts over: the published regulations, the
 * granted exemptions, the mandatory enrolments and the credentials, read
 * once, and the evaluation instant with the end of its upcoming window.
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
 * @spec openspec/parity/capabilities.json#comp-roll-up-by-department
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateInterval;
use DateTimeImmutable;

/**
 * The rows and the instant one roll-up evaluates every learner against.
 *
 * @spec openspec/parity/capabilities.json#comp-roll-up-by-department
 */
final class ComplianceSnapshot {

	private const UPCOMING_WINDOW_DAYS = 30;

	/**
	 * Published, enforced regulations.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public readonly array $regulations;

	/**
	 * Granted regulation exemptions.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public readonly array $exemptions;

	/**
	 * End of the upcoming-deadline window.
	 *
	 * @var DateTimeImmutable
	 */
	public readonly DateTimeImmutable $horizon;

	/**
	 * Positions in $enrolments per owner key (learnerRef or learnerId).
	 *
	 * @var array<string,array<int,true>>
	 */
	private readonly array $enrolmentOwners;

	/**
	 * Positions in $credentials per owner key (learnerRef or learnerId).
	 *
	 * @var array<string,array<int,true>>
	 */
	private readonly array $credentialOwners;

	/**
	 * Constructor.
	 *
	 * @param array{regulations:array<int,array<string,mixed>>,exemptions:array<int,array<string,mixed>>} $population  The roll-up population.
	 * @param array<int,array<string,mixed>>                                                           $enrolments  Mandatory enrolments.
	 * @param array<int,array<string,mixed>>                                                           $credentials All credentials.
	 * @param DateTimeImmutable                                                                        $now         Evaluation instant.
	 *
	 * @return void
	 */
	public function __construct(
		array $population,
		public readonly array $enrolments,
		public readonly array $credentials,
		public readonly DateTimeImmutable $now,
	) {
		$this->regulations = $population['regulations'];
		$this->exemptions  = $population['exemptions'];
		$this->horizon     = $now->add(new DateInterval('P'.self::UPCOMING_WINDOW_DAYS.'D'));
		// Indexed once, so a learner's rows are a lookup instead of a scan of every row per learner.
		$this->enrolmentOwners  = self::ownerIndex(rows: $enrolments);
		$this->credentialOwners = self::ownerIndex(rows: $credentials);
	}//end __construct()

	/**
	 * The mandatory enrolments that name the learner by any of their keys, in read order.
	 *
	 * @param array<int,string> $keys The learner's keys (profile UUID, Nextcloud user id).
	 *
	 * @return array<int,array<string,mixed>>
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-coverage-rolls-up-from-team-to-department-to-directorate
	 */
	public function enrolmentsOf(array $keys): array {
		return self::rowsAt(rows: $this->enrolments, positions: self::positionsOf(index: $this->enrolmentOwners, keys: $keys));
	}//end enrolmentsOf()

	/**
	 * The credentials that name the learner by any of their keys, in read order.
	 *
	 * @param array<int,string> $keys The learner's keys (profile UUID, Nextcloud user id).
	 *
	 * @return array<int,array<string,mixed>>
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-coverage-rolls-up-from-team-to-department-to-directorate
	 */
	public function credentialsOf(array $keys): array {
		return self::rowsAt(rows: $this->credentials, positions: self::positionsOf(index: $this->credentialOwners, keys: $keys));
	}//end credentialsOf()

	/**
	 * Row positions per non-empty learnerRef / learnerId value.
	 *
	 * @param array<int,array<string,mixed>> $rows The rows.
	 *
	 * @return array<string,array<int,true>>
	 */
	private static function ownerIndex(array $rows): array {
		$index = [];
		foreach ($rows as $position => $row) {
			foreach (['learnerRef', 'learnerId'] as $field) {
				$value = ($row[$field] ?? null);
				if (is_string($value) === true && $value !== '') {
					$index[$value][$position] = true;
				}
			}
		}

		return $index;
	}//end ownerIndex()

	/**
	 * The row positions any key owns, each once, in read order.
	 *
	 * @param array<string,array<int,true>> $index Positions per owner key.
	 * @param array<int,string>             $keys  The learner's keys.
	 *
	 * @return array<int,true>
	 */
	private static function positionsOf(array $index, array $keys): array {
		$positions = [];
		foreach ($keys as $key) {
			$positions += ($index[$key] ?? []);
		}

		ksort($positions);
		return $positions;
	}//end positionsOf()

	/**
	 * The rows at the given positions, in the positions' order.
	 *
	 * @param array<int,array<string,mixed>> $rows      The rows.
	 * @param array<int,true>                $positions The positions to keep.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function rowsAt(array $rows, array $positions): array {
		$owned = [];
		foreach (array_keys($positions) as $position) {
			$owned[] = $rows[$position];
		}

		return $owned;
	}//end rowsAt()
}//end class
