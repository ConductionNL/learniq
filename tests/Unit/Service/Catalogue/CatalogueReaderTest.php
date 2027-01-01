<?php

/**
 * Unit tests for CatalogueReader's reading of a learner's enrolments.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Catalogue;

use OCA\Learniq\Service\Catalogue\CatalogueReader;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A learner's enrolments keyed by course: a live one wins, an unreadable row
 * reads as an empty one, and no learner reads nothing.
 */
#[CoversClass(\OCA\Learniq\Service\Catalogue\CatalogueReader::class)]
class CatalogueReaderTest extends TestCase {

	/**
	 * Without a learner nothing is read and there are no enrolments.
	 *
	 * @return void
	 */
	public function testNoLearnerHasNoEnrolments(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		self::assertSame([], (new CatalogueReader(objects: $objects))->enrolmentsByCourse(userId: ''));
	}//end testNoLearnerHasNoEnrolments()

	/**
	 * A live enrolment is kept over a later withdrawn one for the same course;
	 * a row that is no array reads as an empty one.
	 *
	 * @return void
	 */
	public function testALiveEnrolmentWinsOverALaterPastOne(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())
			->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'enrolment', 'learnerId' => 'sanne'], 'limit' => 1000],
				false
			)
			->willReturn([
				['id' => 'e-1', 'courseId' => 'c-1', 'lifecycle' => 'active', 'source' => 'self', 'progressPercent' => 40],
				['id' => 'e-2', 'courseId' => 'c-1', 'lifecycle' => 'withdrawn', 'source' => 'self'],
				'not-a-row',
			]);

		self::assertSame(
			[
				'c-1' => ['id' => 'e-1', 'lifecycle' => 'active', 'source' => 'self', 'progressPercent' => 40.0],
				'' => ['id' => '', 'lifecycle' => '', 'source' => '', 'progressPercent' => 0.0],
			],
			(new CatalogueReader(objects: $objects))->enrolmentsByCourse(userId: 'sanne')
		);
	}//end testALiveEnrolmentWinsOverALaterPastOne()

	/**
	 * The catalogue lists the programmes first and the courses after them in one `entries` list, beside the two lists.
	 *
	 * @return void
	 */
	public function testEntriesListsProgrammesBeforeCourses(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				return match ($config['filters']['schema']) {
					'course' => [['id' => 'c-1', 'name' => 'Algebra', 'selfEnrolment' => 'open']],
					'programme' => [['id' => 'p-1', 'name' => 'Sciences', 'selfEnrolment' => 'on-request', 'courseIds' => ['c-1']]],
					default => [],
				};
			}
		);

		$result = (new CatalogueReader(objects: $objects))->entries(userId: 'sanne');

		self::assertSame(expected: ['p-1', 'c-1'], actual: array_column($result['entries'], 'id'));
		self::assertSame(expected: ['programme', 'course'], actual: array_column($result['entries'], 'kind'));
		self::assertSame(expected: ['p-1'], actual: array_column($result['programmes'], 'id'));
		self::assertSame(expected: ['c-1'], actual: array_column($result['courses'], 'id'));
		self::assertNull(actual: $result['entries'][1]['enrolment']);
	}//end testEntriesListsProgrammesBeforeCourses()
}//end class
