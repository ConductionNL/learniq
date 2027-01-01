<?php

/**
 * Learniq AssessmentAccessPolicy tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\AssessmentAccessPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The window, access code and attempts checks that gate an attempt.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-an-attempt-starts-only-inside-the-availability-window-and-with-the-access-code
 */
#[CoversClass(\OCA\Learniq\Service\AssessmentAccessPolicy::class)]
#[UsesClass(\OCA\Learniq\Support\TextValue::class)]
class AssessmentAccessPolicyTest extends TestCase {

	private AssessmentAccessPolicy $policy;

	/**
	 * Build the policy under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->policy = new AssessmentAccessPolicy();
	}//end setUp()

	/**
	 * A row without dates and without a closed flag is open.
	 *
	 * @return void
	 */
	public function testNoDatesAndNoFlagIsOpen(): void {
		self::assertNull($this->policy->windowBlock([], new DateTimeImmutable('2026-06-01T12:00:00+00:00')));
	}//end testNoDatesAndNoFlagIsOpen()

	/**
	 * Without dates the stored isAvailable=false flag closes the window.
	 *
	 * @return void
	 */
	public function testNoDatesFallsBackToTheStoredFlag(): void {
		$block = $this->policy->windowBlock(['isAvailable' => false], new DateTimeImmutable('2026-06-01'));

		self::assertSame(AssessmentAccessPolicy::REASON_CLOSED, $block['reason']);
	}//end testNoDatesFallsBackToTheStoredFlag()

	/**
	 * A stale isAvailable=false is ignored when the dates say the window is open.
	 *
	 * @return void
	 */
	public function testDatesWinOverTheStoredFlag(): void {
		$row = [
			'isAvailable'    => false,
			'availableFrom'  => '2026-01-01T00:00:00+00:00',
			'availableUntil' => '2026-12-31T00:00:00+00:00',
		];

		self::assertNull($this->policy->windowBlock($row, new DateTimeImmutable('2026-06-01T00:00:00+00:00')));
	}//end testDatesWinOverTheStoredFlag()

	/**
	 * Before availableFrom the window is not open and the message names the date.
	 *
	 * @return void
	 */
	public function testBeforeTheWindowOpens(): void {
		$row   = ['availableFrom' => '2026-06-01T00:00:00+00:00'];
		$block = $this->policy->windowBlock($row, new DateTimeImmutable('2026-05-31T23:59:59+00:00'));

		self::assertSame(AssessmentAccessPolicy::REASON_NOT_OPEN, $block['reason']);
		self::assertStringContainsString('2026-06-01T00:00:00+00:00', $block['message']);
	}//end testBeforeTheWindowOpens()

	/**
	 * After availableUntil the window is closed; exactly at the bounds it is open.
	 *
	 * @return void
	 */
	public function testAfterTheWindowClosesAndBoundsAreInclusive(): void {
		$row = [
			'availableFrom'  => '2026-06-01T00:00:00+00:00',
			'availableUntil' => '2026-06-30T00:00:00+00:00',
		];

		$closed = $this->policy->windowBlock($row, new DateTimeImmutable('2026-06-30T00:00:01+00:00'));
		self::assertSame(AssessmentAccessPolicy::REASON_CLOSED, $closed['reason']);
		self::assertStringContainsString('2026-06-30T00:00:00+00:00', $closed['message']);

		self::assertNull($this->policy->windowBlock($row, new DateTimeImmutable('2026-06-01T00:00:00+00:00')));
		self::assertNull($this->policy->windowBlock($row, new DateTimeImmutable('2026-06-30T00:00:00+00:00')));
	}//end testAfterTheWindowClosesAndBoundsAreInclusive()

	/**
	 * Blank or unparseable dates count as absent.
	 *
	 * @return void
	 */
	public function testUnparseableDatesAreIgnored(): void {
		$row = ['availableFrom' => '   ', 'availableUntil' => 'not a date'];

		self::assertNull($this->policy->windowBlock($row, new DateTimeImmutable('2026-06-01')));
		self::assertNull($this->policy->windowBlock(['availableFrom' => 12345], new DateTimeImmutable('2026-06-01')));
	}//end testUnparseableDatesAreIgnored()

