<?php

/**
 * Learniq ImportOrigin unit tests.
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
 * @spec openspec/specs/course-management/spec.md#requirement-every-course-package-import-produces-a-coursepackageimportreport-naming-every-resources-outcome
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\ImportOrigin;
use PHPUnit\Framework\TestCase;

/**
 * Where a course package import came from, as its import report names it.
 */
final class ImportOriginTest extends TestCase {

	/**
	 * The file, the importer, the moment and the tenant are each kept under their own name.
	 *
	 * @return void
	 */
	public function testTheFileImporterMomentAndTenantAreKeptApart(): void {
		$origin = new ImportOrigin(
			sourceFilename: 'biology-101.imscc',
			importedBy: 'ann',
			importedAt: '2026-12-30T10:00:00+00:00',
			tenantId: 'tenant-7'
		);

		self::assertSame(expected: 'biology-101.imscc', actual: $origin->sourceFilename);
		self::assertSame(expected: 'ann', actual: $origin->importedBy);
		self::assertSame(expected: '2026-12-30T10:00:00+00:00', actual: $origin->importedAt);
		self::assertSame(expected: 'tenant-7', actual: $origin->tenantId);
	}//end testTheFileImporterMomentAndTenantAreKeptApart()
}//end class
