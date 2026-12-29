<?php

/**
 * The lines of a learner's overview of results.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\EnrolmentReads;
use OCA\Learniq\Service\Portal\ResultLines;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Portal\ResultLines::class)]
class ResultLinesTest extends TestCase {

	/**
	 * Her final grades and the names of their subjects.
	 *
	 * @var EnrolmentReads&MockObject
	 */
	private EnrolmentReads&MockObject $reads;

	/**
	 * Her words, returned as given.
	 *
	 * @var IL10N&MockObject
	 */
	private IL10N&MockObject $l10n;

	/**
	 * Build the reads that name a subject after its schema and id, and the words that echo themselves.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reads = $this->createMock(originalClassName: EnrolmentReads::class);
		$this->reads->method('name')->willReturnCallback(
			static fn (string $schema, string $id): string => ($schema . ':' . $id)
		);
		$this->l10n = $this->createMock(originalClassName: IL10N::class);
		$this->l10n->method('t')->willReturnArgument(0);
	}

	/**
	 * A grade is a line named after its course, with the words for the pass state.
	 *
	 * @return void
	 */
	public function testAGradeBecomesALineNamedAfterItsCourse(): void {
		$this->reads->method('finalGrades')->with(learnerRef: 'l1')->willReturn(
			[
				['courseId' => 'c1', 'programmeId' => 'p1', 'value' => '7.5', 'passed' => true],
				['courseId' => 'c2', 'programmeId' => 'p1', 'value' => 4, 'passed' => false],
			]
		);

		$lines = (new ResultLines(reads: $this->reads))->forEnrolment(
			enrolment: ['learnerRef' => 'l1', 'programmeId' => 'p1'],
			l10n: $this->l10n
		);

		$this->assertSame(
			expected: [
				['subject' => 'course:c1', 'value' => 7.5, 'passed' => true, 'passedText' => 'Achieved'],
				['subject' => 'course:c2', 'value' => 4.0, 'passed' => false, 'passedText' => 'Not achieved'],
			],
			actual: $lines
		);
	}

	/**
	 * A grade whose formula has not said passed or not has no pass text; a non-boolean passed counts as unsaid.
	 *
	 * @return void
	 */
	public function testAnUnsaidPassStateHasNoText(): void {
		$this->reads->method('finalGrades')->willReturn(
			[
				['courseId' => 'c1', 'value' => 6],
				['courseId' => 'c2', 'value' => 6, 'passed' => 'yes'],
			]
		);

		$lines = (new ResultLines(reads: $this->reads))->forEnrolment(enrolment: [], l10n: $this->l10n);

		$this->assertSame(expected: [null, null], actual: array_column($lines, 'passed'));
		$this->assertSame(expected: ['', ''], actual: array_column($lines, 'passedText'));
	}

	/**
	 * A grade of another programme is left out; one without a programme, or any grade when none is set, stays.
	 *
	 * @return void
	 */
	public function testOnlyGradesOfHerProgrammeStay(): void {
		$this->reads->method('finalGrades')->willReturn(
			[
				['courseId' => 'other', 'programmeId' => 'p2', 'value' => 8],
				['courseId' => 'own', 'programmeId' => 'p1', 'value' => 8],
				['courseId' => 'loose', 'value' => 8],
			]
		);

		$lines = (new ResultLines(reads: $this->reads))->forEnrolment(enrolment: ['programmeId' => 'p1'], l10n: $this->l10n);
		$this->assertSame(expected: ['course:loose', 'course:own'], actual: array_column($lines, 'subject'));

		$all = (new ResultLines(reads: $this->reads))->forEnrolment(enrolment: [], l10n: $this->l10n);
		$this->assertCount(expectedCount: 3, haystack: $all);
	}

	/**
	 * A grade without a course takes its programme's name, and the lines are sorted by subject.
	 *
	 * @return void
	 */
	public function testASubjectFallsBackToTheProgrammeAndLinesAreSorted(): void {
		$this->reads->method('finalGrades')->willReturn(
			[
				['courseId' => 'z', 'programmeId' => 'p1', 'value' => 6],
				['programmeId' => 'p1', 'value' => 6],
				['courseId' => 'a', 'programmeId' => 'p1', 'value' => 6],
			]
		);

		$lines = (new ResultLines(reads: $this->reads))->forEnrolment(enrolment: [], l10n: $this->l10n);

		$this->assertSame(expected: ['course:a', 'course:z', 'programme:p1'], actual: array_column($lines, 'subject'));
	}

	/**
	 * No grades give no lines.
	 *
	 * @return void
	 */
	public function testNoGradesGiveNoLines(): void {
		$this->reads->method('finalGrades')->willReturn([]);

		$this->assertSame(
			expected: [],
			actual: (new ResultLines(reads: $this->reads))->forEnrolment(enrolment: ['learnerRef' => 'l1'], l10n: $this->l10n)
		);
	}
}
