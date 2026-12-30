<?php

/**
 * Learniq PortalLearnerStep unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalLearnerStep;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a portal step hands the learner to its run closure and the
 * refusal reason and user to its message closure, and returns their answers.
 */
#[CoversClass(PortalLearnerStep::class)]
#[UsesClass(PortalLearner::class)]
#[UsesClass(PortalOutcome::class)]
class PortalLearnerStepTest extends TestCase {

	/**
	 * Run passes the learner to the run closure and returns its outcome.
	 *
	 * @return void
	 */
	public function testRunReturnsTheOutcomeOfTheRunClosure(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$learner = new PortalLearner(profileRef: 'p-1', ncUserId: 'u-1', tenantId: 't-1', user: $user);
		$seen = null;
		$outcome = new PortalOutcome(status: 200, body: ['ok' => true]);
		$step = new PortalLearnerStep(
			run: static function (PortalLearner $given) use (&$seen, $outcome): PortalOutcome {
				$seen = $given;
				return $outcome;
			},
			messages: static fn (string $reason, ?IUser $user): string => 'unused'
		);

		$this->assertSame(expected: $outcome, actual: $step->run(learner: $learner));
		$this->assertSame(expected: $learner, actual: $seen);
	}//end testRunReturnsTheOutcomeOfTheRunClosure()

	/**
	 * Message passes the reason and the user to the message closure and returns its text.
	 *
	 * @return void
	 */
	public function testMessageReturnsTheTextOfTheMessageClosure(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'u-7');
		$step = new PortalLearnerStep(
			run: static fn (PortalLearner $learner): PortalOutcome => new PortalOutcome(status: 500, body: []),
			messages: static fn (string $reason, ?IUser $given): string => $reason . ':' . $given->getUID()
		);

		$this->assertSame(expected: 'not-enrolled:u-7', actual: $step->message(reason: 'not-enrolled', user: $user));
	}//end testMessageReturnsTheTextOfTheMessageClosure()

	/**
	 * Message also works without a signed-in user.
	 *
	 * @return void
	 */
	public function testMessageWithoutAUser(): void {
		$step = new PortalLearnerStep(
			run: static fn (PortalLearner $learner): PortalOutcome => new PortalOutcome(status: 500, body: []),
			messages: static fn (string $reason, ?IUser $user): string => $reason . ' for ' . var_export(value: $user, return: true)
		);

		$this->assertSame(expected: 'expired for NULL', actual: $step->message(reason: 'expired', user: null));
	}//end testMessageWithoutAUser()
}//end class
