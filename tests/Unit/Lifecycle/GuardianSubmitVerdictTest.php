<?php

/**
 * Tests for GuardianSubmitVerdict: what the guardian submit check decided.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 *
 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-guardian-or-self-signup-submission-is-gated-by-a-per-object-authorization-guard
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\GuardianSubmitVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GuardianSubmitVerdict::class)]
class GuardianSubmitVerdictTest extends TestCase {

	/**
	 * Every outcome the check can end on, and whether it lets the caller submit.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function outcomes(): array {
		return [
			'allowed'      => [GuardianSubmitVerdict::ALLOWED, true],
			'no learner'   => [GuardianSubmitVerdict::NO_LEARNER, false],
			'no caller'    => [GuardianSubmitVerdict::NO_CALLER, false],
			'no profile'   => [GuardianSubmitVerdict::NO_PROFILE, false],
			'not guardian' => [GuardianSubmitVerdict::NOT_GUARDIAN, false],
		];
	}//end outcomes()

	/**
	 * Only the allowed outcome lets a caller submit; every refusal keeps the signup closed.
	 *
	 * @param string $outcome The outcome.
	 * @param bool   $allowed Whether it allows the submit.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testOnlyTheAllowedOutcomeLetsTheCallerSubmit(string $outcome, bool $allowed): void {
		self::assertSame($allowed, (new GuardianSubmitVerdict(outcome: $outcome, context: []))->isAllowed());
	}//end testOnlyTheAllowedOutcomeLetsTheCallerSubmit()

	/**
	 * A refusal keeps the context the owning guard logs, and an unknown outcome never allows.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsLogContext(): void {
		$verdict = new GuardianSubmitVerdict(outcome: GuardianSubmitVerdict::NOT_GUARDIAN, context: ['learner' => 'l-1', 'caller' => 'u-9']);

		self::assertSame(['learner' => 'l-1', 'caller' => 'u-9'], $verdict->context);
		self::assertSame('not-guardian', $verdict->outcome);
		self::assertFalse((new GuardianSubmitVerdict(outcome: 'something-new', context: []))->isAllowed());
	}//end testARefusalKeepsItsLogContext()

	/**
	 * The five outcome names are distinct, so a refusal is never mistaken for another.
	 *
	 * @return void
	 */
	public function testTheOutcomeNamesAreDistinct(): void {
		$names = [
			GuardianSubmitVerdict::ALLOWED,
			GuardianSubmitVerdict::NO_LEARNER,
			GuardianSubmitVerdict::NO_CALLER,
			GuardianSubmitVerdict::NO_PROFILE,
			GuardianSubmitVerdict::NOT_GUARDIAN,
		];

		self::assertCount(5, array_unique($names));
	}//end testTheOutcomeNamesAreDistinct()
}//end class
