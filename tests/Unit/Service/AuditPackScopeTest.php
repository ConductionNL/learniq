<?php

/**
 * Learniq audit pack scope tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Learniq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Error;
use OCA\Learniq\Service\AuditPackScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The tenant, regulation and period an audit pack is built for stay exactly as
 * given and cannot be changed afterwards.
 */
#[CoversClass(\OCA\Learniq\Service\AuditPackScope::class)]
class AuditPackScopeTest extends TestCase {

	/**
	 * Each part of the scope comes back as it was given.
	 *
	 * @return void
	 */
	public function testEachPartOfTheScopeComesBackAsGiven(): void {
		$scope = new AuditPackScope(
			tenantId: 'tenant-7',
			regulationSlug: 'gdpr',
			dateFrom: '2026-01-01T00:00:00+00:00',
			dateTo: '2026-06-30T23:59:59+00:00',
		);

		$this->assertSame('tenant-7', $scope->tenantId);
		$this->assertSame('gdpr', $scope->regulationSlug);
		$this->assertSame('2026-01-01T00:00:00+00:00', $scope->dateFrom);
		$this->assertSame('2026-06-30T23:59:59+00:00', $scope->dateTo);
	}//end testEachPartOfTheScopeComesBackAsGiven()

	/**
	 * A scope is read-only: changing the tenant after it was built fails.
	 *
	 * @return void
	 */
	public function testTheScopeCannotBeChangedAfterItIsBuilt(): void {
		$scope = new AuditPackScope(tenantId: 'tenant-7', regulationSlug: 'gdpr', dateFrom: '2026-01-01', dateTo: '2026-02-01');

		$this->expectException(Error::class);

		// @phpstan-ignore-next-line Writing a readonly property is the point of this test.
		$scope->tenantId = 'tenant-8';
	}//end testTheScopeCannotBeChangedAfterItIsBuilt()
}//end class
