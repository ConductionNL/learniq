<?php

/**
 * Tests for CohortTalkMembershipChange: who joins or leaves which cohort's Talk rooms.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\CohortTalkMembershipChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CohortTalkMembershipChange.
 */
#[CoversClass(\OCA\Learniq\Listener\CohortTalkMembershipChange::class)]
class CohortTalkMembershipChangeTest extends TestCase {

	/**
	 * The change carries the enrolment's cohort and learner, and the direction.
	 *
	 * @return void
	 */
	public function testTheChangeCarriesTheEnrolmentAndTheDirection(): void {
		$add    = new CohortTalkMembershipChange(enrolment: ['cohortId' => 'c-1', 'learnerId' => 'pupil-1', 'lifecycle' => 'active'], add: true);
		$remove = new CohortTalkMembershipChange(enrolment: ['cohortId' => 'c-2', 'learnerId' => 'pupil-2'], add: false);

		self::assertSame(['c-1', 'pupil-1', true], [$add->cohortId, $add->learnerId, $add->add]);
		self::assertSame(['c-2', 'pupil-2', false], [$remove->cohortId, $remove->learnerId, $remove->add]);
	}//end testTheChangeCarriesTheEnrolmentAndTheDirection()
}//end class
