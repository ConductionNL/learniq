<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\ReviewPanelGate;
use OCA\Learniq\Service\AdmissionPanelReads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The gate refuses an admission decision the round's review panel has not reached.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-review-panel-decides-an-application-together
 */
#[CoversClass(\OCA\Learniq\Lifecycle\ReviewPanelGate::class)]
#[UsesClass(\OCA\Learniq\Lifecycle\ReviewPanelDecision::class)]
class ReviewPanelGateTest extends TestCase {

	/**
	 * Build the gate over a round and the advice rows of the application.
	 *
	 * @param array<string,mixed>|null       $round  The admissions round row, or null when it is missing.
	 * @param array<int,array<string,mixed>> $advice The advice rows on the application.
	 *
	 * @return array{0: ReviewPanelGate, 1: AdmissionPanelReads} The gate and its reads double.
	 */
	private function gate(?array $round, array $advice=[]): array {
		$reads = $this->createMock(originalClassName: AdmissionPanelReads::class);
		$reads->method('object')->willReturn($round);
		$reads->method('adviceOn')->willReturn($advice);

		return [new ReviewPanelGate(reads: $reads), $reads];
	}//end gate()

	/**
	 * A transition that is no panel decision is never refused and reads nothing.
	 *
	 * @return void
	 */
	public function testNonPanelActionIsAllowedWithoutReading(): void {
		[$gate, $reads] = $this->gate(round: ['panelMemberIds' => ['a']]);
		$reads->expects(self::never())->method('object');
		$reads->expects(self::never())->method('adviceOn');

		self::assertNull(actual: $gate->refusal(object: ['lifecycle' => 'placed'], action: 'promote'));
	}//end testNonPanelActionIsAllowedWithoutReading()

	/**
	 * A round that names no panel, or no round at all, leaves the decision open.
	 *
	 * @return void
	 */
	public function testRoundWithoutPanelAllowsTheDecision(): void {
		[$gate] = $this->gate(round: ['panelMemberIds' => []]);
		self::assertNull(actual: $gate->refusal(object: ['lifecycle' => 'placed'], action: 'place'));

		[$gate] = $this->gate(round: null);
		self::assertNull(actual: $gate->refusal(object: ['lifecycle' => 'rejected'], action: 'reject'));
	}//end testRoundWithoutPanelAllowsTheDecision()

	/**
	 * Missing advice is refused with the count of members who have advised.
	 *
	 * @return void
	 */
	public function testMissingAdviceIsRefused(): void {
		[$gate] = $this->gate(
			round: ['panelMemberIds' => ['a', 'b', 'c']],
			advice: [['memberId' => 'a', 'advice' => 'place']]
		);

		self::assertSame(
			expected: 'The review panel has not decided yet: 1 of 3 members gave their advice.',
			actual: $gate->refusal(object: ['lifecycle' => 'placed'], action: 'place')
		);
	}//end testMissingAdviceIsRefused()

	/**
	 * A decision the majority did not advise is refused.
	 *
	 * @return void
	 */
	public function testDecisionWithoutMajorityIsRefused(): void {
		[$gate] = $this->gate(
			round: ['panelMemberIds' => ['a', 'b']],
			advice: [
				['memberId' => 'a', 'advice' => 'place'],
				['memberId' => 'b', 'advice' => 'reject'],
			]
		);

		self::assertSame(
			expected: 'The review panel did not advise this decision: 1 of 2 members advised it.',
			actual: $gate->refusal(object: ['lifecycle' => 'placed'], action: 'place')
		);
	}//end testDecisionWithoutMajorityIsRefused()

	/**
	 * A decision the majority advised is allowed.
	 *
	 * @return void
	 */
	public function testDecisionWithMajorityIsAllowed(): void {
		[$gate] = $this->gate(
			round: ['panelMemberIds' => ['a', 'b', 'c']],
			advice: [
				['memberId' => 'a', 'advice' => 'waitlist'],
				['memberId' => 'b', 'advice' => 'waitlist'],
				['memberId' => 'c', 'advice' => 'reject'],
			]
		);

		self::assertNull(actual: $gate->refusal(object: ['lifecycle' => 'waitlisted'], action: 'waitlist'));
	}//end testDecisionWithMajorityIsAllowed()

	/**
	 * The round is read by the application's round id and the advice by its id, falling back to uuid.
	 *
	 * @return void
	 */
	public function testReadsRoundAndAdviceByTheApplicationIds(): void {
		$reads = $this->createMock(originalClassName: AdmissionPanelReads::class);
		$reads->expects(self::once())->method('object')
			->with('admissions-round', 'round-9')
			->willReturn(['panelMemberIds' => ['a']]);
		$reads->expects(self::once())->method('adviceOn')
			->with('id-5')
			->willReturn([['memberId' => 'a', 'advice' => 'reject']]);

		$gate = new ReviewPanelGate(reads: $reads);

		self::assertNull(actual: 
			$gate->refusal(
				object: ['admissionsRoundId' => 'round-9', 'id' => 'id-5', 'uuid' => 'uuid-7', 'lifecycle' => 'rejected'],
				action: 'reject'
			)
		);
	}//end testReadsRoundAndAdviceByTheApplicationIds()
}//end class
