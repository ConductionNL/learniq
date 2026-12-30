<?php

/**
 * Learniq ResponseScoring unit tests.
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
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\ResponseScoring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scoring context holds the tenant and the per-item points it is given.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\ResponseScoring::class)]
class ResponseScoringTest extends TestCase {

	/**
	 * The tenant and the per-item points come back as given.
	 *
	 * @return void
	 */
	public function testHoldsTenantAndPoints(): void {
		$scoring = new ResponseScoring(tenantId: 'tenant-1', pointsByItemId: ['item-1' => 2, 'item-2' => 0.5]);

		$this->assertSame(expected: 'tenant-1', actual: $scoring->tenantId);
		$this->assertSame(expected: ['item-1' => 2, 'item-2' => 0.5], actual: $scoring->pointsByItemId);
	}//end testHoldsTenantAndPoints()

	/**
	 * An unknown tenant is the empty string and no overrides is an empty list.
	 *
	 * @return void
	 */
	public function testUnknownTenantAndNoOverrides(): void {
		$scoring = new ResponseScoring(tenantId: '', pointsByItemId: []);

		$this->assertSame(expected: '', actual: $scoring->tenantId);
		$this->assertSame(expected: [], actual: $scoring->pointsByItemId);
	}//end testUnknownTenantAndNoOverrides()
}//end class
