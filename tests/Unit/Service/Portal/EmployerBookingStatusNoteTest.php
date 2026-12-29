<?php

/**
 * The one-line note under an employer's booking status.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\CourseDayLines;
use OCA\Learniq\Service\Portal\EmployerBookingStatusNote;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Portal\EmployerBookingStatusNote::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\CourseDayLines::class)]
class EmployerBookingStatusNoteTest extends TestCase {

	/**
	 * A booking with the given lifecycle, counts and request moment.
	 *
	 * @param string               $lifecycle   The lifecycle.
	 * @param array<string, int>   $counts      The counts (places, open, missing).
	 * @param string|null          $requestedAt When it was requested.
	 *
	 * @return array<string, mixed>
	 */
	private function booking(string $lifecycle, array $counts=[], ?string $requestedAt=null): array {
		return [
			'lifecycle' => $lifecycle,
			'counts' => ($counts + ['places' => 2, 'open' => 0, 'missing' => 0]),
			'requestedAt' => $requestedAt,
		];
	}//end booking()

	/**
	 * The note for a booking in the given status.
	 *
	 * @param string               $status  The employer-facing status.
	 * @param array<string, mixed> $booking The booking.
	 *
	 * @return string|null
	 */
	private function note(string $status, array $booking): ?string {
		return (new EmployerBookingStatusNote(new CourseDayLines()))->statusNote($status, $booking);
	}//end note()

	/**
	 * The note for a received booking requested at the given moment.
	 *
	 * @param string|null $requestedAt When it was requested.
	 *
	 * @return string|null
	 */
	private function received(?string $requestedAt): ?string {
		return $this->note('received', $this->booking('received', [], $requestedAt));
	}//end received()

	/**
	 * A booking waiting for the employer says how many names or birth dates are missing.
	 *
	 * @return void
	 */
	public function testAWaitingBookingNamesWhatIsMissing(): void {
		$this->assertSame('Vul de naam van 1 deelnemer in', $this->note('waiting-for-you', $this->booking('confirmed', ['open' => 1])));
		$this->assertSame('Vul de namen van 3 deelnemers in', $this->note('waiting-for-you', $this->booking('confirmed', ['open' => 3])));
		$this->assertSame('Geboortedatum van 1 deelnemer ontbreekt', $this->note('waiting-for-you', $this->booking('confirmed', ['missing' => 1])));
		$this->assertSame('Geboortedatum van 2 deelnemers ontbreekt', $this->note('waiting-for-you', $this->booking('confirmed', ['missing' => 2])));
	}//end testAWaitingBookingNamesWhatIsMissing()

	/**
	 * A confirmed booking says the place or places are fixed.
	 *
	 * @return void
	 */
	public function testAConfirmedBookingSaysThePlacesAreFixed(): void {
		$this->assertSame('De plek staat vast', $this->note('confirmed', $this->booking('confirmed', ['places' => 1])));
		$this->assertSame('De plekken staan vast', $this->note('confirmed', $this->booking('confirmed', ['places' => 3])));
	}//end testAConfirmedBookingSaysThePlacesAreFixed()

	/**
	 * A received booking promises confirmation two working days after the request, skipping the weekend.
	 *
	 * @return void
	 */
	public function testAReceivedBookingPromisesConfirmationInTwoWorkingDays(): void {
		$this->assertSame('Bevestiging uiterlijk woensdag 16 december', $this->received('2026-12-14T10:00:00+01:00'));
		$this->assertSame('Bevestiging uiterlijk dinsdag 22 december', $this->received('2026-12-18T16:00:00+01:00'));
		$this->assertNull($this->received(null));
		$this->assertNull($this->received('not a date'));
	}//end testAReceivedBookingPromisesConfirmationInTwoWorkingDays()

	/**
	 * A completed booking is finished, and any other lifecycle has no note.
	 *
	 * @return void
	 */
	public function testACompletedBookingIsFinishedAndOthersHaveNoNote(): void {
		$this->assertSame('Afgerond', $this->note('completed', $this->booking('completed')));
		$this->assertNull($this->note('cancelled', $this->booking('cancelled')));
	}//end testACompletedBookingIsFinishedAndOthersHaveNoNote()
}//end class
