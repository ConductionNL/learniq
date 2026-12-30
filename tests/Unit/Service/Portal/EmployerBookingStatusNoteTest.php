<?php

/**
 * Learniq EmployerBookingStatusNote unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\CourseDayLines;
use OCA\Learniq\Service\Portal\EmployerBookingStatusNote;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the line under a booking's status on the employer's portal.
 */
#[CoversClass(EmployerBookingStatusNote::class)]
#[UsesClass(CourseDayLines::class)]
class EmployerBookingStatusNoteTest extends TestCase {

	/**
	 * The class under test.
	 *
	 * @var EmployerBookingStatusNote
	 */
	private EmployerBookingStatusNote $note;

	/**
	 * Set up the class under test with the real day lines.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->note = new EmployerBookingStatusNote(new CourseDayLines());
	}//end setUp()

	/**
	 * A booking.
	 *
	 * @param string      $lifecycle   The booking's state.
	 * @param int         $open        Places without a name.
	 * @param int         $missing     Participants without a birth date.
	 * @param int         $places      Booked places.
	 * @param string|null $requestedAt When it was made.
	 *
	 * @return array<string, mixed>
	 */
	private static function booking(string $lifecycle, int $open=0, int $missing=0, int $places=1, ?string $requestedAt=null): array {
		return [
			'lifecycle'   => $lifecycle,
			'counts'      => ['open' => $open, 'missing' => $missing, 'places' => $places],
			'requestedAt' => $requestedAt,
		];
	}//end booking()

	/**
	 * While a booking waits for the employer, names come first, then birth dates.
	 *
	 * @param int    $open     Places without a name.
	 * @param int    $missing  Participants without a birth date.
	 * @param string $expected The expected line.
	 *
	 * @return void
	 */
	#[DataProvider('waitingProvider')]
	public function testWaitingForYouNamesWhatIsMissing(int $open, int $missing, string $expected): void {
		$this->assertSame($expected, $this->note->statusNote('waiting-for-you', self::booking('received', $open, $missing, 3)));
	}//end testWaitingForYouNamesWhatIsMissing()

	/**
	 * Open places and missing birth dates with the line they give.
	 *
	 * @return array<string, array{int, int, string}>
	 */
	public static function waitingProvider(): array {
		return [
			'one name missing'                   => [1, 0, 'Vul de naam van 1 deelnemer in'],
			'three names missing'                => [3, 0, 'Vul de namen van 3 deelnemers in'],
			'names come before birth dates'      => [2, 4, 'Vul de namen van 2 deelnemers in'],
			'one birth date missing'             => [0, 1, 'Geboortedatum van 1 deelnemer ontbreekt'],
			'two birth dates missing'            => [0, 2, 'Geboortedatum van 2 deelnemers ontbreekt'],
		];
	}//end waitingProvider()

	/**
	 * A confirmed booking says its places are fixed, in the singular for one place.
	 *
	 * @return void
	 */
	public function testConfirmedSaysThePlacesAreFixed(): void {
		$this->assertSame('De plek staat vast', $this->note->statusNote('confirmed', self::booking('confirmed', places: 1)));
		$this->assertSame('De plekken staan vast', $this->note->statusNote('confirmed', self::booking('confirmed', places: 4)));
	}//end testConfirmedSaysThePlacesAreFixed()

	/**
	 * A received booking names the confirmation day: two working days after it was made.
	 *
	 * @return void
	 */
	public function testReceivedNamesTheConfirmationDayTwoWorkingDaysLater(): void {
		// Thursday 14 January 2027: two working days later is Monday 18 January.
		$this->assertSame(
			'Bevestiging uiterlijk maandag 18 januari',
			$this->note->statusNote('received', self::booking('received', requestedAt: '2027-01-14T10:00:00'))
		);
	}//end testReceivedNamesTheConfirmationDayTwoWorkingDaysLater()

	/**
	 * A received booking without a readable request moment has no line.
	 *
	 * @return void
	 */
	public function testReceivedWithoutARequestMomentHasNoLine(): void {
		$this->assertNull($this->note->statusNote('received', self::booking('received')));
		$this->assertNull($this->note->statusNote('received', self::booking('received', requestedAt: '  ')));
	}//end testReceivedWithoutARequestMomentHasNoLine()

	/**
	 * A completed booking says so; any other state has no line.
	 *
	 * @return void
	 */
	public function testCompletedAndOtherStates(): void {
		$this->assertSame('Afgerond', $this->note->statusNote('completed', self::booking('completed', requestedAt: '2027-01-14T10:00:00')));
		$this->assertNull($this->note->statusNote('cancelled', self::booking('cancelled', requestedAt: '2027-01-14T10:00:00')));
	}//end testCompletedAndOtherStates()
}//end class
