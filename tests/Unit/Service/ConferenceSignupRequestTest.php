<?php

/**
 * Learniq ConferenceSignupRequest unit tests.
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
 * @spec openspec/specs/parent-conferences/spec.md#scenario-conflict-free-generation-from-sign-ups-and-availability
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceSignupRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
/**
 * A signup request holds the signup row, its id and the intervals it already occupies.
 */
#[CoversClass(\OCA\Learniq\Service\ConferenceSignupRequest::class)]
class ConferenceSignupRequestTest extends TestCase {

	/**
	 * The row, the id and the intervals come back as given.
	 *
	 * @return void
	 */
	public function testHoldsSignupIdAndIntervals(): void {
		$signup    = ['parent' => 'p-1', 'student' => 's-1'];
		$intervals = [['start' => 900, 'end' => 915]];
		$request   = new ConferenceSignupRequest(signup: $signup, signupId: 'signup-1', assignedIntervals: $intervals);

		$this->assertSame(expected: $signup, actual: $request->signup);
		$this->assertSame(expected: 'signup-1', actual: $request->signupId);
		$this->assertSame(expected: $intervals, actual: $request->assignedIntervals);
	}//end testHoldsSignupIdAndIntervals()

	/**
	 * A signup that occupies nothing yet has an empty interval list.
	 *
	 * @return void
	 */
	public function testNoIntervalsYet(): void {
		$request = new ConferenceSignupRequest(signup: [], signupId: 'signup-2', assignedIntervals: []);

		$this->assertSame(expected: [], actual: $request->assignedIntervals);
	}//end testNoIntervalsYet()
}//end class
