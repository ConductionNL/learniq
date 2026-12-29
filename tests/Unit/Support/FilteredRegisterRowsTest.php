<?php

/**
 * The filtered register rows trait: rows read without rights, as arrays, kept only when every filtered field matches exactly.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Support
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\FilteredRegisterRows;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FilteredRegisterRows::class)]
class FilteredRegisterRowsTest extends TestCase {

	/**
	 * A reader that uses the trait over the given object service.
	 *
	 * @param ObjectService $objects The object service the reader reads through.
	 *
	 * @return object
	 */
	private function reader(ObjectService $objects): object {
		return new class($objects) {
			use FilteredRegisterRows;

			private const REGISTER = 'learniq';

			/**
			 * Constructor.
			 *
			 * @param ObjectService $objectService The object service.
			 *
			 * @return void
			 */
			public function __construct(private readonly ObjectService $objectService) {
			}//end __construct()

			/**
			 * The rows, as the trait reads them.
			 *
			 * @param string               $schema  The schema slug.
			 * @param array<string, mixed> $filters The filters.
			 * @param list<string>         $ids     The ids.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function read(string $schema, array $filters, array $ids = []): array {
				return $this->rows(schema: $schema, filters: $filters, ids: $ids);
			}//end read()

			/**
			 * The non-empty string values of a key.
			 *
			 * @param array<int, array<string, mixed>> $rows The rows.
			 * @param string                           $key  The key.
			 *
			 * @return list<string>
			 */
			public function values(array $rows, string $key): array {
				return self::filledValues(rows: $rows, key: $key);
			}//end values()
		};
	}//end reader()

	/**
	 * The read is without rights and tenancy, asks for the schema and ids, and keeps rows that match the filters exactly.
	 *
	 * @return void
	 */
	public function testRowsAreReadWithoutRightsAndKeptOnlyWhenEveryFilterMatchesExactly(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'keuzedeel-choice', 'status' => 'open'], 'limit' => 5000, 'ids' => ['a', 'b']],
				false,
				false
			)
			->willReturn(
				[
					['id' => 'a', 'status' => 'open'],
					new class() implements \JsonSerializable {
						/**
						 * The row.
						 *
						 * @return array<string, mixed>
						 */
						public function jsonSerialize(): array {
							return ['id' => 'b', 'status' => 'open'];
						}//end jsonSerialize()
					},
					['id' => 'c', 'status' => 'closed'],
					['id' => 'd'],
				]
			);

		self::assertSame(
			expected: [['id' => 'a', 'status' => 'open'], ['id' => 'b', 'status' => 'open']],
			actual: $this->reader(objects: $objects)->read(schema: 'keuzedeel-choice', filters: ['status' => 'open'], ids: ['a', 'b'])
		);
	}//end testRowsAreReadWithoutRightsAndKeptOnlyWhenEveryFilterMatchesExactly()

	/**
	 * Without ids the read carries no ids key, and a filter value must match by type.
	 *
	 * @return void
	 */
	public function testNoIdsMeansNoIdsKeyAndAFilterMatchesByType(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'x', 'n' => 1], 'limit' => 5000], false, false)
			->willReturn([['n' => 1], ['n' => '1']]);

		self::assertSame(expected: [['n' => 1]], actual: $this->reader(objects: $objects)->read(schema: 'x', filters: ['n' => 1]));
	}//end testNoIdsMeansNoIdsKeyAndAFilterMatchesByType()

	/**
	 * The filled values keep only non-empty strings, in row order.
	 *
	 * @return void
	 */
	public function testFilledValuesKeepsNonEmptyStringsInRowOrder(): void {
		$objects = $this->createStub(originalClassName: ObjectService::class);

		self::assertSame(
			expected: ['x', 'z'],
			actual: $this->reader(objects: $objects)->values(rows: [['k' => 'x'], ['k' => ''], ['k' => 5], [], ['k' => 'z']], key: 'k')
		);
	}//end testFilledValuesKeepsNonEmptyStringsInRowOrder()
}//end class
