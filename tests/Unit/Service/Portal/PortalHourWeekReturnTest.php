<?php

/**
 * An employer sends an hours week back with a question about one of its days.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PortalHourWeekReturn;
use OCA\Learniq\Service\Portal\PortalOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Portal\PortalHourWeekReturn::class)]
#[UsesClass(\OCA\Learniq\Service\HourDayLines::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\PortalOutcome::class)]
class PortalHourWeekReturnTest extends TestCase {

	/**
	 * A week with two days.
	 *
	 * @return array<string, mixed>
	 */
	private function week(): array {
		return ['days' => [['date' => '2026-12-14', 'minutes' => 480], ['date' => '2026-12-15', 'minutes' => 450]]];
	}//end week()

	/**
	 * The status and reason of a refusal.
	 *
	 * @param mixed $outcome The value returned.
	 *
	 * @return array{0: int, 1: ?string}
	 */
	private function refusal(mixed $outcome): array {
		$this->assertInstanceOf(PortalOutcome::class, $outcome);

		return [$outcome->status, $outcome->reason];
	}//end refusal()

	/**
	 * Approving a week, or answering without sending it back, asks for no return.
	 *
	 * @return void
	 */
	public function testNothingIsReturnedUnlessAsked(): void {
		$return = new PortalHourWeekReturn();

		$this->assertNull($return->returnFor($this->week(), []));
		$this->assertNull($return->returnFor($this->week(), ['outcome' => 'approved', 'hoursApproved' => 38]));
		$this->assertNull($return->returnFor(['days' => []], ['hoursApproved' => 0]));
	}//end testNothingIsReturnedUnlessAsked()

	/**
	 * Returning a week needs a question, and a week with days also needs the day it is about.
	 *
	 * @return void
	 */
	public function testAReturnNeedsAQuestionAndADay(): void {
		$return = new PortalHourWeekReturn();

		$noQuestion = $return->returnFor($this->week(), ['outcome' => 'returned', 'returnedDate' => '2026-12-14']);
		$noDay = $return->returnFor($this->week(), ['outcome' => 'returned', 'question' => 'Why 8 hours?']);

		$this->assertSame([422, 'return-incomplete'], $this->refusal($noQuestion));
		$this->assertSame([422, 'return-incomplete'], $this->refusal($noDay));
		$this->assertSame('return_needs_day_and_question', $noDay->body['error']);
	}//end testAReturnNeedsAQuestionAndADay()

	/**
	 * The question is attached to the named day only.
	 *
	 * @return void
	 */
	public function testTheQuestionIsAttachedToTheNamedDay(): void {
		$result = (new PortalHourWeekReturn())->returnFor(
			$this->week(),
			['outcome' => 'returned', 'question' => ' Why 8 hours? ', 'returnedDate' => '2026-12-15']
		);

		$this->assertSame(
			[
				'days' => [
					['date' => '2026-12-14', 'minutes' => 480],
					['date' => '2026-12-15', 'minutes' => 450, 'returnedQuestion' => 'Why 8 hours?'],
				],
				'question' => 'Why 8 hours?',
				'date' => '2026-12-15',
			],
			$result
		);
	}//end testTheQuestionIsAttachedToTheNamedDay()

	/**
	 * A day that is not in the week is refused.
	 *
	 * @return void
	 */
	public function testADayOutsideTheWeekIsRefused(): void {
		$result = (new PortalHourWeekReturn())->returnFor(
			$this->week(),
			['outcome' => 'returned', 'question' => 'Why?', 'returnedDate' => '2026-12-21']
		);

		$this->assertSame([422, 'return-day-unknown'], $this->refusal($result));
	}//end testADayOutsideTheWeekIsRefused()

	/**
	 * Approving no hours at all on a week with days returns it, and a week without days needs only a question.
	 *
	 * @return void
	 */
	public function testZeroApprovedHoursReturnsTheWeek(): void {
		$return = new PortalHourWeekReturn();

		$zero = $return->returnFor($this->week(), ['hoursApproved' => 0, 'question' => 'Nothing?', 'returnedDate' => '2026-12-14']);
		$bare = $return->returnFor(['days' => []], ['outcome' => 'returned', 'question' => 'Why?']);

		$this->assertSame('2026-12-14', $zero['date']);
		$this->assertSame(['days' => null, 'question' => 'Why?', 'date' => ''], $bare);
	}//end testZeroApprovedHoursReturnsTheWeek()
}//end class
