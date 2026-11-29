<?php

/**
 * Learniq Portal Application Rounds
 *
 * Which admissions round an applicant on a school portal applies to
 * (capability-rows-say-what-they-do 2.2).
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\PortalTenants;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * The round of the portal's own organisation an application goes to.
 *
 * Only a round of the portal's organisation counts: a named round of another
 * school reads as not found, so the form learns nothing of other schools'
 * rounds. Without a named round the one open round is taken.
 *
 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */
class PortalApplicationRounds {

	private const REGISTER = 'learniq';

	private const ROUND_SCHEMA = 'admissions-round';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads the rounds.
	 * @param PortalTenants $tenants       The portal's organisation by its slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly PortalTenants $tenants,
	) {
	}//end __construct()

	/**
	 * The round applied for and the portal's organisation, or why there is none.
	 *
	 * @param string $organisation The portal's organisation slug (the assertion's `organisation`).
	 * @param string $roundId      The round the form named, or ''.
	 *
	 * @return array{round: array<string, mixed>, tenant: PortalTenant}|string The round, or 'not-found', 'closed', 'no-round' or 'choose-round'.
	 *
	 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	public function forPortal(string $organisation, string $roundId): array|string {
		$tenant = $this->tenants->bySlug(slug: $organisation);
		if ($tenant === null) {
			return 'not-found';
		}

		$round = $this->choose(tenant: $tenant, roundId: trim($roundId));
		if (is_string($round) === true) {
			return $round;
		}

		return ['round' => $round, 'tenant' => $tenant];
	}//end forPortal()

	/**
	 * The named round, or the one open round of the organisation; a refusal reason otherwise.
	 *
	 * @param PortalTenant $tenant  The portal's organisation.
	 * @param string       $roundId The round the form named, or ''.
	 *
	 * @return array<string, mixed>|string
	 */
	private function choose(PortalTenant $tenant, string $roundId): array|string {
		if ($roundId !== '') {
			$round = $this->readRound(roundId: $roundId);
			if ($round === null || $tenant->owns(row: $round) === false) {
				return 'not-found';
			}

			if (($round['lifecycle'] ?? '') !== 'open') {
				return 'closed';
			}

			return $round;
		}

		$open = array_values(
			array_filter(
				$this->openRounds(),
				static fn (array $round): bool => $tenant->owns(row: $round) === true
			)
		);

		return match (count($open)) {
			0 => 'no-round',
			1 => $open[0],
			default => 'choose-round',
		};
	}//end choose()

	/**
	 * One round, as an array with its `@self`, or null when it cannot be read.
	 *
	 * @param string $roundId The round's uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readRound(string $roundId): ?array {
		try {
			$found = $this->objectService->find(
				id: $roundId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::ROUND_SCHEMA),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			return null;
		}

		if ($found === null) {
			return null;
		}

		return (array)$found->jsonSerialize();
	}//end readRound()

	/**
	 * Every open round, as arrays with their `@self`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function openRounds(): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => self::ROUND_SCHEMA, 'lifecycle' => 'open'],
				'limit' => 50,
			],
			_rbac: false,
			_multitenancy: false
		);

		$rounds = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			$rounds[] = (array)$row;
		}

		return $rounds;
	}//end openRounds()
}//end class
