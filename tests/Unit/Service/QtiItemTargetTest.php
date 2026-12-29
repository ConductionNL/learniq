<?php

/**
 * Learniq QtiItemTarget unit tests.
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\QtiItemTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The import target holds the item bank and the tenant it is given.
 */
#[CoversClass(\OCA\Learniq\Service\QtiItemTarget::class)]
class QtiItemTargetTest extends TestCase {

	/**
	 * The item bank and tenant come back as given.
	 *
	 * @return void
	 */
	public function testHoldsItemBankAndTenant(): void {
		$target = new QtiItemTarget(itemBankId: 'bank-1', tenantId: 'tenant-1');

		$this->assertSame(expected: 'bank-1', actual: $target->itemBankId);
		$this->assertSame(expected: 'tenant-1', actual: $target->tenantId);
	}//end testHoldsItemBankAndTenant()

	/**
	 * Single-tenant mode passes an empty tenant, which is kept as empty.
	 *
	 * @return void
	 */
	public function testSingleTenantModeKeepsEmptyTenant(): void {
		$target = new QtiItemTarget(itemBankId: 'bank-2', tenantId: '');

		$this->assertSame(expected: '', actual: $target->tenantId);
	}//end testSingleTenantModeKeepsEmptyTenant()
}//end class
