<?php

/**
 * A report period can only be composed once it is locked.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/report-card/spec.md#scenario-compose-is-blocked-before-the-lock-date
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Kernel\Contracts\ReportPeriodLocksInterface;
use OCA\Learniq\Lifecycle\ReportPeriodComposeGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Learniq\Lifecycle\ReportPeriodComposeGuard::class)]
class ReportPeriodComposeGuardTest extends TestCase {

	/**
	 * A locked period lets the transition through, without a log line.
	 *
	 * @return void
	 */
	public function testALockedPeriodMayBeComposed(): void {
		$period = ['id' => 'rp1', 'isLocked' => false, 'lockDate' => '2026-01-01'];
		$locks = $this->createMock(originalClassName: ReportPeriodLocksInterface::class);
		$locks->expects($this->once())->method('isLocked')->with($period)->willReturn(true);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('info');

		$result = (new ReportPeriodComposeGuard($locks, $logger))->check($period, 'compose', 'teacher');

		$this->assertTrue($result->isAllowed());
		$this->assertNull($result->getMessage());
	}//end testALockedPeriodMayBeComposed()

	/**
	 * An unlocked period is refused with a reason and the refusal is logged with the period's id.
	 *
	 * @return void
	 */
	public function testAnUnlockedPeriodIsRefusedAndLogged(): void {
		$period = ['uuid' => 'rp2', 'lockDate' => '2099-01-01'];
		$locks = $this->createMock(originalClassName: ReportPeriodLocksInterface::class);
		$locks->method('isLocked')->willReturn(false);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('not yet locked'), ['id' => 'rp2']);

		$result = (new ReportPeriodComposeGuard($locks, $logger))->check($period, 'compose', 'teacher');

		$this->assertFalse($result->isAllowed());
		$this->assertSame('The report period is not locked yet, so it can not be composed.', $result->getMessage());
	}//end testAnUnlockedPeriodIsRefusedAndLogged()
}//end class
