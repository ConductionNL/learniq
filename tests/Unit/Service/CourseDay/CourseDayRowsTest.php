<?php

/**
 * CourseDayRows: the row reads every course-day service shares.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CourseDay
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-trainer-registers-attendance-per-part-of-the-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseDay;

use OCA\Learniq\Service\CourseDay\CourseDayRows;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\CourseDay\CourseDayRows::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
final class CourseDayRowsTest extends TestCase {

	/**
	 * The findAll() calls: [config, _rbac, _multitenancy].
	 *
	 * @var list<array{0: array, 1: mixed, 2: mixed}>
	 */
	private array $calls = [];

	/**
	 * A user of the trait over an ObjectService that answers $objects.
	 *
	 * @param list<mixed> $objects What findAll() answers.
	 *
	 * @return object The reader, with public one() and many().
	 */
	private function reader(array $objects): object {
		$service = $this->createMock(ObjectService::class);
		$service->method('findAll')->willReturnCallback(
			function (...$args) use ($objects): array {
				$this->calls[] = [$args[0], $args[1] ?? null, $args[2] ?? null];
				return $objects;
			}
		);

		return new class ($service) {
			use CourseDayRows;

			/**
			 * Constructor.
			 *
			 * @param ObjectService $objectService The store.
			 */
			public function __construct(private ObjectService $objectService) {
			}//end __construct()

			/**
			 * Expose one().
			 *
			 * @param string $schema The schema.
			 * @param string $id     The uuid.
			 *
			 * @return array|null
			 */
			public function readOne(string $schema, string $id): ?array {
				return $this->one(schema: $schema, id: $id);
			}//end readOne()

			/**
			 * Expose many().
			 *
			 * @param string $schema  The schema.
			 * @param array  $filters The filters.
			 *
			 * @return array
			 */
			public function readMany(string $schema, array $filters): array {
				return $this->many(schema: $schema, filters: $filters);
			}//end readMany()

			/**
			 * Expose manyIn().
			 *
			 * @param string       $schema The schema.
			 * @param string       $field  The grouping field.
			 * @param list<string> $values The wanted values.
			 *
			 * @return array
			 */
			public function readManyIn(string $schema, string $field, array $values): array {
				return $this->manyIn(schema: $schema, field: $field, values: $values);
			}//end readManyIn()
		};
	}//end reader()

	/**
	 * An empty id reads nothing and asks the store nothing.
	 *
	 * @return void
	 */
	public function testOneWithEmptyIdAsksNothing(): void {
		self::assertNull($this->reader(objects: [['id' => 'x']])->readOne(schema: 'session', id: ''));
		self::assertSame([], $this->calls);
	}//end testOneWithEmptyIdAsksNothing()

	/**
	 * one() asks for that id in the learniq register, unscoped, and returns the matching row.
	 *
	 * @return void
	 */
	public function testOneReturnsTheRowWithThatId(): void {
		$row = $this->reader(objects: [['id' => 'other'], ['id' => 'abc', 'name' => 'Day 1']])->readOne(schema: 'session', id: 'abc');

		self::assertSame(['id' => 'abc', 'name' => 'Day 1'], $row);
		self::assertSame(
			[['filters' => ['register' => 'learniq', 'schema' => 'session'], 'ids' => ['abc'], 'limit' => 1], false, false],
			$this->calls[0]
		);
	}//end testOneReturnsTheRowWithThatId()

	/**
	 * one() matches on uuid when the row has no id, and never returns a row with another id.
	 *
	 * @return void
	 */
	public function testOneMatchesUuidAndRefusesOtherRows(): void {
		self::assertSame(['uuid' => 'abc'], $this->reader(objects: [['uuid' => 'abc']])->readOne(schema: 's', id: 'abc'));
		self::assertNull($this->reader(objects: [['id' => 'not-abc']])->readOne(schema: 's', id: 'abc'));
	}//end testOneMatchesUuidAndRefusesOtherRows()

	/**
	 * many() re-checks every filter on the rows, whatever the store returned.
	 *
	 * @return void
	 */
	public function testManyKeepsOnlyRowsMatchingEveryFilter(): void {
		$rows = $this->reader(
			objects: [
				['id' => '1', 'sessionId' => 's1', 'part' => 'am'],
				['id' => '2', 'sessionId' => 's2', 'part' => 'am'],
				['id' => '3', 'sessionId' => 's1', 'part' => 'pm'],
				['id' => '4', 'part' => 'am'],
			]
		)->readMany(schema: 'attendance', filters: ['sessionId' => 's1', 'part' => 'am']);

		self::assertSame([['id' => '1', 'sessionId' => 's1', 'part' => 'am']], $rows);
		self::assertSame(
			[
				['filters' => ['register' => 'learniq', 'schema' => 'attendance', 'sessionId' => 's1', 'part' => 'am'], 'limit' => 500, 'offset' => 0],
				false,
				false,
			],
			$this->calls[0]
		);
	}//end testManyKeepsOnlyRowsMatchingEveryFilter()

	/**
	 * many() reads the next page while a page comes back full, so rows past the
	 * first 500 are not dropped, and stops after the first short page.
	 *
	 * @return void
	 */
	public function testManyReadsEveryPage(): void {
		$service = $this->createMock(ObjectService::class);
		$pages   = [
			array_map(static fn (int $i): array => ['id' => (string)$i, 'part' => 'am'], range(1, 500)),
			[['id' => '501', 'part' => 'am'], ['id' => '502', 'part' => 'pm']],
		];
		$service->method('findAll')->willReturnCallback(
			function (array $config) use (&$pages): array {
				$this->calls[] = [$config];
				return (array_shift($pages) ?? []);
			}
		);
		$reader = new class ($service) {
			use CourseDayRows;

			/**
			 * Constructor.
			 *
			 * @param ObjectService $objectService The store.
			 */
			public function __construct(private ObjectService $objectService) {
			}//end __construct()

			/**
			 * Expose many().
			 *
			 * @param string $schema  The schema.
			 * @param array  $filters The filters.
			 *
			 * @return array
			 */
			public function readMany(string $schema, array $filters): array {
				return $this->many(schema: $schema, filters: $filters);
			}//end readMany()
		};

		$rows = $reader->readMany(schema: 'attendance', filters: ['part' => 'am']);

		self::assertCount(501, $rows);
		self::assertSame('501', $rows[500]['id']);
		self::assertSame([0, 500], array_map(static fn (array $call): int => $call[0]['offset'], $this->calls));
	}//end testManyReadsEveryPage()

	/**
	 * A filter value is compared strictly.
	 *
	 * @return void
	 */
	public function testManyComparesStrictly(): void {
		$rows = $this->reader(objects: [['id' => '1', 'count' => 1]])->readMany(schema: 's', filters: ['count' => '1']);

		self::assertSame([], $rows);
	}//end testManyComparesStrictly()

	/**
	 * manyIn() reads all wanted values in one IN query, groups by the field, and gives every value a key.
	 *
	 * @return void
	 */
	public function testManyInGroupsRowsByFieldInOneQuery(): void {
		$groups = $this->reader(
			objects: [
				['id' => '1', 'cohortId' => 'a'],
				['id' => '2', 'cohortId' => 'b'],
				['id' => '3', 'cohortId' => 'a'],
				['id' => '4', 'cohortId' => 'zzz'],
			]
		)->readManyIn(schema: 'enrolment', field: 'cohortId', values: ['a', 'b', 'c']);

		self::assertSame(['a', 'b', 'c'], array_keys($groups));
		self::assertSame(['1', '3'], array_column($groups['a'], 'id'));
		self::assertSame(['2'], array_column($groups['b'], 'id'));
		self::assertSame([], $groups['c']);
		self::assertCount(1, $this->calls);
		self::assertSame(['a', 'b', 'c'], $this->calls[0][0]['filters']['cohortId']);
	}//end testManyInGroupsRowsByFieldInOneQuery()

	/**
	 * manyIn() splits a long id list into chunks of 50, one query each.
	 *
	 * @return void
	 */
	public function testManyInChunksLongIdLists(): void {
		$values = array_map(static fn (int $i): string => 'c' . $i, range(1, 120));
		$groups = $this->reader(objects: [])->readManyIn(schema: 's', field: 'cohortId', values: $values);

		self::assertCount(120, $groups);
		self::assertCount(3, $this->calls);
		self::assertCount(20, $this->calls[2][0]['filters']['cohortId']);
		self::assertSame(0, $this->calls[0][0]['offset']);
	}//end testManyInChunksLongIdLists()
}//end class
