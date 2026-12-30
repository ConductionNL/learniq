<?php

/**
 * Learniq Compliance Roll-up Service
 *
 * Rolls compliance up per department (learniq#951). Every active
 * LearnerProfile counts towards its own department and every level above it
 * ('Operations/Infra/Team A' also counts towards 'Operations/Infra' and
 * 'Operations'), so a team, its department and its directorate each get:
 *
 * - learners: active profiles at or under the level;
 * - obligations: learner x regulation pairs where the regulation's audience
 *   scope covers the learner (RegulationAudienceResolver);
 * - covered: obligations with a signed attestation, valid credential or
 *   verified external training (ExternalTrainingService::isLearnerCovered);
 * - coveragePercent: covered / obligations, null when there are none;
 * - upcomingDeadlines / overdue: open mandatory enrolments due within the
 *   window, or already past their due date;
 * - expiredCredentials: credentials past `expiresAt` or in the `expired` state.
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

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Kernel\Contracts\ComplianceRollupServiceInterface;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Per-department compliance figures, aggregated up the department path.
 */
class ComplianceRollupService implements ComplianceRollupServiceInterface {

	private const OPEN_ENROLMENT_STATES = ['pending', 'active'];
	private const PAGE_LIMIT = 10000;

	/**
	 * Reads the rows of one learniq schema.
	 *
	 * @var SchemaRows
	 */
	private readonly SchemaRows $schemaRows;

	/**
	 * The covered learner/regulation pairs at $coverageAt, read once per instant.
	 *
	 * @var array<string, true>
	 */
	private array $coverage = [];

	/**
	 * The instant (ATOM) $coverage was read for, or null before the first read.
	 *
	 * @var string|null
	 */
	private ?string $coverageAt = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectService              $objectService   OR object access.
	 * @param RegulationAudienceResolver $audience        Audience-scope predicate.
	 * @param ExternalTrainingService    $trainingService Coverage predicate.
	 * @param RunningExemptions          $runningExemptions The exemptions that run on a day.
	 *
	 * @return void
	 */
	public function __construct(
		ObjectService $objectService,
		private readonly RegulationAudienceResolver $audience,
		private readonly ExternalTrainingService $trainingService,
		private readonly RunningExemptions $runningExemptions=new RunningExemptions(),
	) {
		$this->schemaRows = new SchemaRows(objectService: $objectService, limit: self::PAGE_LIMIT);
	}//end __construct()

	/**
	 * The roll-up, one row per department level, sorted by path.
	 *
	 * @param DateTimeImmutable|null $now Evaluation instant (injectable for tests).
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-coverage-rolls-up-from-team-to-department-to-directorate
	 */
	#[\Override]
	public function byDepartment(?DateTimeImmutable $now=null): array {
		$now = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')));

		$population  = $this->population();
		$enrolments  = $this->rows(schema: 'enrolment', filters: ['mandatory' => true]);
		$credentials = $this->rows(schema: 'credential');
		$snapshot    = new ComplianceSnapshot(
			population: $population,
			enrolments: $enrolments,
			credentials: $credentials,
			now: $now
		);

		$this->primeCoverage(credentials: $credentials, now: $now);
		$nodes = $this->departmentNodes(learners: $population['learners'], snapshot: $snapshot);
		ksort($nodes, SORT_STRING);

		return array_values(array_map(fn (array $node): array => $this->finishNode(node: $node), $nodes));
	}//end byDepartment()

	/**
	 * Hand the credentials already read to the coverage evidence, so they are not read twice,
	 * unless the read stopped at its cap, where the evidence read pages on its own.
	 *
	 * @param array<int|string, array<string, mixed>> $credentials Every credential as read.
	 * @param DateTimeImmutable                       $now         The evaluation instant.
	 *
	 * @return void
	 */
	private function primeCoverage(array $credentials, DateTimeImmutable $now): void {
		if (count($credentials) < self::PAGE_LIMIT) {
			$this->coverage   = $this->trainingService->coveredPairs(now: $now, credentials: array_values($credentials));
			$this->coverageAt = $now->format(DATE_ATOM);
		}
	}//end primeCoverage()

	/**
	 * Each learner's figures added to their department and every department above it.
	 *
	 * @param iterable<array<string, mixed>> $learners The learner profiles.
	 * @param ComplianceSnapshot             $snapshot What the roll-up evaluates against.
	 *
	 * @return array<string, array<string, mixed>> The nodes, keyed by department.
	 */
	private function departmentNodes(iterable $learners, ComplianceSnapshot $snapshot): array {
		$nodes = [];
		foreach ($learners as $profile) {
			$figures = $this->learnerFigures(profile: $profile, snapshot: $snapshot);

			foreach ($this->audience->departmentLevels(department: (string)($profile['department'] ?? '')) as $level) {
				$nodes[$level] = $this->addFigures(node: ($nodes[$level] ?? $this->emptyNode(department: $level)), figures: $figures);
			}
		}

		return $nodes;
	}//end departmentNodes()

