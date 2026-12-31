<?php

/**
 * Reads the values of an employer's booking request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\EmployerBookingInput;
use OCA\Learniq\Service\Portal\PortalAnswers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Portal\EmployerBookingInput::class)]
class EmployerBookingInputTest extends TestCase {

	/**
	 * Text is trimmed, and anything but a string is empty.
	 *
	 * @return void
	 */
	public function testTextTrimsStringsAndIgnoresTheRest(): void {
		$input = new EmployerBookingInput();

		$this->assertSame('abc', $input->text('  abc '));
		$this->assertSame('', $input->text(12));
		$this->assertSame('', $input->text(null));
		$this->assertSame('', $input->text(['a']));
	}//end testTextTrimsStringsAndIgnoresTheRest()

	/**
	 * A substitution needs a colleague, and either an enrolment or both the booking and the participant.
	 *
	 * @return void
	 */
	public function testASubstitutionNeedsAColleagueAndAnEnrolmentOrBookingAndParticipant(): void {
		$input = new EmployerBookingInput();

		$this->assertTrue($input->isIncompleteSubstitution([]));
		$this->assertTrue($input->isIncompleteSubstitution(['enrolmentId' => 'e1']));
		$this->assertTrue($input->isIncompleteSubstitution(['substituteRef' => 's1']));
		$this->assertTrue($input->isIncompleteSubstitution(['substituteRef' => 's1', 'bookingRef' => 'b1']));
		$this->assertTrue($input->isIncompleteSubstitution(['substituteRef' => 's1', 'learnerRef' => 'l1', 'bookingRef' => ' ']));
		$this->assertFalse($input->isIncompleteSubstitution(['substituteRef' => 's1', 'enrolmentId' => 'e1']));
		$this->assertFalse($input->isIncompleteSubstitution(['substituteRef' => 's1', 'bookingRef' => 'b1', 'learnerRef' => 'l1']));
	}//end testASubstitutionNeedsAColleagueAndAnEnrolmentOrBookingAndParticipant()

	/**
	 * A booking's body carries its id (or uuid) and the figures the employer sees.
	 *
	 * @return void
	 */
	public function testTheBookingBodyCarriesTheEmployersFigures(): void {
		$input = new EmployerBookingInput();

		$this->assertSame(
			['bookingRef' => 'b1', 'participantCount' => 3, 'employerStatus' => 'confirmed', 'statusNote' => 'See you'],
			$input->bookingBody(['id' => 'b1', 'participantCount' => 3, 'employerStatus' => 'confirmed', 'statusNote' => 'See you', 'other' => 1])
		);
		$this->assertSame(
			['bookingRef' => 'u1', 'participantCount' => null, 'employerStatus' => null, 'statusNote' => null],
			$input->bookingBody(['uuid' => 'u1'])
		);
		$this->assertSame('', $input->bookingBody([])['bookingRef']);
	}//end testTheBookingBodyCarriesTheEmployersFigures()

	/**
	 * A birth date must be a real date of a person between 14 and 100 years old; a wrong one is marked invalid.
	 *
	 * @return void
	 */
	public function testABirthDateMustBeARealDateOfAPlausibleAge(): void {
		$input = new EmployerBookingInput();
		$today = new DateTimeImmutable('today');
		$adult = $today->modify('-30 years')->format('Y-m-d');

		$this->assertSame($adult, $input->answeredBirthDate(new PortalAnswers(), $adult));
		$this->assertSame($adult, $input->answeredBirthDate(new PortalAnswers(), ' ' . $adult . ' '));

		$tooYoung = $today->modify('-13 years')->format('Y-m-d');
		$tooOld = $today->modify('-101 years')->format('Y-m-d');
		foreach (['2026-02-30', '30-01-1990', 'yesterday', $tooYoung, $tooOld] as $bad) {
			$this->assertNull($input->answeredBirthDate(new PortalAnswers(), $bad), $bad);
		}
	}//end testABirthDateMustBeARealDateOfAPlausibleAge()

	/**
	 * A wrong birth date is reported as an invalid date; a missing one is reported as empty.
	 *
	 * @return void
	 */
	public function testAWrongBirthDateIsNamedInTheRefusal(): void {
		$input = new EmployerBookingInput();

		$wrong = new PortalAnswers();
		$input->answeredBirthDate($wrong, 'not a date');
		$this->assertSame(['birthDate' => 'date'], $wrong->refused('invalid', 'reason')->body['invalid']);

		$missing = new PortalAnswers();
		$this->assertNull($input->answeredBirthDate($missing, null));
		$body = $missing->refused('invalid', 'reason')->body;
		$this->assertSame(['birthDate' => ''], $body['errors']);
		$this->assertArrayNotHasKey('invalid', $body);
	}//end testAWrongBirthDateIsNamedInTheRefusal()
}//end class
