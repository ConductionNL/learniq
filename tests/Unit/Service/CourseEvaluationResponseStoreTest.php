<?php

/**
 * Tests for CourseEvaluationResponseStore: draft writes and deletes in the learniq register.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-evaluation-answering/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CourseEvaluationResponseStore;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CourseEvaluationResponseStore.
 */
#[CoversClass(\OCA\Learniq\Service\CourseEvaluationResponseStore::class)]
class CourseEvaluationResponseStoreTest extends TestCase {

	/**
	 * A saved draft is written unowned, unscoped by RBAC, into the response schema and its uuid returned.
	 *
	 * @return void
	 */
	public function testSaveDraftWritesIntoTheResponseSchemaAndReturnsTheUuid(): void {
		$captured = [];
		$objects  = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $_rbac=true) use (&$captured): ObjectEntity {
				$captured = ['object' => $object, 'options' => $options, 'rbac' => $_rbac];
				$entity   = new ObjectEntity();
				$entity->setUuid('resp-1');

				return $entity;
			}
		);

		$id = (new CourseEvaluationResponseStore(objectService: $objects))->saveDraft(['answers' => [1, 2]]);

		self::assertSame(['answers' => [1, 2]], $captured['object']);
		self::assertSame('learniq', $captured['options']->target->register);
		self::assertSame('course-evaluation-response', $captured['options']->target->schema);
		self::assertFalse($captured['rbac']);
		self::assertSame('resp-1', $id);
	}//end testSaveDraftWritesIntoTheResponseSchemaAndReturnsTheUuid()

	/**
	 * Removing a draft deletes that uuid from the response schema, outside RBAC.
	 *
	 * @return void
	 */
	public function testRemoveDraftDeletesTheUuidFromTheResponseSchema(): void {
		$captured = [];
		$objects  = $this->createMock(ObjectService::class);
		$objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac=true) use (&$captured): bool {
				$captured = ['deletion' => $deletion, 'rbac' => $_rbac];

				return true;
			}
		);

		(new CourseEvaluationResponseStore(objectService: $objects))->removeDraft('resp-9');

		self::assertSame('resp-9', $captured['deletion']->uuid);
		self::assertSame('learniq', $captured['deletion']->target->register);
		self::assertSame('course-evaluation-response', $captured['deletion']->target->schema);
		self::assertFalse($captured['rbac']);
	}//end testRemoveDraftDeletesTheUuidFromTheResponseSchema()
}//end class
