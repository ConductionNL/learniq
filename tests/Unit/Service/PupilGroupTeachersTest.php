<?php

/**
 * Learniq PupilGroupTeachers unit tests.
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
 * @spec openspec/changes/excuse-reports-follow-the-pupils-group/specs/attendance/spec.md#requirement-an-absence-report-is-read-by-the-teachers-of-the-pupils-group-and-by-school-wide-staff
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\PupilGroupTeachers;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PupilGroupTeachers::forLearner().
 */
#[CoversClass(\OCA\Learniq\Service\PupilGroupTeachers::class)]
class PupilGroupTeachersTest extends TestCase {

	/**
	 * A report without a pupil has no group teachers and reads nothing.
	 *
	 * @return void
	 */
	public function testNoPupilHasNoTeachersAndReadsNothing(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');

		self::assertSame([], (new PupilGroupTeachers(objectService: $objectService))->forLearner(learnerId: ''));
	}//end testNoPupilHasNoTeachersAndReadsNothing()
}//end class
