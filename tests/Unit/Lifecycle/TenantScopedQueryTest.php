<?php

/**
 * Unit tests for TenantScopedQuery, the find-all config for a batch of ids in one tenant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\TenantScopedQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TenantScopedQuery.
 */
#[CoversClass(TenantScopedQuery::class)]
class TenantScopedQueryTest extends TestCase {

	/**
	 * The query names the ids, the limit, the learniq register, the schema and the tenant.
	 *
	 * @return void
	 */
	public function testForIdsScopesTheIdsToTheSchemaAndTenant(): void {
		$query = new TenantScopedQuery(schema: 'assessment', tenantId: 't-1');

		$this->assertSame(
			expected: [
				'ids' => ['a-1', 'a-2'],
				'filters' => ['register' => 'learniq', 'schema' => 'assessment', 'tenant_id' => 't-1'],
				'limit' => 2,
			],
			actual: $query->forIds(ids: ['a-1', 'a-2'], limit: 2)
		);
	}//end testForIdsScopesTheIdsToTheSchemaAndTenant()

	/**
	 * Without a tenant the filter on tenant is left out rather than set to an empty value.
	 *
	 * @return void
	 */
	public function testAnEmptyTenantLeavesTheTenantFilterOut(): void {
		$query = new TenantScopedQuery(schema: 'assessment', tenantId: '');

		$this->assertSame(
			expected: ['register' => 'learniq', 'schema' => 'assessment'],
			actual: $query->forIds(ids: ['a-1'], limit: 50)['filters']
		);
	}//end testAnEmptyTenantLeavesTheTenantFilterOut()

	/**
	 * No ids give an empty id list, still scoped.
	 *
	 * @return void
	 */
	public function testNoIdsStayAnEmptyList(): void {
		$config = (new TenantScopedQuery(schema: 'course', tenantId: 't-2'))->forIds(ids: [], limit: 0);

		$this->assertSame(expected: [], actual: $config['ids']);
		$this->assertSame(expected: 0, actual: $config['limit']);
		$this->assertSame(expected: 't-2', actual: $config['filters']['tenant_id']);
	}//end testNoIdsStayAnEmptyList()
}//end class
