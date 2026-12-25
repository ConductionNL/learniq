<?php

/**
 * RollCallSessionMarks unit tests: the marks of many lessons in one read.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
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

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use JsonSerializable;
use OCA\Learniq\Service\Attendance\RollCallSessionMarks;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One attendance-record read for every asked lesson, split per lesson and keyed by pupil.
 */
#[CoversClass(RollCallSessionMarks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Attendance\RollCallPagedRows::class)]
class RollCallSessionMarksTest extends TestCase {

	/**
	 * The marks of several lessons come from one IN read and land under their own lesson, a later row winning.
	 *
	 * @return void
	 */
	public function testMarksOfManyLessonsComeFromOneRead(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'm-4', 'sessionId' => 's-2', 'learnerId' => 'sami', 'status' => 'late'];
			}//end jsonSerialize()
		};
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'attendance-record', 'sessionId' => ['s-1', 's-2', 's-3']], 'limit' => 1000],
				false,
				false
			)
			->willReturn(
				[
					['id' => 'm-1', 'sessionId' => 's-1', 'learnerId' => 'vera', 'status' => 'present'],
					['id' => 'm-2', 'sessionId' => 's-1', 'learnerId' => 'vera', 'status' => 'ill'],
					['id' => 'm-3', 'sessionId' => 's-1', 'learnerId' => '', 'status' => 'present'],
					['id' => 'm-5', 'sessionId' => 's-9', 'learnerId' => 'noor', 'status' => 'present'],
					$entity,
					'not a row',
				]
			);

		$marks = (new RollCallSessionMarks(objectService: $objects))->marksOf(sessionIds: ['s-1', 's-2', 's-2', '', 's-3']);

		self::assertSame(
			expected: [
				's-1' => ['vera' => ['id' => 'm-2', 'sessionId' => 's-1', 'learnerId' => 'vera', 'status' => 'ill']],
				's-2' => ['sami' => ['uuid' => 'm-4', 'sessionId' => 's-2', 'learnerId' => 'sami', 'status' => 'late', 'id' => 'm-4']],
				'' => [],
				's-3' => [],
			],
			actual: $marks
		);
	}//end testMarksOfManyLessonsComeFromOneRead()

	/**
	 * No lesson asked, nothing read.
	 *
	 * @return void
	 */
	public function testNoLessonsReadsNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::never())->method('findAll');

		self::assertSame(expected: ['' => []], actual: (new RollCallSessionMarks(objectService: $objects))->marksOf(sessionIds: ['']));
		self::assertSame(expected: [], actual: (new RollCallSessionMarks(objectService: $objects))->marksOf(sessionIds: []));
	}//end testNoLessonsReadsNothing()
}//end class
