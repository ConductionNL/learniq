<?php

/**
 * The context a course package import runs in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\PackageContext;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PackageContext.
 */
class PackageContextTest extends TestCase {

	/**
	 * The context hands back the directory, the importing user and the tenant it was built with.
	 *
	 * @return void
	 */
	public function testContextKeepsItsThreeValues(): void {
		$context = new PackageContext(dir: '/tmp/pkg', importedBy: 'alice', tenantId: 'tenant-1');

		$this->assertSame(expected: '/tmp/pkg', actual: $context->dir);
		$this->assertSame(expected: 'alice', actual: $context->importedBy);
		$this->assertSame(expected: 'tenant-1', actual: $context->tenantId);
	}//end testContextKeepsItsThreeValues()

	/**
	 * The values cannot be changed after the context is built.
	 *
	 * @return void
	 */
	public function testContextIsReadOnly(): void {
		$context = new PackageContext(dir: '/tmp/pkg', importedBy: 'alice', tenantId: 'tenant-1');

		$this->expectException(\Error::class);
		$context->tenantId = 'other';
	}//end testContextIsReadOnly()
}//end class
