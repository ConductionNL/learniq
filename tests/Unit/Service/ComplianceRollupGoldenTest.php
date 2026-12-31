<?php

/**
 * Learniq ComplianceRollupService characterization test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\ComplianceRollupService;
use OCA\Learniq\Service\ExternalTrainingService;
use OCA\Learniq\Service\RegulationAudienceResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins every ObjectService and coverage call ComplianceRollupService::byDepartment()
 * makes, and its roll-up, per evaluation day, against
 * tests/Unit/Service/golden/ComplianceRollup.json. With RECORD_GOLDEN=1 the
 * file is written instead of compared.
 */
#[CoversClass(\OCA\Learniq\Service\ComplianceRollupService::class)]
#[CoversClass(\OCA\Learniq\Service\ComplianceSnapshot::class)]
#[UsesClass(\OCA\Learniq\Service\RegulationAudienceResolver::class)]
#[UsesClass(\OCA\Learniq\Service\RunningExemptions::class)]
#[UsesClass(\OCA\Learniq\Service\SchemaRows::class)]
#[UsesClass(\OCA\Learniq\Service\ExternalTrainingService::class)]
class ComplianceRollupGoldenTest extends TestCase {

	private const GOLDEN = __DIR__ . '/golden/ComplianceRollup.json';

	/**
	 * The stored rows, by schema.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function store(): array {
		return [
			'learner-profile' => [
				['id' => 'p-ann', 'ncUserId' => 'ann', 'department' => 'Ops/Infra/Team A', 'roles' => ['learner'], 'lifecycle' => 'active'],
				['uuid' => 'p-bob', 'ncUserId' => 'bob', 'department' => 'Ops/Stations', 'roles' => ['learner', 'manager']],
				['id' => 'p-cas', 'ncUserId' => '', 'department' => 'Finance', 'roles' => ['board'], 'lifecycle' => 'active'],
				['id' => 'p-dee', 'ncUserId' => 'dee', 'roles' => ['learner'], 'lifecycle' => 'active'],
				['id' => 'p-old', 'ncUserId' => 'old', 'department' => 'Ops/Infra', 'lifecycle' => 'merged'],
			],
			'regulation' => [
				['id' => 'r-1', 'slug' => 'VCA', 'audienceScope' => 'department', 'audienceDepartments' => ['Ops/Infra'], 'lifecycle' => 'published'],
				['id' => 'r-2', 'slug' => 'GDPR', 'lifecycle' => 'published'],
				['id' => 'r-3', 'slug' => 'BOARD', 'audienceScope' => 'board', 'audienceRoles' => ['board', 'manager'], 'lifecycle' => 'published'],
				['id' => 'r-4', 'slug' => 'OFF', 'lifecycle' => 'published', 'active' => false],
				['id' => 'r-5', 'slug' => 'DRAFT', 'lifecycle' => 'draft'],
			],
			'regulation-exemption' => [
				['learnerId' => 'bob', 'regulationSlug' => 'GDPR', 'validFrom' => '2026-01-01', 'validUntil' => '2026-06-30', 'lifecycle' => 'granted'],
				['learnerId' => 'p-cas', 'regulationSlug' => 'BOARD', 'validUntil' => '2026-12-31', 'lifecycle' => 'granted'],
				['learnerId' => 'ann', 'regulationSlug' => 'GDPR', 'validFrom' => '2026-04-01', 'validUntil' => '2026-04-30', 'lifecycle' => 'granted'],
			],
			'enrolment' => [
				['learnerId' => 'ann', 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => '2026-03-01'],
				['learnerRef' => 'p-ann', 'mandatory' => true, 'lifecycle' => 'pending', 'dueDate' => '2026-03-20'],
				['learnerId' => 'ann', 'mandatory' => true, 'lifecycle' => 'completed', 'dueDate' => '2026-01-01'],
				['learnerId' => 'bob', 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => '2026-05-01'],
				['learnerId' => 'bob', 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => 'soon'],
				['learnerId' => 'dee', 'mandatory' => true, 'lifecycle' => 'pending', 'dueDate' => '2026-04-14'],
				['learnerId' => 7, 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => '2026-01-01'],
				['learnerId' => 'dee', 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => '2026-04-14T08:00:00Z'],
				['learnerRef' => 'p-dee', 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => '2026-04-14T20:00:00Z'],
			],
			'credential' => [
				['learnerId' => 'p-cas', 'expiresAt' => '2026-01-01', 'lifecycle' => 'issued'],
				['learnerId' => 'ann', 'lifecycle' => 'expired'],
				['learnerRef' => 'bob', 'expiresAt' => '2020-01-01', 'lifecycle' => 'revoked'],
				['learnerId' => 'dee', 'expiresAt' => '2027-01-01', 'lifecycle' => 'issued'],
				['learnerId' => 'dee', 'expiresAt' => 'never', 'lifecycle' => 'issued'],
				['learnerId' => 'ann', 'expiresAt' => '2026-04-01', 'lifecycle' => 'issued'],
			],
		];
	}//end store()

	/**
	 * Every evaluation day's calls and roll-up equal the recorded golden.
	 *
	 * @return void
	 */
	public function testEveryDayMakesTheRecordedCalls(): void {
		$actual = [];
		foreach (['2026-03-15', '2026-07-01', '2027-02-01'] as $day) {
			$actual[$day] = $this->callsFor(new DateTimeImmutable($day . 'T08:00:00', new DateTimeZone('UTC')));
		}

		$json = json_encode($actual, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)) . "\n";
		if (getenv('RECORD_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, $json);
		}

		$this->assertSame(file_get_contents(self::GOLDEN), $json);
	}//end testEveryDayMakesTheRecordedCalls()

