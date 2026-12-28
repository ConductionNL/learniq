<?php

/**
 * Which stored rows the pupil page reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use JsonSerializable;
use OCA\Learniq\Service\Pupil\PupilWorkReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the work, late-mark and visit queries, over a store that ignores the filters.
 */
#[CoversClass(\OCA\Learniq\Service\Pupil\PupilWorkReader::class)]
class PupilWorkReaderTest extends TestCase {

	/**
	 * The queries sent, in order: config, rbac, multitenancy.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $queries = [];

	/**
	 * The rows read by id: id and schema.
	 *
	 * @var array<int, array{0: string, 1: string|null}>
	 */
	private array $finds = [];

	/**
	 * A reader whose store answers every query with the given rows.
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return PupilWorkReader
	 */
	private function reader(array $rows): PupilWorkReader {
		$this->queries = [];
		$this->finds   = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use ($rows): array {
				$this->queries[] = [$config, $_rbac, $_multitenancy];
				return $rows;
			}
		);
		// A row by its id: OpenRegister's find() throws when it is not there.
		$objectService->method('find')->willReturnCallback(
			function (string|int $id, ObjectFindOptions $options) use ($rows): ObjectEntity {
				$this->finds[] = [(string)$id, $options->schema];
				foreach ($rows as $row) {
					if (is_array($row) === true && (string)($row['id'] ?? '') === (string)$id) {
						$entity = $this->createMock(originalClassName: ObjectEntity::class);
						$entity->method('jsonSerialize')->willReturn($row);
						return $entity;
					}
				}

				throw new DoesNotExistException('not found');
			}
		);

		return new PupilWorkReader(objectService: $objectService);
	}//end reader()

	/**
	 * Visits are those of the asked placements; no placements reads nothing.
	 *
	 * @return void
	 */
	public function testVisitsOfThePlacements(): void {
		$reader = $this->reader([['id' => 'v1', 'bpvPlacementId' => 'pl-1'], ['id' => 'v2', 'bpvPlacementId' => 'pl-9']]);

		$this->assertSame([['id' => 'v1', 'bpvPlacementId' => 'pl-1']], $reader->visitsOf(placementIds: ['pl-1', '']));
		$this->assertSame(['register' => 'learniq', 'schema' => 'bpv-visit', 'bpvPlacementId' => ['pl-1']], $this->queries[0][0]['filters']);

		$this->queries = [];
		$this->assertSame([], $reader->visitsOf(placementIds: ['']));
		$this->assertSame([], $this->queries);
	}//end testVisitsOfThePlacements()

	/**
	 * Late marks are her rows with status late; another pupil's or another status are dropped.
	 *
	 * @return void
	 */
	public function testLateMarksOfKeepsHerLateRows(): void {
		$reader = $this->reader([
			['id' => 'a1', 'learnerId' => 'vera', 'status' => 'late'],
			['id' => 'a2', 'learnerId' => 'vera', 'status' => 'present'],
			['id' => 'a3', 'learnerId' => 'sem', 'status' => 'late'],
			['id' => 'a4', 'status' => 'late'],
		]);

		$this->assertSame([['id' => 'a1', 'learnerId' => 'vera', 'status' => 'late']], $reader->lateMarksOf(learnerId: 'vera'));
		$this->assertSame(['register' => 'learniq', 'schema' => 'attendance-record', 'learnerId' => 'vera', 'status' => 'late'], $this->queries[0][0]['filters']);
	}//end testLateMarksOfKeepsHerLateRows()

	/**
	 * Published assignments are read with the group bound and only published rows are kept.
	 *
	 * @return void
	 */
	public function testPublishedAssignmentsKeepsOnlyPublishedRows(): void {
		$reader = $this->reader([['id' => 'h1', 'lifecycle' => 'published'], ['id' => 'h2', 'lifecycle' => 'draft'], ['id' => 'h3']]);

		$this->assertSame([['id' => 'h1', 'lifecycle' => 'published']], $reader->publishedAssignments());
		$this->assertSame(['register' => 'learniq', 'schema' => 'assignment', 'lifecycle' => 'published'], $this->queries[0][0]['filters']);
		$this->assertSame(5000, $this->queries[0][0]['limit']);
	}//end testPublishedAssignmentsKeepsOnlyPublishedRows()

	/**
	 * Hand-ins are those on her profile or naming her; without a profile nothing is read.
	 *
	 * @return void
	 */
	public function testHandInsOfHerProfileOrNamingHer(): void {
		$reader = $this->reader([
			['id' => 'u1', 'learnerRef' => 'prof-vera'],
			['id' => 'u2', 'learnerRef' => 'prof-sem', 'learnerIds' => ['sem', 'vera']],
			['id' => 'u3', 'learnerRef' => 'prof-sem', 'learnerIds' => ['sem']],
			['id' => 'u4'],
		]);

		$this->assertSame(
			[['id' => 'u1', 'learnerRef' => 'prof-vera'], ['id' => 'u2', 'learnerRef' => 'prof-sem', 'learnerIds' => ['sem', 'vera']]],
			$reader->handInsOf(learnerId: 'vera', profileId: 'prof-vera')
		);
		$this->assertSame(['register' => 'learniq', 'schema' => 'submission', 'learnerRef' => 'prof-vera'], $this->queries[0][0]['filters']);

		$this->queries = [];
		$this->assertSame([], $reader->handInsOf(learnerId: 'vera', profileId: ''));
		$this->assertSame([], $this->queries);
	}//end testHandInsOfHerProfileOrNamingHer()
}//end class
