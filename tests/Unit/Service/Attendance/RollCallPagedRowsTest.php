<?php
/**
 * Learniq RollCallPagedRows tests
 *
 * Every row of a schema whose field is one of the given values, read in
 * chunks of values and pages of rows.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\RollCallPagedRows;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the roll call's chunked and paged reads.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */
class RollCallPagedRowsTest extends TestCase {

	/**
	 * A short first page is one read, with the scope, the value filter and the cap, without an offset.
	 *
	 * @return void
	 */
	public function testShortPageIsOneReadWithoutAnOffset(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('findAll')->with(
			[
				'filters' => ['register' => 'learniq', 'schema' => 'lesson', 'cohortId' => ['c1', 'c2'], 'status' => 'open'],
				'limit'   => 3,
			],
			false,
			false
		)->willReturn([['id' => 1], ['id' => 2]]);

		$rows = (new RollCallPagedRows($objectService, 3))->read(
			scope: ['register' => 'learniq', 'schema' => 'lesson'],
			field: 'cohortId',
			values: ['c1', 'c2'],
			filters: ['status' => 'open']
		);

		$this->assertSame([['id' => 1], ['id' => 2]], $rows);
	}//end testShortPageIsOneReadWithoutAnOffset()

	/**
	 * A full page is followed by the next one at the next offset until a short page comes back.
	 *
	 * @return void
	 */
	public function testFullPageIsFollowedByTheNextOffset(): void {
		$offsets       = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$offsets): array {
				$offsets[] = ($config['offset'] ?? 0);
				return match (count($offsets)) {
					1 => ['a', 'b'],
					2 => ['c', 'd'],
					default => ['e'],
				};
			}
		);

		$rows = (new RollCallPagedRows($objectService, 2))->read(scope: [], field: 'cohortId', values: ['c1'], filters: []);

		$this->assertSame([0, 2, 4], $offsets);
		$this->assertSame(['a', 'b', 'c', 'd', 'e'], $rows);
	}//end testFullPageIsFollowedByTheNextOffset()

	/**
	 * More than 200 values are asked in chunks of 200, and every chunk starts again at its first page.
	 *
	 * @return void
	 */
	public function testValuesAreChunkedByTwoHundred(): void {
		$sizes         = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$sizes): array {
				$sizes[] = [count($config['filters']['cohortId']), array_key_exists('offset', $config)];
				return [];
			}
		);
		$values = array_map(static fn (int $number): string => 'c' . $number, range(1, 450));

		$rows = (new RollCallPagedRows($objectService, 10))->read(scope: [], field: 'cohortId', values: $values, filters: []);

		$this->assertSame([[200, false], [200, false], [50, false]], $sizes);
		$this->assertSame([], $rows);
	}//end testValuesAreChunkedByTwoHundred()

	/**
	 * Without values nothing is read.
	 *
	 * @return void
	 */
	public function testNoValuesMeansNoRead(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');

		$this->assertSame([], (new RollCallPagedRows($objectService, 5))->read(scope: [], field: 'x', values: [], filters: []));
	}//end testNoValuesMeansNoRead()
}//end class
