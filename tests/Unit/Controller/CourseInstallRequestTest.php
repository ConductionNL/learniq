<?php

/**
 * Tests for CourseInstallRequest.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/specs/course-management/spec.md#requirement-installing-a-shared-course-creates-an-independent-copy-that-keeps-the-credit
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CourseInstallRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Controller\CourseInstallRequest::class)]
class CourseInstallRequestTest extends TestCase {

	/**
	 * The request carries the shared course's slug and the installing user, unchanged.
	 *
	 * @return void
	 */
	public function testItCarriesTheSlugAndTheUser(): void {
		$request = new CourseInstallRequest(slug: 'veilig-werken', userId: 'teacher-1');

		self::assertSame('veilig-werken', $request->slug);
		self::assertSame('teacher-1', $request->userId);
	}//end testItCarriesTheSlugAndTheUser()
}//end class
