<?php

/**
 * Learniq EmployerBookingStatusNote unit tests.
 *
 * The one-line note an employer reads under a booking: what they still have
 * to fill in, that the places are fixed, when the confirmation comes, or that
 * the booking is done.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\CourseDayLines;
use OCA\Learniq\Service\Portal\EmployerBookingStatusNote;
use PHPUnit\Framework\TestCase;

/**
 * The note per status and lifecycle of an employer's booking.
 *
 * @covers \OCA\Learniq\Service\Portal\EmployerBookingStatusNote
 */
final class EmployerBookingStatusNoteTest extends TestCase {

	/**
	 * Build the note with a day-lines helper that answers a fixed date.
	 *
	 * @param bool $hasRequestDate Whether the helper can read the requested date.
	 *
	 * @return EmployerBookingStatusNote The note under test.
	 */
	private function note(bool $hasRequestDate = true): EmployerBookingStatusNote {
		$lines = $this->createMock(CourseDayLines::class);
		$day = null;
		if ($hasRequestDate === true) {
			$day = new DateTimeImmutable('2026-12-07');
		}

		$lines->method('date')->willReturn($day);
		$lines->method('workingDaysAfter')->willReturn(new DateTimeImmutable('2026-12-09'));
		$lines->method('dayAndDate')->willReturn('woensdag 9 december');

		return new EmployerBookingStatusNote($lines);
	}//end note()

	/**
	 * A booking to build a note for.
	 *
	 * @param string $lifecycle The booking lifecycle.
	 * @param int    $open      Participants without a name.
	 * @param int    $missing   Participants without a birth date.
	 * @param int    $places    The number of places.
	 *
	 * @return array<string, mixed> The booking.
	 */
	private function booking(string $lifecycle, int $open = 0, int $missing = 0, int $places = 2): array {
		return [
			'lifecycle' => $lifecycle,
			'requestedAt' => '2026-12-07T09:00:00+01:00',
			'counts' => ['open' => $open, 'missing' => $missing, 'places' => $places],
		];
	}//end booking()

	/**
	 * A booking waiting for the employer asks for names first, in the singular or plural.
	 *
	 * @return void
	 */
	public function testWaitingAsksForTheNamesOfOpenParticipants(): void {
		$note = $this->note();

		$this->assertSame('Vul de naam van 1 deelnemer in', $note->statusNote(status: 'waiting-for-you', booking: $this->booking('received', open: 1)));
		$this->assertSame('Vul de namen van 3 deelnemers in', $note->statusNote(status: 'waiting-for-you', booking: $this->booking('received', open: 3)));
	}//end testWaitingAsksForTheNamesOfOpenParticipants()

	/**
	 * With every name in, a waiting booking asks for the missing birth dates.
	 *
	 * @return void
	 */
	public function testWaitingAsksForBirthDatesWhenNamesAreComplete(): void {
		$note = $this->note();

		$one = $this->booking('received', missing: 1);
		$four = $this->booking('received', missing: 4);

		$this->assertSame('Geboortedatum van 1 deelnemer ontbreekt', $note->statusNote(status: 'waiting-for-you', booking: $one));
		$this->assertSame('Geboortedatum van 4 deelnemers ontbreekt', $note->statusNote(status: 'waiting-for-you', booking: $four));
	}//end testWaitingAsksForBirthDatesWhenNamesAreComplete()

	/**
	 * A confirmed booking says its place or places are fixed.
	 *
	 * @return void
	 */
	public function testConfirmedSaysThePlacesAreFixed(): void {
		$note = $this->note();

		$this->assertSame('De plek staat vast', $note->statusNote(status: 'confirmed', booking: $this->booking('confirmed', places: 1)));
		$this->assertSame('De plekken staan vast', $note->statusNote(status: 'confirmed', booking: $this->booking('confirmed', places: 2)));
	}//end testConfirmedSaysThePlacesAreFixed()

	/**
	 * A received booking names the day the confirmation is due; without a readable date there is no note.
	 *
	 * @return void
	 */
	public function testReceivedNamesTheDayTheConfirmationIsDue(): void {
		$this->assertSame('Bevestiging uiterlijk woensdag 9 december', $this->note()->statusNote(status: 'received', booking: $this->booking('received')));
		$this->assertNull($this->note(hasRequestDate: false)->statusNote(status: 'received', booking: $this->booking('received')));
	}//end testReceivedNamesTheDayTheConfirmationIsDue()

	/**
	 * A completed booking says it is done, and any other lifecycle has no note.
	 *
	 * @return void
	 */
	public function testCompletedIsDoneAndOtherLifecyclesHaveNoNote(): void {
		$note = $this->note();

		$this->assertSame('Afgerond', $note->statusNote(status: 'completed', booking: $this->booking('completed')));
		$this->assertNull($note->statusNote(status: 'cancelled', booking: $this->booking('cancelled')));
	}//end testCompletedIsDoneAndOtherLifecyclesHaveNoNote()
}//end class
