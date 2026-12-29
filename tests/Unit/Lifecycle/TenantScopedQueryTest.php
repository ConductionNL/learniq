<?php

/**
 * Learniq TenantScopedQuery unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\TenantScopedQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests that an id lookup is scoped to the learniq register, its schema and,
 * when one is known, the caller's tenant.
 */
#[CoversClass(TenantScopedQuery::class)]
class TenantScopedQueryTest extends TestCase {

	/**
	 * With a tenant, the query filters on the register, the schema and the tenant.
	 *
	 * @return void
	 */
	public function testScopesToTheTenant(): void {
		$query = new TenantScopedQuery(schema: 'learner', tenantId: 'school-7');

		$this->assertSame(
			expected: [
				'ids' => ['a', 'b'],
				'filters' => ['register' => 'learniq', 'schema' => 'learner', 'tenant_id' => 'school-7'],
				'limit' => 2,
			],
			actual: $query->forIds(ids: ['a', 'b'], limit: 2)
		);
	}//end testScopesToTheTenant()

	/**
	 * Without a tenant, the tenant filter is left out instead of matching an empty tenant.
	 *
	 * @return void
	 */
	public function testLeavesTheTenantOutWhenThereIsNone(): void {
		$query = new TenantScopedQuery(schema: 'course', tenantId: '');

		$result = $query->forIds(ids: ['c'], limit: 50);

		$this->assertSame(expected: ['register' => 'learniq', 'schema' => 'course'], actual: $result['filters']);
		$this->assertArrayNotHasKey(key: 'tenant_id', array: $result['filters']);
	}//end testLeavesTheTenantOutWhenThereIsNone()

	/**
	 * The ids and the limit pass through unchanged, also when there are no ids.
	 *
	 * @return void
	 */
	public function testPassesIdsAndLimitThrough(): void {
		$query = new TenantScopedQuery(schema: 'learner', tenantId: 't');

		$result = $query->forIds(ids: [], limit: 0);

		$this->assertSame(expected: [], actual: $result['ids']);
		$this->assertSame(expected: 0, actual: $result['limit']);
	}//end testPassesIdsAndLimitThrough()
}//end class
