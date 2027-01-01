<?php
/**
 * Learniq CoursePlaces tests
 *
 * How many places a course date has left, and the words a course row shows
 * about them.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-course-row-says-how-many-places-are-left
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\CoursePlaces;
use OCA\Learniq\Portal\PublicIndexReads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the places left on a course date.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-course-row-says-how-many-places-are-left
 */
#[CoversClass(CoursePlaces::class)]
class CoursePlacesTest extends TestCase {

	/**
	 * A CoursePlaces over fixed bookings and enrolments; words echo their input.
	 *
	 * @param array<int, array<string, mixed>> $bookings   The course-booking rows.
	 * @param array<int, array<string, mixed>> $enrolments The enrolment rows.
	 *
	 * @return CoursePlaces
	 */
	private function places(array $bookings=[], array $enrolments=[]): CoursePlaces {
		$reads = $this->createMock(PublicIndexReads::class);
		$reads->method('rows')->willReturnCallback(
			static fn (string $schema, string $namespace, array $filters=[]): array => match ($schema) {
				'course-booking' => $bookings,
				'enrolment'      => $enrolments,
				default          => [],
			}
		);
		$reads->method('word')->willReturnCallback(
			static fn (string $text, array $args=[]): string => vsprintf($text, $args)
		);

		return new CoursePlaces($reads);
	}//end places()

	/**
	 * Received and confirmed bookings hold their participant count per cohort.
	 *
	 * @return void
	 */
	public function testTakenSumsLiveBookingsPerCohort(): void {
		$taken = $this->places(
			bookings: [
				['lifecycle' => 'received', 'cohortId' => 'c1', 'participantCount' => 4],
				['lifecycle' => 'confirmed', 'cohortId' => 'c1', 'participantCount' => 2],
				['lifecycle' => 'confirmed', 'cohortId' => 'c2', 'participantCount' => 5],
			]
		)->taken('ns');

		$this->assertSame(['c1' => 6, 'c2' => 5], $taken);
	}//end testTakenSumsLiveBookingsPerCohort()

	/**
	 * Cancelled bookings and negative counts give no places away.
	 *
	 * @return void
	 */
	public function testTakenIgnoresDeadBookingsAndClampsNegativeCounts(): void {
		$taken = $this->places(
			bookings: [
				['lifecycle' => 'cancelled', 'cohortId' => 'c1', 'participantCount' => 9],
				['lifecycle' => 'confirmed', 'cohortId' => 'c1', 'participantCount' => -3],
				['cohortId' => 'c1', 'participantCount' => 7],
			]
		)->taken('ns');

		$this->assertSame(['c1' => 0], $taken);
	}//end testTakenIgnoresDeadBookingsAndClampsNegativeCounts()

	/**
	 * A live enrolment without a booking holds one place; one with a booking is
	 * already counted through the booking; a dead one holds nothing.
	 *
	 * @return void
	 */
	public function testTakenCountsOnlyLooseLiveEnrolments(): void {
		$taken = $this->places(
			bookings: [['lifecycle' => 'confirmed', 'cohortId' => 'c1', 'participantCount' => 3]],
			enrolments: [
				['lifecycle' => 'pending', 'cohortId' => 'c1'],
				['lifecycle' => 'active', 'cohortId' => 'c2', 'bookingRef' => ''],
				['lifecycle' => 'active', 'cohortId' => 'c1', 'bookingRef' => 'b1'],
				['lifecycle' => 'withdrawn', 'cohortId' => 'c1'],
			]
		)->taken('ns');

		$this->assertSame(['c1' => 4, 'c2' => 1], $taken);
	}//end testTakenCountsOnlyLooseLiveEnrolments()

	/**
	 * Nothing booked means nothing taken.
	 *
	 * @return void
	 */
	public function testTakenIsEmptyWithoutRows(): void {
		$this->assertSame([], $this->places()->taken('ns'));
	}//end testTakenIsEmptyWithoutRows()

	/**
	 * Places left are capacity minus taken, never below zero; no capacity, no number.
	 *
	 * @return void
	 */
	public function testLeftSubtractsAndNeverGoesNegative(): void {
		$places = $this->places();

		$this->assertSame(7, $places->left(10, 3));
		$this->assertSame(0, $places->left(10, 10));
		$this->assertSame(0, $places->left(4, 9));
		$this->assertNull($places->left(null, 2));
		$this->assertNull($places->left('12', 2));
	}//end testLeftSubtractsAndNeverGoesNegative()

	/**
	 * The note under a row, from no capacity to plenty.
	 *
	 * @return void
	 */
	public function testNoteWordsEachBand(): void {
		$places = $this->places();

		$this->assertSame([], $places->note(null));
		$this->assertSame(['note' => 'Full', 'noteTone' => 'warning'], $places->note(0));
		$this->assertSame(['note' => 'One place left', 'noteTone' => 'warning'], $places->note(1));
		$this->assertSame(['note' => '2 places left', 'noteTone' => 'warning'], $places->note(2));
		$this->assertSame(['note' => '3 places left', 'noteTone' => 'warning'], $places->note(3));
		$this->assertSame(['note' => '4 places free', 'noteTone' => 'positive'], $places->note(4));
	}//end testNoteWordsEachBand()

	/**
	 * A course day with 4 places and a booking for 3 has one place left; one with 6 places and no booking has six.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-the-academys-next-course-days
	 */
	public function testNextCourseDaysCountTheirPlacesLeft(): void {
		$places = $this->places(
			bookings: [['lifecycle' => 'confirmed', 'cohortId' => 'fgas', 'participantCount' => 3]]
		);
		$taken = $places->taken('ns');

		$fgas = $places->left(4, $taken['fgas'] ?? 0);
		$this->assertSame(1, $fgas);
		$this->assertSame(['note' => 'One place left', 'noteTone' => 'warning'], $places->note($fgas));

		$water = $places->left(6, $taken['water'] ?? 0);
		$this->assertSame(6, $water);
		$this->assertSame(['note' => '6 places free', 'noteTone' => 'positive'], $places->note($water));
	}//end testNextCourseDaysCountTheirPlacesLeft()
}//end class
