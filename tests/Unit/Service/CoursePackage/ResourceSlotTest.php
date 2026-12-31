<?php

/**
 * Learniq ResourceSlot unit tests.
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

use OCA\Learniq\Service\CoursePackage\ResourceSlot;
use PHPUnit\Framework\TestCase;

/**
 * Where an imported course package resource lands: its course and, when it has one, its lesson slot.
 */
final class ResourceSlotTest extends TestCase {

	/**
	 * A resource with a lesson slot keeps its course, the lesson's order and the lesson's title.
	 *
	 * @return void
	 */
	public function testAResourceInALessonKeepsItsCourseAndLesson(): void {
		$resource = ['identifier' => 'res-3', 'type' => 'webcontent', 'href' => 'lesson-2/intro.html'];

		$slot = new ResourceSlot(resource: $resource, courseId: 'course-1', lessonOrder: 2, lessonTitle: 'Week 2');

		self::assertSame(expected: $resource, actual: $slot->resource);
		self::assertSame(expected: 'course-1', actual: $slot->courseId);
		self::assertSame(expected: 2, actual: $slot->lessonOrder);
		self::assertSame(expected: 'Week 2', actual: $slot->lessonTitle);
	}//end testAResourceInALessonKeepsItsCourseAndLesson()

	/**
	 * A resource without a lesson slot, or before its course is known, leaves those empty.
	 *
	 * @return void
	 */
	public function testAResourceWithoutALessonOrCourseLeavesThemEmpty(): void {
		$slot = new ResourceSlot(resource: ['identifier' => 'res-9'], courseId: null, lessonOrder: null, lessonTitle: null);

		self::assertNull(actual: $slot->courseId);
		self::assertNull(actual: $slot->lessonOrder);
		self::assertNull(actual: $slot->lessonTitle);
		self::assertSame(expected: ['identifier' => 'res-9'], actual: $slot->resource);
	}//end testAResourceWithoutALessonOrCourseLeavesThemEmpty()
}//end class
