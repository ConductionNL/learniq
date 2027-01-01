<?php

/**
 * Learniq PeerReviewNeed unit tests.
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
 *
 * @spec openspec/specs/assignments/spec.md#scenario-round-robin-allocates-the-configured-reviewer-count-while-excluding-self
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\PeerReviewNeed;
use PHPUnit\Framework\TestCase;

/**
 * What one submission still needs from the peer review allocation.
 */
final class PeerReviewNeedTest extends TestCase {

	/**
	 * The submission, its id, the reviewers still needed and the excluded reviewers are kept as given.
	 *
	 * @return void
	 */
	public function testANeedKeepsTheSubmissionTheCountAndTheExcludedReviewers(): void {
		$submission = ['id' => 'sub-1', 'learner' => 'ann', 'assignment' => 'essay-2'];

		$need = new PeerReviewNeed(submission: $submission, submissionId: 'sub-1', needed: 2, excluded: ['ann', 'bob']);

		self::assertSame(expected: $submission, actual: $need->submission);
		self::assertSame(expected: 'sub-1', actual: $need->submissionId);
		self::assertSame(expected: 2, actual: $need->needed);
		self::assertSame(expected: ['ann', 'bob'], actual: $need->excluded, message: 'the author is among the reviewers never picked');
	}//end testANeedKeepsTheSubmissionTheCountAndTheExcludedReviewers()

	/**
	 * A submission that needs nobody more and excludes nobody is still a need.
	 *
	 * @return void
	 */
	public function testANeedOfZeroWithNoExclusionsIsKept(): void {
		$need = new PeerReviewNeed(submission: [], submissionId: 'sub-2', needed: 0, excluded: []);

		self::assertSame(expected: 0, actual: $need->needed);
		self::assertSame(expected: [], actual: $need->excluded);
	}//end testANeedOfZeroWithNoExclusionsIsKept()
}//end class
