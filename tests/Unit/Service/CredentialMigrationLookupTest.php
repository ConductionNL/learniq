<?php

/**
 * Unit tests for CredentialMigrationLookup.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-credentials-migrate-with-validity/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialMigrationLookup;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The course or regulation of a migrated certificate, and an earlier migration of it.
 */
#[CoversClass(\OCA\Learniq\Service\CredentialMigrationLookup::class)]
#[UsesClass(\OCA\Learniq\Support\ResultArrays::class)]
#[UsesClass(\OCA\Learniq\Support\RowId::class)]
final class CredentialMigrationLookupTest extends TestCase {

	/**
	 * The configs findAll() was called with.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * A lookup over a store that answers each findAll() with the next of these results.
	 *
	 * @param array<int, mixed> $answers What findAll() returns, in order.
	 *
	 * @return CredentialMigrationLookup
	 */
	private function lookup(array $answers): CredentialMigrationLookup {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config, bool $_rbac=true, bool $_multitenancy=true) use (&$answers): array {
				$this->calls[] = ['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return array_shift($answers);
			}
		);

		return new CredentialMigrationLookup(objectService: $objects);
	}//end lookup()

	/**
	 * A course code finds the course by code and tenant, without rights, and carries its regulation.
	 *
	 * @return void
	 */
	public function testACourseCodeFindsTheCourseAndItsRegulation(): void {
		$target = $this->lookup(answers: [['results' => [['id' => 'course-vca', 'regulationSlug' => 'vca']]]])
			->target(fields: ['course' => 'VCA', 'regulation' => 'ignored'], tenantId: 't1');

		$this->assertSame(expected: ['courseId' => 'course-vca', 'regulationSlug' => 'vca'], actual: $target);
		$this->assertSame(
			expected: [
				[
					'config' => ['filters' => ['code' => 'VCA', 'tenant_id' => 't1', 'register' => 'learniq', 'schema' => 'course'], 'limit' => 1],
					'rbac' => false,
					'multitenancy' => false,
				],
			],
			actual: $this->calls
		);
	}//end testACourseCodeFindsTheCourseAndItsRegulation()

	/**
	 * A course without a usable regulation slug has none; an unknown course is no target.
	 *
	 * @return void
	 */
	public function testACourseWithoutARegulationAndAnUnknownCourse(): void {
		$fields = ['course' => 'VCA', 'regulation' => ''];

		$this->assertSame(
			expected: ['courseId' => 'c1', 'regulationSlug' => null],
			actual: $this->lookup(answers: [[['id' => 'c1', 'regulationSlug' => '']]])->target(fields: $fields, tenantId: 't1')
		);
		$this->assertSame(
			expected: ['courseId' => 'c2', 'regulationSlug' => null],
			actual: $this->lookup(answers: [[['uuid' => 'c2', 'regulationSlug' => 7]]])->target(fields: $fields, tenantId: 't1')
		);
		$this->assertSame(
			expected: ['courseId' => 'c3', 'regulationSlug' => null],
			actual: $this->lookup(answers: [[['id' => 'c3']]])->target(fields: $fields, tenantId: 't1')
		);
		$this->assertNull(actual: $this->lookup(answers: [['results' => []]])->target(fields: $fields, tenantId: 't1'));
	}//end testACourseWithoutARegulationAndAnUnknownCourse()

	/**
	 * Without a course code the regulation is looked up by slug and tenant.
	 *
	 * @return void
	 */
	public function testARegulationIsFoundBySlug(): void {
		$fields = ['course' => '', 'regulation' => 'nis2'];

		$this->assertSame(
			expected: ['courseId' => null, 'regulationSlug' => 'nis2'],
			actual: $this->lookup(answers: [[['id' => 'reg-1', 'slug' => 'nis2']]])->target(fields: $fields, tenantId: 't1')
		);
		$this->assertSame(
			expected: ['slug' => 'nis2', 'tenant_id' => 't1', 'register' => 'learniq', 'schema' => 'regulation'],
			actual: $this->calls[0]['config']['filters']
		);
		$this->assertNull(actual: $this->lookup(answers: [['not a row']])->target(fields: $fields, tenantId: 't1'));
	}//end testARegulationIsFoundBySlug()

	/**
	 * An earlier migration is looked up by learner, old number, source and tenant, and by course or else regulation.
	 *
	 * @return void
	 */
	public function testAnEarlierMigrationIsLookedUpByCourseOrRegulation(): void {
		$record = ['learnerId' => 'l1', 'legacyNumber' => 'OLD-1', 'tenant_id' => 't1', 'courseId' => 'c1', 'regulationSlug' => 'vca'];

		$this->assertTrue(condition: $this->lookup(answers: [[['id' => 'cred-1']]])->alreadyMigrated(record: $record));
		$this->assertFalse(
			condition: $this->lookup(answers: [[]])->alreadyMigrated(record: ['courseId' => null] + $record)
		);

		$base = ['learnerId' => 'l1', 'legacyNumber' => 'OLD-1', 'source' => 'migrated', 'tenant_id' => 't1'];
		$this->assertSame(
			expected: [
				$base + ['courseId' => 'c1', 'register' => 'learniq', 'schema' => 'credential'],
				$base + ['regulationSlug' => 'vca', 'register' => 'learniq', 'schema' => 'credential'],
			],
			actual: array_map(static fn (array $call): array => $call['config']['filters'], $this->calls)
		);
	}//end testAnEarlierMigrationIsLookedUpByCourseOrRegulation()
}//end class
