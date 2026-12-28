<?php

/**
 * Learniq ActivityRecords unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\SchoolActivity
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
 * @spec openspec/changes/archive/2026-11-29-school-activities-staff-side/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\SchoolActivity;

use OCA\Learniq\Service\SchoolActivity\ActivityRecords;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Edge cases of the portaliq row access: empty ids, odd `@self` blocks and non-row answers.
 */
#[CoversClass(\OCA\Learniq\Service\SchoolActivity\ActivityRecords::class)]
class ActivityRecordsTest extends TestCase {

	/**
	 * An empty id is no activity, without a read.
	 *
	 * @return void
	 */
	public function testAnEmptyIdIsNoActivity(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		self::assertNull((new ActivityRecords($objects, $this->createMock(LoggerInterface::class)))->activity(id: ''));
	}//end testAnEmptyIdIsNoActivity()

	/**
	 * A non-array `@self` is ignored; ids, uuids and slugs are collected once each, empties dropped.
	 *
	 * @return void
	 */
	public function testKeys(): void {
		$records = new ActivityRecords($this->createMock(ObjectService::class), $this->createMock(LoggerInterface::class));

		self::assertSame(['a-1', '7'], $records->keys(row: ['id' => 'a-1', 'uuid' => 7, '@self' => 'broken']));
		self::assertSame(
			['a-1', 'u-1', 'schaak'],
			$records->keys(row: ['id' => 'a-1', '@self' => ['id' => 'a-1', 'uuid' => 'u-1', 'slug' => 'schaak']])
		);
		self::assertSame([], $records->keys(row: ['id' => '', 'uuid' => ['x']]));
	}//end testKeys()

	/**
	 * Answers that are neither arrays nor serialisable are dropped from a read.
	 *
	 * @return void
	 */
	public function testNonRowAnswersAreDropped(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn([['id' => 'r-1'], 'not-a-row', 42]);
		$records = new ActivityRecords($objects, $this->createMock(LoggerInterface::class));

		self::assertSame([['id' => 'r-1']], $records->rows(schema: ActivityRecords::OFFER));
	}//end testNonRowAnswersAreDropped()
}//end class
