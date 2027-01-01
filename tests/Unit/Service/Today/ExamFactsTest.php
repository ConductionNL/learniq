<?php

/**
 * The facts of the exam committee's First today rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#T3
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\ExamFacts;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ExamFacts.
 */
class ExamFactsTest extends TestCase {

	/**
	 * Tuesday 29 December 2026, noon.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-29 12:00:00');
	}//end now()

	/**
	 * The undecided objection past half its term counts; the one due first is named.
	 *
	 * @return void
	 */
	public function testObjectionPastHalfNamesTheOneDueFirst(): void {
		$objections = [
			['id' => 'late', 'lifecycle' => 'submitted', 'submittedAt' => '2026-11-01', 'decideBy' => '2027-01-30'],
			['id' => 'early', 'lifecycle' => 'examiner-responded', 'submittedAt' => '2026-12-01', 'decideBy' => '2026-12-31'],
			['id' => 'fresh', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-28', 'decideBy' => '2027-02-10'],
			['id' => 'decided', 'lifecycle' => 'decided', 'submittedAt' => '2026-11-01', 'decideBy' => '2026-11-20'],
		];

		$result = (new ExamFacts())->objectionPastHalf(objections: $objections, now: $this->now());

		$this->assertSame(expected: 2, actual: $result['count']);
		$this->assertSame(expected: 'early', actual: $result['objectionId']);
		$this->assertSame(expected: '2026-12-31', actual: $result['decideBy']);
		$this->assertTrue(condition: $result['responded']);
	}//end testObjectionPastHalfNamesTheOneDueFirst()

	/**
	 * Without a due objection, or without dates, nothing is reported.
	 *
	 * @return void
	 */
	public function testObjectionPastHalfIsEmptyWithoutDueObjections(): void {
		$objections = [['id' => 'undated', 'lifecycle' => 'submitted', 'submittedAt' => '', 'decideBy' => '2026-12-30']];

		$result = (new ExamFacts())->objectionPastHalf(objections: $objections, now: $this->now());

		$this->assertSame(expected: 0, actual: $result['count']);
		$this->assertSame(expected: '', actual: $result['objectionId']);
		$this->assertNull(actual: $result['decideBy']);
		$this->assertFalse(condition: $result['responded']);
	}//end testObjectionPastHalfIsEmptyWithoutDueObjections()

	/**
	 * A published, unestablished result graded before the cutoff of five working days waits; weekends do not count.
	 *
	 * @return void
	 */
	public function testResultsWaitingCountsResultsGradedBeforeFiveWorkingDays(): void {
		$results = [
			['examSittingId' => 's1', 'lifecycle' => 'published', 'establishedAt' => '', 'gradedAt' => '2026-12-21 10:00:00'],
			['examSittingId' => 's1', 'lifecycle' => 'published', 'establishedAt' => null, 'gradedAt' => '2026-12-18 10:00:00'],
			['examSittingId' => 's2', 'lifecycle' => 'published', 'gradedAt' => '2026-12-10 10:00:00'],
			['examSittingId' => 's3', 'lifecycle' => 'published', 'gradedAt' => '2026-12-22 10:00:00'],
			['examSittingId' => 's4', 'lifecycle' => 'published', 'establishedAt' => '2026-12-23', 'gradedAt' => '2026-12-01'],
			['examSittingId' => 's5', 'lifecycle' => 'draft', 'gradedAt' => '2026-12-01'],
			['examSittingId' => '', 'lifecycle' => 'published', 'gradedAt' => '2026-12-01'],
		];

		$result = (new ExamFacts())->resultsWaiting(results: $results, now: $this->now());

		$this->assertSame(expected: 3, actual: $result['count']);
		$this->assertSame(expected: 2, actual: $result['sittings']);
	}//end testResultsWaitingCountsResultsGradedBeforeFiveWorkingDays()

	/**
	 * The results per sitting carry the exam's trimmed title and come earliest sitting first.
	 *
	 * @return void
	 */
	public function testResultsPerSittingIsOrderedByStart(): void {
		$exam = [
			'results' => [
				['examSittingId' => 'late', 'lifecycle' => 'published'],
				['examSittingId' => 'early', 'lifecycle' => 'published'],
				['examSittingId' => 'early', 'lifecycle' => 'published'],
				['examSittingId' => 'early', 'lifecycle' => 'published', 'establishedAt' => '2026-12-01'],
			],
			'sittings' => [
				['id' => 'late', 'assessmentId' => 'e2', 'startsAt' => '2027-02-01T09:00'],
				['id' => 'early', 'assessmentId' => 'e1', 'startsAt' => '2027-01-10T09:00'],
			],
			'exams' => [
				['id' => 'e1', 'title' => '  Maths  '],
				['id' => 'e2', 'title' => 'Dutch'],
			],
		];

		$rows = (new ExamFacts())->resultsPerSitting(exam: $exam);

		$this->assertSame(
			expected: [
				['sittingId' => 'early', 'title' => 'Maths', 'startsAt' => '2027-01-10T09:00', 'results' => 2],
				['sittingId' => 'late', 'title' => 'Dutch', 'startsAt' => '2027-02-01T09:00', 'results' => 1],
			],
			actual: $rows
		);
	}//end testResultsPerSittingIsOrderedByStart()

	/**
	 * A sitting unknown to the sittings list gets an empty title and start.
	 *
	 * @return void
	 */
	public function testResultsPerSittingToleratesAnUnknownSitting(): void {
		$rows = (new ExamFacts())->resultsPerSitting(exam: ['results' => [['examSittingId' => 'x', 'lifecycle' => 'published']]]);

		$this->assertSame(
			expected: [['sittingId' => 'x', 'title' => '', 'startsAt' => '', 'results' => 1]],
			actual: $rows
		);
	}//end testResultsPerSittingToleratesAnUnknownSitting()

	/**
	 * The agenda lists only the items with rows, in agenda order, with the right states counted.
	 *
	 * @return void
	 */
	public function testAgendaListsItemsWithRows(): void {
		$open = [
			'objections' => [['lifecycle' => 'submitted'], ['lifecycle' => 'decided']],
			'results' => [
				['examSittingId' => 's', 'lifecycle' => 'published'],
				['examSittingId' => '', 'lifecycle' => 'published'],
			],
			'exemptions' => [['lifecycle' => 'in-assessment'], ['lifecycle' => 'submitted'], ['lifecycle' => 'granted']],
		];

		$this->assertSame(
			expected: [
				['key' => 'objections', 'count' => 1],
				['key' => 'results', 'count' => 1],
				['key' => 'exemptions', 'count' => 2],
			],
			actual: (new ExamFacts())->agenda(open: $open)
		);
		$this->assertSame(expected: [], actual: (new ExamFacts())->agenda(open: []));
	}//end testAgendaListsItemsWithRows()
}//end class
