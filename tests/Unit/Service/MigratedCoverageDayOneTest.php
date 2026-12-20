<?php

/**
 * Migrated certificates count towards a rule's coverage from the day they are written.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 *
 * @spec openspec/specs/certification/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\ComplianceRollupService;
use OCA\Learniq\Service\CredentialMigrationRow;
use OCA\Learniq\Service\ExternalTrainingService;
use OCA\Learniq\Service\RegulationAudienceResolver;
use OCA\Learniq\Service\RegulationCoverageService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Ten learners, eight migrated certificates still valid: the coverage page says 80%.
 */
class MigratedCoverageDayOneTest extends TestCase {

	/** @var array<string, list<array<string, mixed>>> */
	private array $store = [];

	/**
	 * The coverage service over the store, with the real evidence lookup.
	 *
	 * @return RegulationCoverageService
	 */
	private function coverage(): RegulationCoverageService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config): array {
				$schema = (string)($config['filters']['schema'] ?? '');
				$hits = [];
				foreach ($this->store[$schema] ?? [] as $row) {
					$match = true;
					foreach (array_diff_key(($config['filters'] ?? []), ['register' => true, 'schema' => true]) as $field => $value) {
						$match = $match && (($row[$field] ?? null) === $value);
					}

					if ($match === true) {
						$hits[] = OrEntityFactory::make($row, $schema);
					}
				}

				return $hits;
			}
		);

		$rollup = new ComplianceRollupService($objectService, new RegulationAudienceResolver(), new ExternalTrainingService($objectService, new NullLogger()));

		return new RegulationCoverageService($rollup, new RegulationAudienceResolver());
	}//end coverage()

	/**
	 * Ten learners in scope and eight certificates written by the migration,
	 * still valid on the day the officer looks: the rule shows 80 percent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-coverage-on-day-one
	 */
	public function testCoverageOnDayOne(): void {
		$migration = new CredentialMigrationRow();
		$this->store = [
			'regulation' => [
				['id' => 'reg-vca', 'slug' => 'VCA', 'name' => 'VCA', 'audienceScope' => 'all-employees', 'lifecycle' => 'published'],
			],
			'learner-profile' => [],
			'regulation-exemption' => [],
			'credential' => [],
		];
		for ($i = 1; $i <= 10; $i++) {
			$this->store['learner-profile'][] = ['id' => 'p-' . $i, 'ncUserId' => 'user-' . $i, 'department' => 'Operations', 'lifecycle' => 'active'];
		}

		for ($i = 1; $i <= 8; $i++) {
			$this->store['credential'][] = $migration->recordFor(
				fields: ['kind' => 'certificate', 'issuedAt' => '2024-05-01', 'expiresAt' => ($i === 8 ? null : '2034-05-01'), 'legacyNumber' => 'VCA-' . $i, 'legacyIssuer' => 'Oud LMS'],
				match: ['id' => 'p-' . $i, 'userId' => 'user-' . $i],
				target: ['courseId' => null, 'regulationSlug' => 'VCA'],
				tenantId: 'org'
			);
		}

		$rows = $this->coverage()->byRegulation(now: new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC')));

		self::assertCount(1, $rows);
		self::assertSame([10, 8, 80.0], [$rows[0]['inScope'], $rows[0]['covered'], $rows[0]['coveragePercent']]);
	}//end testCoverageOnDayOne()
}//end class
