<?php

/**
 * Seeded action/group defaults for the course package actions.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-publishing-to-the-store-defaults-to-team-leads
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts which groups the seeded matrix names for package import and sharing.
 */
class StoreActionDefaultsSeedTest extends TestCase {

	/**
	 * The seeded groups of one action.
	 *
	 * @param string $action Action id.
	 *
	 * @return array<int, string>
	 */
	private function seededGroups(string $action): array {
		$file = (string)file_get_contents(filename: __DIR__ . '/../../../lib/actions.seed.json');
		$seed = json_decode(json: $file, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		self::assertArrayHasKey(key: $action, array: $seed['actions']);

		return $seed['actions'][$action];
	}//end seededGroups()

	/**
	 * Package import still names only admin, so a teacher's upload is refused.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-the-package-import-stays-with-administrators
	 */
	public function testPackageImportNamesOnlyAdmin(): void {
		self::assertSame(expected: ['admin'], actual: $this->seededGroups(action: 'course-package.import'));
		self::assertNotContains(needle: 'instructors', haystack: $this->seededGroups(action: 'course-package.import'));
	}//end testPackageImportNamesOnlyAdmin()

	/**
	 * Sharing names admin and team leads, never the instructors group.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-a-teacher-cannot-publish
	 */
	public function testSharingNamesAdminAndTeamLeadsOnly(): void {
		self::assertSame(expected: ['admin', 'team-leads'], actual: $this->seededGroups(action: 'course-package.share'));
		self::assertNotContains(needle: 'instructors', haystack: $this->seededGroups(action: 'course-package.share'));
	}//end testSharingNamesAdminAndTeamLeadsOnly()
}//end class
