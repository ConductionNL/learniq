<?php

/**
 * Reads Learniq rows from OpenRegister as plain arrays.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/competency/spec.md#requirement-competencyattainment-is-a-declared-event-driven-per-learner-roll-up-never-a-timedjob
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Learniq\Service\ObjectRowReader;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\ObjectRowReader::class)]
class ObjectRowReaderTest extends TestCase {

	/**
	 * The mocked object service.
	 *
	 * @var MockObject&ObjectService
	 */
	private MockObject $objects;

	/**
	 * A reader over a mocked object service.
	 *
	 * @return ObjectRowReader
	 */
	private function reader(): ObjectRowReader {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);

		return new ObjectRowReader($this->objects);
	}//end reader()

	/**
	 * An entity that serialises to the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return JsonSerializable
	 */
	private function entity(array $row): JsonSerializable {
		return new class ($row) implements JsonSerializable {

			/**
			 * Hold the row.
			 *
			 * @param array<string, mixed> $row The row.
			 */
			public function __construct(private readonly array $row) {
			}//end __construct()

			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}//end jsonSerialize()
		};
	}//end entity()

	/**
	 * One row is read by id from the Learniq register and schema, and an empty id reads nothing.
	 *
	 * @return void
	 */
	public function testLoadReadsOneRowById(): void {
		$reader = $this->reader();
		$this->objects->expects($this->once())->method('findAll')->with(
			[
				'ids' => ['e1'],
				'filters' => ['register' => 'learniq', 'schema' => 'enrolment'],
				'limit' => 1,
			]
		)->willReturn([$this->entity(['id' => 'e1', 'lifecycle' => 'pending'])]);

		$this->assertSame(['id' => 'e1', 'lifecycle' => 'pending'], $reader->load('enrolment', 'e1'));
	}//end testLoadReadsOneRowById()

	/**
	 * A missing row or an empty id is null, and an empty id does not even ask OpenRegister.
	 *
	 * @return void
	 */
	public function testLoadGivesNullWhenThereIsNoRow(): void {
		$reader = $this->reader();
		$this->objects->expects($this->once())->method('findAll')->willReturn([]);

		$this->assertNull($reader->load('enrolment', 'gone'));
		$this->assertNull($reader->load('enrolment', ''));
	}//end testLoadGivesNullWhenThereIsNoRow()

	/**
	 * Rows are read with the register and schema first and the caller's filters added, as arrays.
	 *
	 * @return void
	 */
	public function testRowsAddTheFiltersToTheRegisterAndSchema(): void {
		$reader = $this->reader();
		$this->objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'learniq', 'schema' => 'enrolment', 'courseId' => 'c1']]
		)->willReturn([$this->entity(['id' => 'e1']), ['id' => 'e2']]);

		$this->assertSame([['id' => 'e1'], ['id' => 'e2']], $reader->rows('enrolment', ['courseId' => 'c1']));
	}//end testRowsAddTheFiltersToTheRegisterAndSchema()

	/**
	 * An array stays as it is, and an entity is serialised.
	 *
	 * @return void
	 */
	public function testToArrayKeepsArraysAndSerialisesEntities(): void {
		$reader = $this->reader();

		$this->assertSame(['a' => 1], $reader->toArray(['a' => 1]));
		$this->assertSame(['b' => 2], $reader->toArray($this->entity(['b' => 2])));
	}//end testToArrayKeepsArraysAndSerialisesEntities()
}//end class
