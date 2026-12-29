<?php

/**
 * Unit tests for the DeniesUnlessAllowed guard trait.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\DeniesUnlessAllowed;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use PHPUnit\Framework\TestCase;

/**
 * check() allows when the rule holds and denies with the guard's reason otherwise.
 */
class DeniesUnlessAllowedTest extends TestCase {

	/**
	 * A guard whose rule is "the object says ok", built on the trait.
	 *
	 * @return LifecycleGuardInterface
	 */
	private function guard(): LifecycleGuardInterface {
		return new class () implements LifecycleGuardInterface {
			use DeniesUnlessAllowed;

			/**
			 * The rule under test.
			 *
			 * @param array<string,mixed> $object The object.
			 *
			 * @return bool
			 */
			#[\Override]
			protected function allows(array $object): bool {
				return ($object['ok'] ?? false) === true;
			}//end allows()

			/**
			 * The refusal reason.
			 *
			 * @return string
			 */
			#[\Override]
			protected function denial(): string {
				return 'Not ok.';
			}//end denial()
		};
	}//end guard()

	/**
	 * The rule holds: the transition is allowed, with no message.
	 *
	 * @return void
	 */
	public function testAllowsWhenTheRuleHolds(): void {
		$result = $this->guard()->check(['ok' => true], 'publish', 'alice');

		self::assertTrue(condition: $result->isAllowed());
	}//end testAllowsWhenTheRuleHolds()

	/**
	 * The rule fails: the transition is denied with the guard's own reason.
	 *
	 * @return void
	 */
	public function testDeniesWithTheGuardsReasonWhenTheRuleFails(): void {
		$result = $this->guard()->check(['ok' => false], 'publish', 'alice');

		self::assertFalse(condition: $result->isAllowed());
		self::assertSame(expected: 'Not ok.', actual: $result->getMessage());
	}//end testDeniesWithTheGuardsReasonWhenTheRuleFails()
}//end class
