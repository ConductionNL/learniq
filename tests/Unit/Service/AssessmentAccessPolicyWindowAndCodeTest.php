<?php

/**
 * Learniq AssessmentAccessPolicy window and access code unit tests.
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
 * @spec openspec/specs/assessment/spec.md#requirement-an-attempt-starts-only-inside-the-availability-window-and-with-the-access-code
 */


declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\AssessmentAccessPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the availability window and the access code of an Assessment.
 */
class AssessmentAccessPolicyWindowAndCodeTest extends TestCase {

	/**
	 * A window with a start and an end, both in 2026.
	 *
	 * @var array<string, mixed>
	 */
	private array $windowed = [
		'availableFrom' => '2026-03-01T08:00:00+00:00',
		'availableUntil' => '2026-03-01T12:00:00+00:00',
	];

	/**
	 * An attempt before the window opens is refused with the opening time.
	 *
	 * @return void
	 */
	public function testBeforeTheWindowIsNotOpen(): void {
		$block = (new AssessmentAccessPolicy())->windowBlock($this->windowed, new DateTimeImmutable('2026-03-01T07:59:59+00:00'));

		$this->assertSame(AssessmentAccessPolicy::REASON_NOT_OPEN, $block['reason']);
		$this->assertStringContainsString('2026-03-01T08:00:00+00:00', $block['message']);
	}//end testBeforeTheWindowIsNotOpen()

	/**
	 * An attempt after the window closes is refused with the closing time.
	 *
	 * @return void
	 */
	public function testAfterTheWindowIsClosed(): void {
		$block = (new AssessmentAccessPolicy())->windowBlock($this->windowed, new DateTimeImmutable('2026-03-01T12:00:01+00:00'));

		$this->assertSame(AssessmentAccessPolicy::REASON_CLOSED, $block['reason']);
		$this->assertStringContainsString('2026-03-01T12:00:00+00:00', $block['message']);
	}//end testAfterTheWindowIsClosed()

	/**
	 * Inside the window, edges included, nothing blocks.
	 *
	 * @return void
	 */
	public function testInsideTheWindowIsOpen(): void {
		$policy = new AssessmentAccessPolicy();

		$this->assertNull($policy->windowBlock($this->windowed, new DateTimeImmutable('2026-03-01T08:00:00+00:00')));
		$this->assertNull($policy->windowBlock($this->windowed, new DateTimeImmutable('2026-03-01T10:00:00+00:00')));
		$this->assertNull($policy->windowBlock($this->windowed, new DateTimeImmutable('2026-03-01T12:00:00+00:00')));
	}//end testInsideTheWindowIsOpen()

	/**
	 * Without dates the flag decides: false closes, anything else is open.
	 *
	 * @return void
	 */
	public function testNoDatesFallsBackToTheAvailabilityFlag(): void {
		$policy = new AssessmentAccessPolicy();
		$now = new DateTimeImmutable('2026-03-01T10:00:00+00:00');

		$this->assertSame(AssessmentAccessPolicy::REASON_CLOSED, $policy->windowBlock(['isAvailable' => false], $now)['reason']);
		$this->assertNull($policy->windowBlock(['isAvailable' => true], $now));
		$this->assertNull($policy->windowBlock([], $now));
		$this->assertNull($policy->windowBlock(['availableFrom' => 'not a date', 'availableUntil' => ''], $now));
	}//end testNoDatesFallsBackToTheAvailabilityFlag()

	/**
	 * Only a non-blank string code puts an Assessment behind a code.
	 *
	 * @return void
	 */
	public function testRequiresAccessCodeOnlyForANonBlankString(): void {
		$policy = new AssessmentAccessPolicy();

		$this->assertTrue($policy->requiresAccessCode(['accessCode' => 'abc']));
		$this->assertFalse($policy->requiresAccessCode(['accessCode' => '   ']));
		$this->assertFalse($policy->requiresAccessCode(['accessCode' => 1234]));
		$this->assertFalse($policy->requiresAccessCode([]));
	}//end testRequiresAccessCodeOnlyForANonBlankString()

	/**
	 * A missing, wrong or matching code is answered required, invalid or accepted.
	 *
	 * @return void
	 */
	public function testAccessCodeIsRequiredInvalidOrAccepted(): void {
		$policy = new AssessmentAccessPolicy();
		$row = ['accessCode' => ' Secret1 '];

		$this->assertSame(AssessmentAccessPolicy::REASON_CODE_REQUIRED, $policy->accessCodeBlock($row, '  ')['reason']);
		$this->assertSame(AssessmentAccessPolicy::REASON_CODE_REQUIRED, $policy->accessCodeBlock($row, null)['reason']);
		$this->assertSame(AssessmentAccessPolicy::REASON_CODE_INVALID, $policy->accessCodeBlock($row, 'secret1')['reason']);
		$this->assertNull($policy->accessCodeBlock($row, "\tSecret1\n"));
	}//end testAccessCodeIsRequiredInvalidOrAccepted()

	/**
	 * An Assessment without a code accepts whatever is typed.
	 *
	 * @return void
	 */
	public function testNoCodeAcceptsAnything(): void {
		$this->assertNull((new AssessmentAccessPolicy())->accessCodeBlock([], 'whatever'));
	}//end testNoCodeAcceptsAnything()
}//end class
