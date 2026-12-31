<?php

/**
 * Unit tests for HandInTally: the hand-in counters of the Marking rows on a teacher's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\HandInTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */
#[CoversClass(HandInTally::class)]
class HandInTallyTest extends TestCase {

	/**
	 * A fresh entry for one of the teacher's own assignments.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(): array {
		return ['assignment' => ['id' => 'a1'], 'handedIn' => 0, 'marked' => 0, 'today' => 0, 'asMarker' => false];
	}

	/**
	 * The tally context for teacher t1 on 28 December 2026.
	 *
	 * @param array<string, bool> $markedByHer Submissions she marked as second marker.
	 *
	 * @return array<string, mixed>
	 */
	private function context(array $markedByHer=[]): array {
		return [
			'uid'         => 't1',
			'now'         => new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('Europe/Amsterdam')),
			'markedByHer' => $markedByHer,
			'cohorts'     => ['c1' => ['id' => 'c1', 'name' => '3A']],
		];
	}

	/**
	 * Only her submitted marks count, keyed by submission id.
	 *
	 * @return void
	 */
	public function testMarkedByKeepsOnlyHerSubmittedMarks(): void {
		$marks = [
			['markerId' => 't1', 'lifecycle' => 'submitted', 'submissionId' => 's1'],
			['markerId' => 't1', 'lifecycle' => 'draft', 'submissionId' => 's2'],
			['markerId' => 't2', 'lifecycle' => 'submitted', 'submissionId' => 's3'],
		];

		$this->assertSame(['s1' => true], (new HandInTally())->markedBy(marks: $marks, uid: 't1'));
	}

	/**
	 * A teacher is named marker only for a non-empty uid in markerIds.
	 *
	 * @return void
	 */
	public function testNamesMarkerNeedsAUidInMarkerIds(): void {
		$tally = new HandInTally();

		$this->assertTrue($tally->namesMarker(submission: ['markerIds' => ['t1', 't2']], uid: 't1'));
		$this->assertFalse($tally->namesMarker(submission: ['markerIds' => ['t2']], uid: 't1'));
		$this->assertFalse($tally->namesMarker(submission: ['markerIds' => ['']], uid: ''));
		$this->assertFalse($tally->namesMarker(submission: [], uid: 't1'));
	}

	/**
	 * Handed-in, graded and arrived-today hand-ins are counted apart.
	 *
	 * @return void
	 */
	public function testCountSeparatesHandedInMarkedAndToday(): void {
		$submissions = [
			['id' => 's1', 'assignmentId' => 'a1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-28T08:00:00+01:00'],
			['id' => 's2', 'assignmentId' => 'a1', 'lifecycle' => 'late', 'submittedAt' => '2026-12-20T08:00:00+01:00'],
			['id' => 's3', 'assignmentId' => 'a1', 'lifecycle' => 'submitted', 'gradeEntryId' => 'g1', 'submittedAt' => '2026-12-28T09:00:00+01:00'],
			['id' => 's4', 'assignmentId' => 'a1', 'lifecycle' => 'returned', 'submittedAt' => '2026-12-27T09:00:00+01:00'],
			['id' => 's5', 'assignmentId' => 'a1', 'lifecycle' => 'draft', 'submittedAt' => '2026-12-28T09:00:00+01:00'],
		];

		$result = (new HandInTally())->count(mine: ['a1' => $this->entry()], open: [], submissions: $submissions, context: $this->context());

		$this->assertSame(4, $result['a1']['handedIn']);
		$this->assertSame(2, $result['a1']['marked']);
		$this->assertSame(1, $result['a1']['today']);
	}

	/**
	 * A hand-in without a usable submission date is not counted as today.
	 *
	 * @return void
	 */
	public function testMissingOrInvalidDateIsNotToday(): void {
		$submissions = [
			['id' => 's1', 'assignmentId' => 'a1', 'lifecycle' => 'submitted'],
			['id' => 's2', 'assignmentId' => 'a1', 'lifecycle' => 'submitted', 'submittedAt' => 'not a date'],
		];

		$result = (new HandInTally())->count(mine: ['a1' => $this->entry()], open: [], submissions: $submissions, context: $this->context());

		$this->assertSame(2, $result['a1']['handedIn']);
		$this->assertSame(0, $result['a1']['today']);
	}

	/**
	 * An open assignment becomes a marker row only when a hand-in names her marker.
	 *
	 * @return void
	 */
	public function testSecondMarkerRowAppearsOnlyWhenNamed(): void {
		$open        = ['a2' => ['id' => 'a2', 'cohortId' => 'c1']];
		$submissions = [
			['id' => 's1', 'assignmentId' => 'a2', 'lifecycle' => 'submitted', 'markerIds' => ['t1'], 'submittedAt' => '2026-12-28T08:00:00+01:00'],
			['id' => 's2', 'assignmentId' => 'a2', 'lifecycle' => 'submitted', 'markerIds' => ['t9']],
			['id' => 's3', 'assignmentId' => 'a3', 'lifecycle' => 'submitted', 'markerIds' => ['t1']],
		];

		$result = (new HandInTally())->count(mine: [], open: $open, submissions: $submissions, context: $this->context());

		$this->assertSame(['a2'], array_keys($result));
		$this->assertTrue($result['a2']['asMarker']);
		$this->assertSame(['id' => 'c1', 'name' => '3A'], $result['a2']['group']['cohort']);
		$this->assertSame(1, $result['a2']['handedIn']);
		$this->assertSame(1, $result['a2']['today']);
	}

	/**
	 * On a marker row, hand-ins that do not name her are skipped, and ones she marked count as marked.
	 *
	 * @return void
	 */
	public function testMarkerRowCountsOnlyHerHandInsAndHerMarks(): void {
		$open        = ['a2' => ['id' => 'a2', 'cohortId' => 'c1']];
		$submissions = [
			['id' => 's1', 'assignmentId' => 'a2', 'lifecycle' => 'submitted', 'markerIds' => ['t1']],
			['id' => 's2', 'assignmentId' => 'a2', 'lifecycle' => 'submitted', 'markerIds' => ['t1']],
			['id' => 's3', 'assignmentId' => 'a2', 'lifecycle' => 'submitted', 'markerIds' => ['t9']],
		];

		$result = (new HandInTally())->count(mine: [], open: $open, submissions: $submissions, context: $this->context(['s2' => true]));

		$this->assertSame(2, $result['a2']['handedIn']);
		$this->assertSame(1, $result['a2']['marked']);
	}
}