	/**
	 * Run byDepartment() on one day and return the calls it made and its roll-up.
	 *
	 * @param DateTimeImmutable $now The evaluation instant.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function callsFor(DateTimeImmutable $now): array {
		$calls   = [];
		$store   = self::store();
		$service = $this->createMock(ObjectService::class);
		$service->method('findAll')->willReturnCallback(
			static function (...$args) use ($store, &$calls): array {
				$calls[] = ['findAll' => self::named('findAll', $args)];
				$schema  = (string)$args[0]['filters']['schema'];
				$rows    = $store[$schema] ?? [];
				return array_map(static fn (array $row, int $i) => ($i % 2 === 0) ? $row : OrEntityFactory::make($row, $schema), $rows, array_keys($rows));
			}
		);
		$training = $this->createMock(ExternalTrainingService::class);
		$training->method('coveredPairs')->willReturnCallback(
			static function (DateTimeImmutable $now) use (&$calls): array {
				$calls[] = ['coveredPairs' => [$now->format(DATE_ATOM)]];
				return array_fill_keys(
					[
						ExternalTrainingService::pairKey(learnerId: 'ann', regulationSlug: 'VCA'),
						ExternalTrainingService::pairKey(learnerId: 'p-bob', regulationSlug: 'BOARD'),
						ExternalTrainingService::pairKey(learnerId: 'dee', regulationSlug: 'GDPR'),
					],
					true
				);
			}
		);

		$calls[] = ['result' => (new ComplianceRollupService($service, new RegulationAudienceResolver(), $training))->byDepartment($now)];
		return $calls;
	}//end callsFor()

	/**
	 * A mock call's positional arguments keyed by the loaded ObjectService's parameter names.
	 *
	 * @param string      $method The ObjectService method.
	 * @param list<mixed> $args   The positional arguments.
	 *
	 * @return array<string, mixed>
	 */
	private static function named(string $method, array $args): array {
		$params = (new ReflectionMethod(ObjectService::class, $method))->getParameters();
		$named  = [];
		foreach ($args as $i => $value) {
			if ($params[$i]->isDefaultValueAvailable() === true && $params[$i]->getDefaultValue() === $value) {
				continue;
			}

			$named[$params[$i]->getName()] = $value;
		}

		return $named;
	}//end named()

	/**
	 * A date shaped like ISO that is no real date counts as neither overdue nor expired.
	 *
	 * @return void
	 */
	public function testAnImpossibleIsoDateCountsAsNoDate(): void {
		$store = [
			'learner-profile' => [['id' => 'p-eva', 'ncUserId' => 'eva', 'department' => 'Ops', 'lifecycle' => 'active']],
			'enrolment' => [['learnerId' => 'eva', 'mandatory' => true, 'lifecycle' => 'active', 'dueDate' => '2026-99-99']],
			'credential' => [['learnerId' => 'eva', 'expiresAt' => '2020-13-45', 'lifecycle' => 'issued']],
		];
		$service = $this->createMock(ObjectService::class);
		$service->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($store[(string)$config['filters']['schema']] ?? [])
		);

		$rollup = (new ComplianceRollupService($service, new RegulationAudienceResolver(), $this->createMock(ExternalTrainingService::class)))
			->byDepartment(new DateTimeImmutable('2026-03-15T08:00:00', new DateTimeZone('UTC')));

		self::assertCount(1, $rollup);
		self::assertSame(
			['Ops', 1, 0, 0, 0],
			[$rollup[0]['department'], $rollup[0]['learners'], $rollup[0]['overdue'], $rollup[0]['upcomingDeadlines'], $rollup[0]['expiredCredentials']]
		);
	}//end testAnImpossibleIsoDateCountsAsNoDate()
}//end class
