<?php

/**
 * Tests for GuardianSubmitLog.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\GuardianSubmitLog;
use OCA\Learniq\Lifecycle\GuardianSubmitVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for GuardianSubmitLog.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\GuardianSubmitLog::class)]
#[UsesClass(GuardianSubmitVerdict::class)]
class GuardianSubmitLogTest extends TestCase {

	/**
	 * A submit without a learner is a warning that names the subject.
	 *
	 * @return void
	 */
	public function testNoLearnerWarnsWithSubjectAndPrefix(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('[g1] Leave request has no learnerId; blocking submit.');
		$logger->expects(self::never())->method('info');

		(new GuardianSubmitLog(logger: $logger, guard: 'g1'))
			->refusal(verdict: new GuardianSubmitVerdict(GuardianSubmitVerdict::NO_LEARNER, []), subject: 'Leave request');
	}//end testNoLearnerWarnsWithSubjectAndPrefix()

	/**
	 * A submit without a session user is an info line.
	 *
	 * @return void
	 */
	public function testNoCallerIsInfo(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('info')
			->with('[g1] No authenticated user in session; blocking submit.');
		$logger->expects(self::never())->method('warning');

		(new GuardianSubmitLog(logger: $logger, guard: 'g1'))
			->refusal(verdict: new GuardianSubmitVerdict(GuardianSubmitVerdict::NO_CALLER, []), subject: 'x');
	}//end testNoCallerIsInfo()

	/**
	 * A missing learner profile is a warning that passes its context on.
	 *
	 * @return void
	 */
	public function testNoProfileWarnsWithContext(): void {
		$ctx = ['learnerId' => 'l-9'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('[g2] No LearnerProfile found for learnerId {learnerId}; blocking submit (fail closed).', $ctx);

		(new GuardianSubmitLog(logger: $logger, guard: 'g2'))
			->refusal(verdict: new GuardianSubmitVerdict(GuardianSubmitVerdict::NO_PROFILE, $ctx), subject: 'x');
	}//end testNoProfileWarnsWithContext()

	/**
	 * A caller who is neither guardian nor learner is an info line with context.
	 *
	 * @return void
	 */
	public function testNotGuardianIsInfoWithContext(): void {
		$ctx = ['caller' => 'u1', 'learnerId' => 'l-9'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('info')
			->with('[g2] Caller {caller} is not a linked guardian of learner {learnerId} and is not the learner; blocking submit.', $ctx);
		$logger->expects(self::never())->method('warning');

		(new GuardianSubmitLog(logger: $logger, guard: 'g2'))
			->refusal(verdict: new GuardianSubmitVerdict(GuardianSubmitVerdict::NOT_GUARDIAN, $ctx), subject: 'x');
	}//end testNotGuardianIsInfoWithContext()

	/**
	 * An allowed verdict logs nothing.
	 *
	 * @return void
	 */
	public function testAllowedLogsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$logger->expects(self::never())->method('info');

		(new GuardianSubmitLog(logger: $logger, guard: 'g1'))
			->refusal(verdict: new GuardianSubmitVerdict(GuardianSubmitVerdict::ALLOWED, []), subject: 'x');
	}//end testAllowedLogsNothing()
}//end class
