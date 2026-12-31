<?php

/**
 * Learniq guardian submit verdict tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-guardian-or-self-signup-submission-is-gated-by-a-per-object-authorization-guard
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\GuardianSubmitVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only the allowed outcome lets a guardian submit; every refusal keeps its log context.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\GuardianSubmitVerdict::class)]
class GuardianSubmitVerdictTest extends TestCase {

	/**
	 * Every refusal outcome.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refusals(): array {
		return [
			'no learner'   => [GuardianSubmitVerdict::NO_LEARNER],
			'no caller'    => [GuardianSubmitVerdict::NO_CALLER],
			'no profile'   => [GuardianSubmitVerdict::NO_PROFILE],
			'not guardian' => [GuardianSubmitVerdict::NOT_GUARDIAN],
			'unknown'      => ['something-else'],
		];
	}//end refusals()

	/**
	 * The allowed outcome lets the caller submit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-guardian-or-self-signup-submission-is-gated-by-a-per-object-authorization-guard
	 */
	public function testTheAllowedOutcomeLetsTheCallerSubmit(): void {
		$this->assertTrue((new GuardianSubmitVerdict(outcome: GuardianSubmitVerdict::ALLOWED, context: []))->isAllowed());
	}//end testTheAllowedOutcomeLetsTheCallerSubmit()

	/**
	 * Any other outcome refuses, and keeps the context it was given for the log.
	 *
	 * @param string $outcome The refusal outcome.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-guardian-or-self-signup-submission-is-gated-by-a-per-object-authorization-guard
	 */
	#[DataProvider('refusals')]
	public function testEveryOtherOutcomeRefuses(string $outcome): void {
		$verdict = new GuardianSubmitVerdict(outcome: $outcome, context: ['learnerId' => 'l-1']);

		$this->assertFalse($verdict->isAllowed());
		$this->assertSame($outcome, $verdict->outcome);
		$this->assertSame(['learnerId' => 'l-1'], $verdict->context);
	}//end testEveryOtherOutcomeRefuses()

	/**
	 * The outcomes are distinct, so a refusal never reads as allowed.
	 *
	 * @return void
	 */
	public function testTheOutcomesAreDistinct(): void {
		$outcomes = [
			GuardianSubmitVerdict::ALLOWED,
			GuardianSubmitVerdict::NO_LEARNER,
			GuardianSubmitVerdict::NO_CALLER,
			GuardianSubmitVerdict::NO_PROFILE,
			GuardianSubmitVerdict::NOT_GUARDIAN,
		];

		$this->assertSame($outcomes, array_values(array_unique($outcomes)));
	}//end testTheOutcomesAreDistinct()
}//end class
