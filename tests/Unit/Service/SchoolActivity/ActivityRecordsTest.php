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

	/**
	 * A read pages past one page of 500 rows instead of cutting at the first page.
	 *
	 * @return void
	 */
	public function testARowsReadPagesPastOnePage(): void {
		$offsets = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = []) use (&$offsets): array {
				$offsets[] = $config['offset'];
				$total     = 1001;
				$rows      = [];
				for ($i = $config['offset']; $i < min($total, $config['offset'] + $config['limit']); $i++) {
					$rows[] = ['id' => 'r-' . $i];
				}

				return $rows;
			}
		);
		$records = new ActivityRecords($objects, $this->createMock(LoggerInterface::class));

		$rows = $records->rows(schema: ActivityRecords::SIGNUP);

		self::assertCount(1001, $rows);
		self::assertSame('r-1000', $rows[1000]['id']);
		self::assertSame([0, 500, 1000], $offsets);
	}//end testARowsReadPagesPastOnePage()

	/**
	 * The sign-ups of one activity are asked of the store by its keys only, and still filtered here.
	 *
	 * @return void
	 */
	public function testSignupsOfAsksOnlyThatActivity(): void {
		$configs = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = []) use (&$configs): array {
				$configs[] = $config;
				// A store that ignored the filter: the other activity's row must still be dropped.
				return [['id' => 's-1', 'activityRef' => 'schaak'], ['id' => 's-2', 'activityRef' => 'other']];
			}
		);
		$records = new ActivityRecords($objects, $this->createMock(LoggerInterface::class));

		$signups = $records->signupsOf(activity: ['id' => 'a-1', '@self' => ['slug' => 'schaak']]);

		self::assertSame([['id' => 's-1', 'activityRef' => 'schaak']], $signups);
		self::assertCount(1, $configs);
		self::assertSame(['a-1', 'schaak'], $configs[0]['filters']['activityRef']);
		self::assertSame(ActivityRecords::SIGNUP, $configs[0]['filters']['schema']);
	}//end testSignupsOfAsksOnlyThatActivity()

	/**
	 * An activity without any key has no sign-ups, without a read.
	 *
	 * @return void
	 */
	public function testAnActivityWithoutKeysHasNoSignups(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		self::assertSame([], (new ActivityRecords($objects, $this->createMock(LoggerInterface::class)))->signupsOf(activity: []));
	}//end testAnActivityWithoutKeysHasNoSignups()
}//end class
