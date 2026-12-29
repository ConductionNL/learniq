<?php

/**
 * Tests for ComplianceSnapshot: the rows and the instant one roll-up
 * evaluates every learner against.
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
 * @spec openspec/parity/capabilities.json#comp-roll-up-by-department
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\ComplianceSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ComplianceSnapshot::class)]
final class ComplianceSnapshotTest extends TestCase {

	/**
	 * The snapshot splits the population into regulations and exemptions and keeps the rest as given.
	 *
	 * @return void
	 */
	public function testSnapshotCarriesTheRowsItWasBuiltWith(): void {
		$now         = new DateTimeImmutable('2026-12-29T10:00:00+00:00');
		$regulations = [['id' => 'r1']];
		$exemptions  = [['id' => 'e1'], ['id' => 'e2']];
		$enrolments  = [['id' => 'n1']];
		$credentials = [['id' => 'c1']];

		$snapshot = new ComplianceSnapshot(
			['regulations' => $regulations, 'exemptions' => $exemptions],
			$enrolments,
			$credentials,
			$now
		);

		self::assertSame($regulations, $snapshot->regulations);
		self::assertSame($exemptions, $snapshot->exemptions);
		self::assertSame($enrolments, $snapshot->enrolments);
		self::assertSame($credentials, $snapshot->credentials);
		self::assertSame($now, $snapshot->now);
	}//end testSnapshotCarriesTheRowsItWasBuiltWith()

	/**
	 * The upcoming-deadline window ends thirty days after the evaluation instant.
	 *
	 * @return void
	 */
	public function testHorizonIsThirtyDaysAfterNow(): void {
		$now      = new DateTimeImmutable('2026-12-29T10:00:00+00:00');
		$snapshot = new ComplianceSnapshot(['regulations' => [], 'exemptions' => []], [], [], $now);

		self::assertSame('2027-01-28T10:00:00+00:00', $snapshot->horizon->format('c'));
		self::assertSame('2026-12-29T10:00:00+00:00', $snapshot->now->format('c'), 'the instant itself is not moved');
	}//end testHorizonIsThirtyDaysAfterNow()

	/**
	 * The window crosses a month end without losing a day.
	 *
	 * @return void
	 */
	public function testHorizonCrossesAMonthEnd(): void {
		$now      = new DateTimeImmutable('2027-02-15T00:00:00+00:00');
		$snapshot = new ComplianceSnapshot(['regulations' => [], 'exemptions' => []], [], [], $now);

		self::assertSame('2027-03-17', $snapshot->horizon->format('Y-m-d'));
	}//end testHorizonCrossesAMonthEnd()
}//end class
