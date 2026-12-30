<?php

/**
 * Tests for the learner keys and date rules of the compliance rollup.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/compliance-rule-coverage-table/specs/compliance-rule-coverage/spec.md#requirement-per-rule-coverage-table
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\ComplianceRollupService;
use OCA\Learniq\Service\ComplianceSnapshot;
use OCA\Learniq\Service\ExternalTrainingService;
use OCA\Learniq\Service\RegulationAudienceResolver;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * The keys a learner is known by and the expiry rule of a credential.
 */
#[CoversClass(ComplianceRollupService::class)]
#[CoversClass(ComplianceSnapshot::class)]
final class ComplianceRollupServiceKeysTest extends TestCase {

	/**
	 * Build the rollup over a mocked object service.
	 *
	 * @return ComplianceRollupService
	 */
	private function rollup(): ComplianceRollupService {
		$objectService = $this->createMock(ObjectService::class);

		return new ComplianceRollupService($objectService, new RegulationAudienceResolver(), new ExternalTrainingService($objectService, new NullLogger()));
	}//end rollup()

	/**
	 * Call a private method of the rollup.
	 *
	 * @param string            $method The method name.
	 * @param array<int, mixed> $args   The arguments.
	 *
	 * @return mixed
	 */
	private function callPrivate(string $method, array $args): mixed {
		$reflection = new ReflectionMethod(ComplianceRollupService::class, $method);

		return $reflection->invokeArgs($this->rollup(), $args);
	}//end callPrivate()

	/**
	 * A learner is known by profile id and Nextcloud user id, empty ones left out.
	 *
	 * @return void
	 */
	public function testLearnerKeysListsProfileIdAndUserIdWithoutEmptyOnes(): void {
		$rollup = $this->rollup();

		$this->assertSame(['p-1', 'anna'], $rollup->learnerKeys(['id' => 'p-1', 'ncUserId' => 'anna']));
		$this->assertSame(['u-9'], $rollup->learnerKeys(['uuid' => 'u-9', 'ncUserId' => '']));
		$this->assertSame(['anna'], $rollup->learnerKeys(['ncUserId' => 'anna']));
		$this->assertSame([], $rollup->learnerKeys([]));
	}//end testLearnerKeysListsProfileIdAndUserIdWithoutEmptyOnes()

	/**
	 * Without any key nobody is covered.
	 *
	 * @return void
	 */
	public function testNoKeysIsNeverCovered(): void {
		$now = new DateTimeImmutable('2026-12-28', new DateTimeZone('UTC'));

		$this->assertFalse($this->rollup()->isCovered([], 'any-regulation', $now));
	}//end testNoKeysIsNeverCovered()

	/**
	 * A record belongs to a learner by learnerRef or learnerId, only as a non-empty exact match.
	 *
	 * @return void
	 */
	public function testOwnedByMatchesLearnerRefOrLearnerIdExactly(): void {
		$keys = ['p-1', 'anna'];

		$this->assertTrue($this->owns(row: ['learnerRef' => 'p-1'], keys: $keys));
		$this->assertTrue($this->owns(row: ['learnerId' => 'anna'], keys: $keys));
		$this->assertFalse($this->owns(row: ['learnerRef' => 'p-2'], keys: $keys));
		$this->assertFalse($this->owns(row: ['learnerRef' => ''], keys: ['']));
		$this->assertFalse($this->owns(row: ['learnerRef' => 7], keys: ['7']));
	}//end testOwnedByMatchesLearnerRefOrLearnerIdExactly()

	/**
	 * Whether the roll-up's snapshot finds the record for a learner with these keys.
	 *
	 * @param array<string, mixed> $row  The record.
	 * @param array<int, string>   $keys The learner's keys.
	 *
	 * @return bool
	 */
	private function owns(array $row, array $keys): bool {
		$snapshot = new ComplianceSnapshot(
			population: ['regulations' => [], 'exemptions' => []],
			enrolments: [$row],
			credentials: [],
			now: new DateTimeImmutable('2026-12-28', new DateTimeZone('UTC'))
		);

		return $snapshot->enrolmentsOf(keys: $keys) !== [];
	}//end owns()

	/**
	 * A credential is expired by its lifecycle or by a past date; a revoked one never counts as expired.
	 *
	 * @return void
	 */
	public function testIsExpiredFollowsLifecycleThenDate(): void {
		$now = new DateTimeImmutable('2026-12-28', new DateTimeZone('UTC'));

		$this->assertTrue($this->callPrivate('isExpired', [['lifecycle' => 'expired'], $now]));
		$this->assertFalse($this->callPrivate('isExpired', [['lifecycle' => 'revoked', 'expiresAt' => '2020-01-01'], $now]));
		$this->assertTrue($this->callPrivate('isExpired', [['expiresAt' => '2026-12-27'], $now]));
		$this->assertFalse($this->callPrivate('isExpired', [['expiresAt' => '2027-01-01'], $now]));
		$this->assertFalse($this->callPrivate('isExpired', [[], $now]));
	}//end testIsExpiredFollowsLifecycleThenDate()

	/**
	 * Only an ISO-shaped date string parses.
	 *
	 * @return void
	 */
	public function testParseDateAcceptsOnlyIsoDates(): void {
		$parsed = $this->callPrivate('parseDate', ['2026-12-28T10:00:00Z']);

		$this->assertInstanceOf(DateTimeImmutable::class, $parsed);
		$this->assertSame('2026-12-28', $parsed->format('Y-m-d'));
		$this->assertNull($this->callPrivate('parseDate', ['28-12-2026']));
		$this->assertNull($this->callPrivate('parseDate', [20261228]));
		$this->assertNull($this->callPrivate('parseDate', [null]));
		$this->assertNull($this->callPrivate('parseDate', ['2026-99-99xx']));
	}//end testParseDateAcceptsOnlyIsoDates()
}//end class