	/**
	 * Only a non-blank access code puts the assessment behind a code.
	 *
	 * @return void
	 */
	public function testRequiresAccessCode(): void {
		self::assertTrue($this->policy->requiresAccessCode(['accessCode' => 'abc']));
		self::assertFalse($this->policy->requiresAccessCode(['accessCode' => '  ']));
		self::assertFalse($this->policy->requiresAccessCode(['accessCode' => null]));
		self::assertFalse($this->policy->requiresAccessCode(['accessCode' => 42]));
		self::assertFalse($this->policy->requiresAccessCode([]));
	}//end testRequiresAccessCode()

	/**
	 * Without a stored code any typed value is accepted.
	 *
	 * @return void
	 */
	public function testNoStoredCodeAcceptsAnything(): void {
		self::assertNull($this->policy->accessCodeBlock([], null));
		self::assertNull($this->policy->accessCodeBlock(['accessCode' => ''], 'whatever'));
	}//end testNoStoredCodeAcceptsAnything()

	/**
	 * A missing or blank typed code is reported as required.
	 *
	 * @return void
	 */
	public function testMissingCodeIsRequired(): void {
		$row = ['accessCode' => 'secret'];

		self::assertSame(AssessmentAccessPolicy::REASON_CODE_REQUIRED, $this->policy->accessCodeBlock($row, null)['reason']);
		self::assertSame(AssessmentAccessPolicy::REASON_CODE_REQUIRED, $this->policy->accessCodeBlock($row, '   ')['reason']);
		self::assertSame(AssessmentAccessPolicy::REASON_CODE_REQUIRED, $this->policy->accessCodeBlock($row, 123)['reason']);
	}//end testMissingCodeIsRequired()

	/**
	 * A wrong code is invalid; the right code, with whitespace around it, passes.
	 *
	 * @return void
	 */
	public function testWrongCodeIsInvalidAndRightCodeIsTrimmed(): void {
		$row = ['accessCode' => ' secret '];

		self::assertSame(AssessmentAccessPolicy::REASON_CODE_INVALID, $this->policy->accessCodeBlock($row, 'Secret')['reason']);
		self::assertNull($this->policy->accessCodeBlock($row, "\tsecret\n"));
	}//end testWrongCodeIsInvalidAndRightCodeIsTrimmed()

	/**
	 * Attempts are allowed until maxAttempts is reached, default one.
	 *
	 * @return void
	 */
	public function testAttemptsUntilTheMaximum(): void {
		self::assertNull($this->policy->attemptsBlock([], 0));
		self::assertSame(AssessmentAccessPolicy::REASON_ATTEMPTS_USED, $this->policy->attemptsBlock([], 1)['reason']);

		$row = ['maxAttempts' => 3];
		self::assertNull($this->policy->attemptsBlock($row, 2));
		self::assertSame(AssessmentAccessPolicy::REASON_ATTEMPTS_USED, $this->policy->attemptsBlock($row, 3)['reason']);
	}//end testAttemptsUntilTheMaximum()

	/**
	 * A maxAttempts below one or not numeric is read as one; a numeric string counts.
	 *
	 * @return void
	 */
	public function testOddMaxAttemptsAreReadAsOne(): void {
		self::assertNotNull($this->policy->attemptsBlock(['maxAttempts' => 0], 1));
		self::assertNotNull($this->policy->attemptsBlock(['maxAttempts' => -4], 1));
		self::assertNotNull($this->policy->attemptsBlock(['maxAttempts' => 'many'], 1));
		self::assertNull($this->policy->attemptsBlock(['maxAttempts' => '2'], 1));
	}//end testOddMaxAttemptsAreReadAsOne()
}//end class
