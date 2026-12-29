<?php

/**
 * PeerReviewRotation: the state of one allocation run over an Assignment's Submissions.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use Error;
use OCA\Learniq\Service\PeerReviewRotation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PeerReviewRotation::class)]
final class PeerReviewRotationTest extends TestCase {

	/**
	 * A rotation over three reviewers with two reviewers per submission.
	 *
	 * @return PeerReviewRotation
	 */
	private function rotation(): PeerReviewRotation {
		return new PeerReviewRotation(assignmentId: 'a-1', pool: ['p1', 'p2', 'p3'], reviewersPerSub: 2);
	}//end rotation()

	/**
	 * The rotation keeps the assignment, the pool and the reviewer count it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsTheAssignmentThePoolAndTheReviewerCount(): void {
		$rotation = $this->rotation();

		$this->assertSame(expected: 'a-1', actual: $rotation->assignmentId);
		$this->assertSame(expected: ['p1', 'p2', 'p3'], actual: $rotation->pool);
		$this->assertSame(expected: 2, actual: $rotation->reviewersPerSub);
	}//end testItKeepsTheAssignmentThePoolAndTheReviewerCount()

	/**
	 * The pool cursor starts at the first position and moves as the run advances.
	 *
	 * @return void
	 */
	public function testTheCursorStartsAtZeroAndCanAdvance(): void {
		$rotation = $this->rotation();

		$this->assertSame(expected: 0, actual: $rotation->cursor);

		$rotation->cursor += 2;

		$this->assertSame(expected: 2, actual: $rotation->cursor);
	}//end testTheCursorStartsAtZeroAndCanAdvance()

	/**
	 * Two runs do not share a cursor.
	 *
	 * @return void
	 */
	public function testRunsDoNotShareACursor(): void {
		$first  = $this->rotation();
		$second = $this->rotation();

		$first->cursor = 5;

		$this->assertSame(expected: 0, actual: $second->cursor);
	}//end testRunsDoNotShareACursor()

	/**
	 * The pool cannot be replaced once the run has started.
	 *
	 * @return void
	 */
	public function testThePoolCannotBeReplaced(): void {
		$rotation = $this->rotation();

		$this->expectException(exception: Error::class);

		$rotation->pool = ['other'];
	}//end testThePoolCannotBeReplaced()
}//end class