	/**
	 * Who and what a coverage count runs over: the published, enforced
	 * regulations, the active learner profiles (not merged or archived) and
	 * the granted exemptions (RunningExemptions decides which run on a day).
	 *
	 * @return array{regulations:array<int,array<string,mixed>>,learners:array<int,array<string,mixed>>,exemptions:array<int,array<string,mixed>>}
	 * @spec openspec/changes/compliance-rule-coverage-table/specs/compliance-rule-coverage/spec.md#requirement-per-rule-coverage-table
	 */
	public function population(): array {
		return [
			'regulations' => array_values(
				array_filter(
					$this->rows(schema: 'regulation'),
					static fn (array $reg): bool => ($reg['lifecycle'] ?? '') === 'published' && ($reg['active'] ?? true) !== false
				)
			),
			'learners' => array_values(
				array_filter(
					$this->rows(schema: 'learner-profile'),
					static fn (array $profile): bool => ($profile['lifecycle'] ?? 'active') === 'active'
				)
			),
			'exemptions' => $this->rows(schema: 'regulation-exemption', filters: ['lifecycle' => 'granted']),
		];
	}//end population()

	/**
	 * One learner's contribution to every level of their department.
	 *
	 * @param array<string,mixed> $profile  The learner.
	 * @param ComplianceSnapshot  $snapshot The rows and instant of this roll-up.
	 *
	 * @return array<string,int>
	 */
	private function learnerFigures(array $profile, ComplianceSnapshot $snapshot): array {
		$keys = $this->learnerKeys(profile: $profile);
		$excusedFrom = $this->runningExemptions->regulationsFor(keys: $keys, exemptions: $snapshot->exemptions, now: $snapshot->now);
		$regulationFigures = $this->regulationFigures(
			learner: ['profile' => $profile, 'keys' => $keys, 'excusedFrom' => $excusedFrom],
			snapshot: $snapshot
		);
		$deadlineFigures = $this->deadlineFigures(keys: $keys, snapshot: $snapshot);

		$expired = 0;
		foreach ($snapshot->credentialsOf(keys: $keys) as $credential) {
			if ($this->isExpired(credential: $credential, now: $snapshot->now) === true) {
				$expired++;
			}
		}

		$figures = ['learners' => 1] + $regulationFigures + $deadlineFigures + ['expiredCredentials' => $expired];

		return $figures;
	}//end learnerFigures()

	/**
	 * Obligations, covered obligations and excused rules for one learner. A
	 * rule the learner holds a running exemption from is not an obligation:
	 * it is counted as excused, so an auditor sees it.
	 *
	 * @param array{profile: array<string,mixed>, keys: array<int,string>, excusedFrom: array<string,true>} $learner The learner, the
	 *     learner's keys and the regulation slugs the learner is exempt from today.
	 * @param ComplianceSnapshot $snapshot The published regulations and the evaluation instant of this roll-up.
	 *
	 * @return array{obligations: int, covered: int, excused: int}
	 *
	 * @spec openspec/changes/compliance-exemption-record/specs/compliance-exemptions/spec.md#requirement-exemptions-in-the-roll-up
	 */
	private function regulationFigures(array $learner, ComplianceSnapshot $snapshot): array {
		$figures = ['obligations' => 0, 'covered' => 0, 'excused' => 0];
		foreach ($snapshot->regulations as $regulation) {
			if ($this->audience->covers(regulation: $regulation, profile: $learner['profile']) === false) {
				continue;
			}

			if (isset($learner['excusedFrom'][(string)($regulation['slug'] ?? '')]) === true) {
				$figures['excused']++;
				continue;
			}

			$figures['obligations']++;
			if ($this->isCovered(keys: $learner['keys'], regulationSlug: (string)($regulation['slug'] ?? ''), now: $snapshot->now) === true) {
				$figures['covered']++;
			}
		}

		return $figures;
	}//end regulationFigures()

	/**
	 * Upcoming and overdue open mandatory enrolments for one learner.
	 *
	 * @param array<int,string>  $keys     The learner's keys.
	 * @param ComplianceSnapshot $snapshot Mandatory enrolments, evaluation instant and window end.
	 *
	 * @return array{upcomingDeadlines: int, overdue: int}
	 */
	private function deadlineFigures(array $keys, ComplianceSnapshot $snapshot): array {
		$figures = ['upcomingDeadlines' => 0, 'overdue' => 0];
		foreach ($snapshot->enrolmentsOf(keys: $keys) as $enrolment) {
			if (in_array($enrolment['lifecycle'] ?? '', self::OPEN_ENROLMENT_STATES, true) === false) {
				continue;
			}

			$due = $this->parseDate(value: $enrolment['dueDate'] ?? null);
			if ($due !== null && $due < $snapshot->now) {
				$figures['overdue']++;
			} else if ($due !== null && $due <= $snapshot->horizon) {
				$figures['upcomingDeadlines']++;
			}
		}

		return $figures;
	}//end deadlineFigures()

