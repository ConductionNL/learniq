<?php

/**
 * Learniq CohortMembershipGuard: an empty cohort cannot be activated.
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

use OCA\Learniq\Lifecycle\CohortMembershipGuard;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\GuardVerdicts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The at-least-one-learner rule of the cohort activate guard.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\CohortMembershipGuard::class)]
class CohortMembershipGuardTest extends TestCase {

	use GuardVerdicts;

	/**
	 * A cohort with a learner may be activated, and nothing is logged.
	 *
	 * @return void
	 */
	public function testACohortWithALearnerActivates(): void {
		$logger = new CapturingLogger();
		$guard = new CohortMembershipGuard($logger);

		self::assertAllowed($guard->check(['learnerIds' => ['learner-1']], 'activate', 'admin'));
		self::assertSame([], $logger->records);
	}//end testACohortWithALearnerActivates()

	/**
	 * A cohort with no learners, or no learnerIds at all, is refused and the refusal logged.
	 *
	 * @return void
	 */
	public function testAnEmptyCohortIsRefused(): void {
		foreach ([['learnerIds' => []], []] as $cohort) {
			$logger = new CapturingLogger();
			$verdict = (new CohortMembershipGuard($logger))->check($cohort, 'activate', 'admin');

			self::assertDenied($verdict);
			self::assertSame('A cohort needs at least one learner before it can be activated.', $verdict->getMessage());
			self::assertCount(1, $logger->records);
			self::assertSame('info', $logger->records[0]['level']);
		}
	}//end testAnEmptyCohortIsRefused()
}//end class
