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
use OCA\Learniq\Service\Pupil\PupilPageReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Pins the queries and the filtering, over a store that ignores the filters.
 *
 * @covers \OCA\Learniq\Service\Pupil\PupilPageReader
 * @uses   \OCA\Learniq\Service\Pupil\SupportLessonFollowed
 */
class PupilPageReaderTest extends TestCase {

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
	 * @return PupilPageReader
	 */
	private function reader(array $rows): PupilPageReader {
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

		return new PupilPageReader(objectService: $objectService);
	}//end reader()

	/**
	 * The profile is the one whose user id matches, read without per-object checks.
	 *
	 * @return void
	 */
	public function testProfileOfMatchesTheUserId(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * The serialisation.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'p-vera', 'ncUserId' => 'vera'];
			}//end jsonSerialize()
		};
		$reader = $this->reader([['ncUserId' => 'sem'], 'junk', $entity]);

		$this->assertSame(['uuid' => 'p-vera', 'ncUserId' => 'vera', 'id' => 'p-vera'], $reader->profileOf(learnerId: 'vera'));
		$this->assertSame(
			[[['filters' => ['register' => 'learniq', 'schema' => 'learner-profile', 'ncUserId' => 'vera'], 'limit' => 500], false, false]],
			$this->queries
		);
		$this->assertNull($reader->profileOf(learnerId: 'noor'));
	}//end testProfileOfMatchesTheUserId()

	/**
	 * A profile by id matches its id; an empty id reads nothing.
	 *
	 * @return void
	 */
	public function testProfileById(): void {
		$reader = $this->reader([['id' => 'other'], ['id' => 'fatima-uuid', 'fullName' => 'Fatima Hulstkamp']]);

		$this->assertSame(['id' => 'fatima-uuid', 'fullName' => 'Fatima Hulstkamp'], $reader->profileById(profileId: 'fatima-uuid'));
		$this->assertSame(expected: ['fatima-uuid', 'learner-profile'], actual: $this->finds[0]);
		$this->assertSame(expected: [], actual: $this->queries, message: 'never a findAll() filter on id');
		$this->assertNull($reader->profileById(profileId: 'missing'));

		$this->finds = [];
		$this->assertNull($reader->profileById(profileId: ''));
		$this->assertSame(expected: [], actual: $this->finds);
	}//end testProfileById()

	/**
	 * A row by id reads the asked schema and keeps only the row with that id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T4
	 */
	public function testById(): void {
		$reader = $this->reader(rows: [['id' => 'off-wia', 'name' => 'Wiskunde A'], ['id' => 'off-other']]);

		$this->assertSame(expected: ['id' => 'off-wia', 'name' => 'Wiskunde A'], actual: $reader->byId(schema: 'elective-offer', id: 'off-wia'));
		$this->assertSame(expected: ['off-wia', 'elective-offer'], actual: $this->finds[0]);
		$this->assertSame(expected: [], actual: $this->queries, message: 'never a findAll() filter on id');
		$this->assertNull(actual: $reader->byId(schema: 'elective-offer', id: 'missing'));

		$this->finds = [];
		$this->assertNull(actual: $reader->byId(schema: 'elective-offer', id: ''));
		$this->assertSame(expected: [], actual: $this->finds);
	}//end testById()

	/**
	 * The support lesson read: her coming sign-up and its offer make one row; none without a sign-up.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T4
	 */
	public function testSupportLessonOf(): void {
		$reader = $this->reader(rows: [
			['id' => 'su-1', 'learnerId' => 'noor', 'offerId' => 'off-wia', 'status' => 'signed-up', 'lessonStartsAt' => '2026-10-06T14:00:00+02:00'],
			['id' => 'off-wia', 'name' => 'Steunles wiskunde A', 'teacherName' => 'Meneer Demir'],
		]);

		$rows = $reader->supportLessonOf(learnerId: 'noor', today: '2026-10-05');

		$this->assertSame(expected: 'Steunles wiskunde A · Meneer Demir', actual: $rows[0]['name']);
		$this->assertSame(expected: 'elective-sign-up', actual: $this->queries[0][0]['filters']['schema']);
		$this->assertSame(expected: [], actual: $reader->supportLessonOf(learnerId: 'sem', today: '2026-10-05'));
	}//end testSupportLessonOf()

	/**
	 * A pupil's rows are only those whose learnerId is the pupil.
	 *
	 * @return void
	 */
	public function testOfPupilKeepsThePupilsRows(): void {
		$reader = $this->reader([['id' => 'f1', 'learnerId' => 'vera'], ['id' => 'f2', 'learnerId' => 'sem'], ['id' => 'f3']]);

		$this->assertSame([['id' => 'f1', 'learnerId' => 'vera']], $reader->ofPupil(schema: 'attendance-flag', learnerId: 'vera'));
		$this->assertSame(['register' => 'learniq', 'schema' => 'attendance-flag', 'learnerId' => 'vera'], $this->queries[0][0]['filters']);
	}//end testOfPupilKeepsThePupilsRows()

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
	 * A group's rows come keyed by pupil, through one IN query with the
	 * group's bound; a profile is matched on its user id, and rows of other
	 * pupils or without a pupil are dropped.
	 *
	 * @return void
	 */
	public function testOfPupilsKeysTheRowsByPupil(): void {
		$reader = $this->reader([
			['id' => 's1', 'learnerId' => 'vera'],
			['id' => 's2', 'learnerId' => 'sem'],
			['id' => 's3', 'learnerId' => 'lina'],
			['id' => 's4', 'learnerId' => 'vera'],
			['id' => 's5'],
		]);

		$this->assertSame(
			['vera' => [['id' => 's1', 'learnerId' => 'vera'], ['id' => 's4', 'learnerId' => 'vera']], 'lina' => [['id' => 's3', 'learnerId' => 'lina']]],
			$reader->ofPupils(schema: 'attendance-summary', learnerIds: ['vera', 'lina', ''])
		);
		$this->assertSame(
			[[['filters' => ['register' => 'learniq', 'schema' => 'attendance-summary', 'learnerId' => ['vera', 'lina']], 'limit' => 5000], false, false]],
			$this->queries
		);

		$profiles = $this->reader([['id' => 'p1', 'ncUserId' => 'vera'], ['id' => 'p2', 'learnerId' => 'vera']]);
		$this->assertSame(['vera' => [['id' => 'p1', 'ncUserId' => 'vera']]], $profiles->ofPupils(schema: 'learner-profile', learnerIds: ['vera'], field: 'ncUserId'));
		$this->assertSame('ncUserId', array_key_last($this->queries[0][0]['filters']));

		$this->queries = [];
		$this->assertSame([], $profiles->ofPupils(schema: 'learner-profile', learnerIds: ['']));
		$this->assertSame([], $this->queries);
	}//end testOfPupilsKeysTheRowsByPupil()

	/**
	 * A row's id is its id, else its uuid, else ''.
	 *
	 * @return void
	 */
	public function testIdOf(): void {
		$reader = $this->reader([]);

		$this->assertSame('a', $reader->idOf(row: ['id' => 'a', 'uuid' => 'b']));
		$this->assertSame('b', $reader->idOf(row: ['uuid' => 'b']));
		$this->assertSame('', $reader->idOf(row: ['id' => 7]));
		$this->assertSame('', $reader->idOf(row: []));
	}//end testIdOf()

	/**
	 * A row the store answers for an id that is not its own, or an empty
	 * row, is not the row asked for.
	 *
	 * @return void
	 */
	public function testByIdRefusesAnotherRowOrAnEmptyOne(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (string|int $id): ObjectEntity {
				$entity = $this->createMock(originalClassName: ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($id === 'off-empty' ? [] : ['id' => 'off-other', 'name' => 'Duits']);
				return $entity;
			}
		);
		$reader = new PupilPageReader(objectService: $objectService);

		$this->assertNull($reader->byId(schema: 'elective-offer', id: 'off-wia'));
		$this->assertNull($reader->byId(schema: 'elective-offer', id: 'off-empty'));
	}//end testByIdRefusesAnotherRowOrAnEmptyOne()

	/**
	 * Only scales whose kind is not numeric are named; a scale without a kind counts as numeric.
	 *
	 * @return void
	 */
	public function testNonNumericScaleIdsNamesOnlyTheOtherKinds(): void {
		$reader = $this->reader([['id' => 's1', 'kind' => 'numeric'], ['id' => 's2', 'kind' => 'letter'], ['id' => 's3'], ['uuid' => 's4', 'kind' => 'pass-fail']]);

		$this->assertSame(['s2', 's4'], $reader->nonNumericScaleIds());
		$this->assertSame(['register' => 'learniq', 'schema' => 'grade-scale'], $this->queries[0][0]['filters']);
		$this->assertSame(500, $this->queries[0][0]['limit']);
		$this->assertFalse($this->queries[0][1]);
		$this->assertFalse($this->queries[0][2]);
	}//end testNonNumericScaleIdsNamesOnlyTheOtherKinds()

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
