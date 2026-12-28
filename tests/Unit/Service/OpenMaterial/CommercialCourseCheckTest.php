<?php

/**
 * Tests for CommercialCourseCheck: corporate or paid courses.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\OpenMaterial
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
 * @spec openspec/specs/open-learning-material/spec.md#scenario-non-commercial-material-is-flagged-in-a-paid-course
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\CommercialCourseCheck;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\OpenMaterial\CommercialCourseCheck::class)]
class CommercialCourseCheckTest extends TestCase {

	/**
	 * A course without an id has no fee items to read; a compulsory
	 * enrolment fee read as an entity makes the course commercial, a
	 * voluntary one does not.
	 *
	 * @return void
	 */
	public function testFeeItemsReadAsEntitiesDecide(): void {
		$fees = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config, bool $_rbac = true) use (&$fees): array {
				self::assertFalse($_rbac);
				self::assertSame(['register' => 'learniq', 'schema' => 'fee-item', 'linkedCourseId' => 'c-1'], $config['filters']);
				return $fees;
			}
		);
		$check = new CommercialCourseCheck(objectService: $objects);

		self::assertFalse($check->isCommercial(course: ['level' => 'mbo']));

		$fees = [OrEntityFactory::make(['kind' => 'course-enrolment', 'amount' => 250, 'voluntary' => true], 'fee-item')];
		self::assertFalse($check->isCommercial(course: ['id' => 'c-1']));

		$fees[] = OrEntityFactory::make(['kind' => 'course-enrolment', 'amount' => 250], 'fee-item');
		self::assertTrue($check->isCommercial(course: ['id' => 'c-1']));
	}//end testFeeItemsReadAsEntitiesDecide()
}//end class
