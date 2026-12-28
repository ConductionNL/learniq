<?php

/**
 * Learniq EmployerBookingSteps unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

use OCA\Learniq\Service\Portal\EmployerBookingProjection;
use OCA\Learniq\Service\Portal\EmployerBookingSteps;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The steps a booking shows, read and labelled.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\EmployerBookingSteps::class)]
class EmployerBookingStepsTest extends TestCase {

	/**
	 * The steps over a projection double; `$read` is what one() answers or throws.
	 *
	 * @param array<string, mixed>|null|RuntimeException $read   The booking read, or the failure.
	 * @param LoggerInterface|null                       $logger The logger.
	 *
	 * @return EmployerBookingSteps
	 */
	private function steps(array|null|RuntimeException $read, ?LoggerInterface $logger = null): EmployerBookingSteps {
		$rows = $this->createMock(originalClassName: EmployerBookingProjection::class);
		$one = $rows->method('one')->with('course-booking', 'b-1');
		if ($read instanceof RuntimeException) {
			$one->willThrowException($read);
		} else {
			$one->willReturn($read);
		}

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => 'NL:' . vsprintf($text, $parameters));
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->with('learniq')->willReturn($l10n);

		return new EmployerBookingSteps(rows: $rows, l10n: $factory, logger: ($logger ?? $this->createStub(originalClassName: LoggerInterface::class)));
	}//end steps()

	/**
	 * A booking that cannot be read is logged and has no steps.
	 *
	 * @return void
	 */
	public function testAnUnreadableBookingHasNoSteps(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[EmployerBookingSteps] Could not read a booking: {msg}', ['msg' => 'down']);

		self::assertSame(expected: [], actual: $this->steps(read: new RuntimeException('down'), logger: $logger)->forBooking(bookingId: 'b-1'));
	}//end testAnUnreadableBookingHasNoSteps()

	/**
	 * A booking that does not exist has no steps.
	 *
	 * @return void
	 */
	public function testAnUnknownBookingHasNoSteps(): void {
		self::assertSame(expected: [], actual: $this->steps(read: null)->forBooking(bookingId: 'b-1'));
	}//end testAnUnknownBookingHasNoSteps()

	/**
	 * A read booking is labelled in the reader's language; a booking for
	 * one place says so.
	 *
	 * @return void
	 */
	public function testAReadBookingIsLabelledInTheReadersLanguage(): void {
		$booking = [
			'lifecycle' => 'confirmed',
			'statusNote' => 'Alles compleet',
			'participantCount' => 1,
			'confirmedAt' => '2026-09-15',
			'requestedAt' => '',
		];
		$steps = $this->steps(read: $booking)->forBooking(bookingId: 'b-1');

		self::assertSame(
			expected: [
				['label' => 'NL:Booked', 'state' => 'done'],
				['label' => 'NL:Confirmed', 'state' => 'done', 'description' => 'NL:1 place', 'date' => '2026-09-15'],
				['label' => 'NL:Details complete', 'state' => 'done'],
				['label' => 'NL:Course day', 'state' => 'current'],
				['label' => 'NL:Result and certificate', 'state' => 'todo', 'description' => 'NL:Within 10 working days after the course'],
			],
			actual: $steps
		);
	}//end testAReadBookingIsLabelledInTheReadersLanguage()

	/**
	 * Received waits for the planner with the note under Confirmed;
	 * waiting for the employer has Details current; completed has every
 * step before the result done.
	 *
	 * @return void
	 */
	public function testTheStageFollowsTheLifecycle(): void {
		$steps = $this->steps(read: null);

		$received = $steps->stepsOf(booking: ['statusNote' => ' Wacht op planner ', 'participantCount' => 2], l10n: null);
		self::assertSame(expected: ['done', 'current', 'todo', 'todo', 'todo'], actual: array_column($received, 'state'));
		self::assertSame(expected: 'Wacht op planner', actual: $received[1]['description']);
		self::assertSame(expected: 'Wacht op planner', actual: $received[2]['description']);

		$completed = $steps->stepsOf(booking: ['lifecycle' => 'completed', 'participantCount' => 2], l10n: null);
		self::assertSame(expected: ['done', 'done', 'done', 'done', 'current'], actual: array_column($completed, 'state'));
		self::assertSame(expected: '2 places', actual: $completed[1]['description']);
		self::assertArrayNotHasKey(key: 'description', array: $completed[2]);

		$booking = ['lifecycle' => 'confirmed', 'employerStatus' => 'waiting-for-you', 'statusNote' => 'Geboortedatum ontbreekt'];
		$waiting = $steps->stepsOf(booking: $booking, l10n: null);
		self::assertSame(expected: ['done', 'done', 'current', 'todo', 'todo'], actual: array_column($waiting, 'state'));
		self::assertSame(expected: 'Geboortedatum ontbreekt', actual: $waiting[2]['description']);
	}//end testTheStageFollowsTheLifecycle()
}//end class
