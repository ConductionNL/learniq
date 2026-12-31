<?php

/**
 * CourseTemplateObjects unit tests: removing an object a template run created.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Course
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Course;

use OCA\Learniq\Service\Course\CourseTemplateObjects;
use OCA\Learniq\Service\CoursePackage\CoursePackageObjectWriter;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A delete names the learniq register, the schema and the uuid, with access rules on.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
 */
#[CoversClass(CourseTemplateObjects::class)]
class CourseTemplateObjectsTest extends TestCase {

	public function testDeleteNamesTheLearniqRegisterSchemaAndUuidWithAccessRulesOn(): void {
		$objects = $this->createMock(ObjectService::class);
		$writer  = $this->createMock(CoursePackageObjectWriter::class);
		$objects->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true) {
				$this->assertSame('lesson', $deletion->target->schema);
				$this->assertSame('learniq', $deletion->target->register);
				$this->assertSame('lesson-42', $deletion->uuid);
				$this->assertTrue($_rbac, 'the caller\'s access rules apply');
				return true;
			}
		);

		(new CourseTemplateObjects($objects, $writer))->delete('lesson', 'lesson-42');
	}//end testDeleteNamesTheLearniqRegisterSchemaAndUuidWithAccessRulesOn()
}//end class
