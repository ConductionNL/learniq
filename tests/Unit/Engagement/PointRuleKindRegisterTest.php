<?php

/**
 * Learniq PointRule kind register test.
 *
 * Points are awarded only for events that really fire, so the PointRule kinds are
 * a closed list and peer review, which is not built in assignments, is not on it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Engagement
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/engagement/spec.md#requirement-points-are-awarded-only-for-real-already-firing-events
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Engagement;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the shipped PointRule.kind enum.
 */
class PointRuleKindRegisterTest extends TestCase {

	/**
	 * The PointRule.kind enum as shipped.
	 *
	 * @return array<int, string>
	 */
	private function kinds(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['PointRule']['properties']['kind']['enum'];
	}//end kinds()

	/**
	 * Only the four real events are kinds, and no peer-review kind exists.
	 *
	 * @return void
	 * @spec   openspec/specs/engagement/spec.md#scenario-no-pointrulekind-exists-for-peer-review
	 */
	public function testNoPointRuleKindExistsForPeerReview(): void {
		$kinds = $this->kinds();

		self::assertSame(
			expected: ['enrolment-completed', 'submission-on-time', 'finalgrade-passed', 'streak-milestone'],
			actual: $kinds
		);
		self::assertNotContains(needle: 'peer-review', haystack: $kinds);
	}//end testNoPointRuleKindExistsForPeerReview()
}//end class
