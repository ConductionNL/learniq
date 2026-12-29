<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use Error;
use OCA\Learniq\Service\CoursePackage\OrganizationWalk;
use OCA\Learniq\Service\CoursePackage\PackageContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * OrganizationWalk holds the state of one walk over a manifest's organization.
 */
#[CoversClass(\OCA\Learniq\Service\CoursePackage\OrganizationWalk::class)]
class OrganizationWalkTest extends TestCase {

	/**
	 * A new walk has no Courses, no top-level Course and no report entries.
	 *
	 * @return void
	 */
	public function testANewWalkStartsEmpty(): void {
		$walk = new OrganizationWalk([], new PackageContext('/tmp/pkg', 'admin', 'tenant-1'));

		$this->assertSame([], $walk->courseIdByOrgId);
		$this->assertNull($walk->topCourseId);
		$this->assertSame([], $walk->entries);
	}

	/**
	 * The resources and the package given to the constructor are served back unchanged.
	 *
	 * @return void
	 */
	public function testItKeepsTheResourcesAndThePackageItWasGiven(): void {
		$resources = ['res-1' => ['type' => 'webcontent', 'href' => 'a.html']];
		$package   = new PackageContext('/tmp/pkg', 'admin', 'tenant-1');

		$walk = new OrganizationWalk($resources, $package);

		$this->assertSame($resources, $walk->resourcesById);
		$this->assertSame($package, $walk->package);
		$this->assertSame('tenant-1', $walk->package->tenantId);
	}

	/**
	 * The importer records Courses and entries on the walk, and they stay there.
	 *
	 * @return void
	 */
	public function testTheWalkAccumulatesCoursesAndEntries(): void {
		$walk = new OrganizationWalk([], new PackageContext('/tmp/pkg', 'admin', 'tenant-1'));

		$walk->courseIdByOrgId['org-1'] = 'course-1';
		$walk->topCourseId              = 'course-1';
		$walk->entries[]                = ['id' => 'org-1'];
		$walk->entries[]                = ['id' => 'res-1'];

		$this->assertSame(['org-1' => 'course-1'], $walk->courseIdByOrgId);
		$this->assertSame('course-1', $walk->topCourseId);
		$this->assertSame([['id' => 'org-1'], ['id' => 'res-1']], $walk->entries);
	}

	/**
	 * The resources and the package are fixed once the walk starts.
	 *
	 * @return void
	 */
	public function testTheResourcesAreReadOnly(): void {
		$walk = new OrganizationWalk([], new PackageContext('/tmp/pkg', 'admin', 'tenant-1'));

		$this->expectException(Error::class);
		$walk->resourcesById = ['res-1' => []];
	}
}
