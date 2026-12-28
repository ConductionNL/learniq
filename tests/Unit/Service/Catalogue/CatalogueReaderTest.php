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
}//end class