	/**
	 * Whether the learner is covered under any of their keys. Stored evidence
	 * names the learner by profile UUID or by Nextcloud user id (the credential
	 * bridge copies the enrolment's user id), so both are asked.
	 *
	 * @param array<int,string> $keys           The learner's keys.
	 * @param string            $regulationSlug Regulation slug.
	 * @param DateTimeImmutable $now            Evaluation instant.
	 *
	 * @return bool
	 * @spec openspec/changes/compliance-rule-coverage-table/specs/compliance-rule-coverage/spec.md#requirement-per-rule-coverage-table
	 */
	public function isCovered(array $keys, string $regulationSlug, DateTimeImmutable $now): bool {
		$instant = $now->format(DATE_ATOM);
		if ($this->coverageAt !== $instant) {
			// One read of all evidence per instant instead of three reads per key and regulation.
			$this->coverage   = $this->trainingService->coveredPairs(now: $now);
			$this->coverageAt = $instant;
		}

		foreach ($keys as $key) {
			if (isset($this->coverage[$key . ExternalTrainingService::PAIR_SEPARATOR . $regulationSlug]) === true) {
				return true;
			}
		}

		return false;
	}//end isCovered()

	/**
	 * The profile UUID and the Nextcloud user id, leaving out empty ones.
	 *
	 * @param array<string,mixed> $profile The learner.
	 *
	 * @return array<int,string>
	 * @spec openspec/changes/compliance-rule-coverage-table/specs/compliance-rule-coverage/spec.md#requirement-per-rule-coverage-table
	 */
	public function learnerKeys(array $profile): array {
		$keys = [(string)($profile['id'] ?? ($profile['uuid'] ?? '')), (string)($profile['ncUserId'] ?? '')];

		return array_values(array_filter($keys, static fn (string $key): bool => $key !== ''));
	}//end learnerKeys()

	/**
	 * Whether a credential has lapsed (revoked ones are not counted as expired).
	 *
	 * @param array<string,mixed> $credential The credential.
	 * @param DateTimeImmutable   $now        Evaluation instant.
	 *
	 * @return bool
	 */
	private function isExpired(array $credential, DateTimeImmutable $now): bool {
		$state = (string)($credential['lifecycle'] ?? '');
		if ($state === 'expired') {
			return true;
		}

		if ($state === 'revoked') {
			return false;
		}

		$expiresAt = $this->parseDate(value: $credential['expiresAt'] ?? null);

		return $expiresAt !== null && $expiresAt < $now;
	}//end isExpired()

	/**
	 * Parse an ISO date, or null when absent or unparsable.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function parseDate(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		try {
			return new DateTimeImmutable($value, new DateTimeZone('UTC'));
		} catch (\Exception) {
			return null;
		}
	}//end parseDate()

	/**
	 * A zeroed node for a department level.
	 *
	 * @param string $department The level's path ('' for no department).
	 *
	 * @return array<string,mixed>
	 */
	private function emptyNode(string $department): array {
		// Levels of '' are [''], so no department has depth 0 and no parent.
		$levels = $this->audience->departmentLevels(department: $department);
		$depth  = count($levels) - 1;
		$parent = ($levels[$depth - 1] ?? null);

		return [
			'department' => $department,
			'parent' => $parent,
			'depth' => $depth,
			'learners' => 0,
			'obligations' => 0,
			'covered' => 0,
			'excused' => 0,
			'upcomingDeadlines' => 0,
			'overdue' => 0,
			'expiredCredentials' => 0,
		];
	}//end emptyNode()

	/**
	 * Add one learner's figures to a node.
	 *
	 * @param array<string,mixed> $node    The node.
	 * @param array<string,int>   $figures The learner's figures.
	 *
	 * @return array<string,mixed>
	 */
	private function addFigures(array $node, array $figures): array {
		foreach ($figures as $key => $value) {
			$node[$key] += $value;
		}

		return $node;
	}//end addFigures()

	/**
	 * Add the coverage percentage to a finished node.
	 *
	 * @param array<string,mixed> $node The node.
	 *
	 * @return array<string,mixed>
	 */
	private function finishNode(array $node): array {
		$node['coveragePercent'] = null;
		if ($node['obligations'] > 0) {
			$node['coveragePercent'] = round(100 * $node['covered'] / $node['obligations'], 1);
		}

		return $node;
	}//end finishNode()

	/**
	 * Rows of a schema as arrays.
	 *
	 * @param string              $schema  Schema slug.
	 * @param array<string,mixed> $filters Field filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows(string $schema, array $filters=[]): array {
		return $this->schemaRows->serialised(schema: $schema, filters: $filters);
	}//end rows()
}//end class
