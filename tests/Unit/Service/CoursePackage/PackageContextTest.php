<?php

/**
 * Learniq PackageContext unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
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
 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\PackageContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The package context holds the directory, the importing user and the tenant it is given.
 */
#[CoversClass(\OCA\Learniq\Service\CoursePackage\PackageContext::class)]
class PackageContextTest extends TestCase {

	/**
	 * The directory, the importing user and the tenant come back as given.
	 *
	 * @return void
	 */
	public function testHoldsDirectoryUserAndTenant(): void {
		$context = new PackageContext(dir: '/tmp/pkg', importedBy: 'teacher', tenantId: 'tenant-1');

		$this->assertSame(expected: '/tmp/pkg', actual: $context->dir);
		$this->assertSame(expected: 'teacher', actual: $context->importedBy);
		$this->assertSame(expected: 'tenant-1', actual: $context->tenantId);
	}//end testHoldsDirectoryUserAndTenant()

	/**
	 * Two contexts do not share values.
	 *
	 * @return void
	 */
	public function testContextsAreIndependent(): void {
		$first  = new PackageContext(dir: '/a', importedBy: 'u1', tenantId: 't1');
		$second = new PackageContext(dir: '/b', importedBy: 'u2', tenantId: '');

		$this->assertNotSame(expected: $first->dir, actual: $second->dir);
		$this->assertSame(expected: '', actual: $second->tenantId);
	}//end testContextsAreIndependent()

	/**
	 * The values cannot be changed after the context is built.
	 *
	 * @return void
	 */
	public function testContextIsReadOnly(): void {
		$context = new PackageContext(dir: '/tmp/pkg', importedBy: 'alice', tenantId: 'tenant-1');

		$this->expectException(exception: \Error::class);
		$context->tenantId = 'other';
	}//end testContextIsReadOnly()
}//end class
