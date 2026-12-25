<?php

/**
 * Tests for ComplianceSnapshot's owner lookups: a learner's enrolments and
 * credentials found by profile UUID or Nextcloud user id, each row once, in
 * read order, without scanning every row per learner.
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
use DateTimeZone;
use OCA\Learniq\Service\ComplianceSnapshot;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Learniq\Service\ComplianceSnapshot
 */
class ComplianceSnapshotTest extends TestCase {

	/**
	 * A snapshot over the given enrolments and credentials.
	 *
	 * @param array<int,array<string,mixed>> $enrolments  Enrolment rows.
	 * @param array<int,array<string,mixed>> $credentials Credential rows.
	 *
	 * @return ComplianceSnapshot
	 */
	private function snapshot(array $enrolments, array $credentials=[]): ComplianceSnapshot {
		return new ComplianceSnapshot(
			population: ['regulations' => [], 'exemptions' => []],
			enrolments: $enrolments,
			credentials: $credentials,
			now: new DateTimeImmutable('2026-12-21T10:00:00Z', new DateTimeZone('UTC'))
		);
	}//end snapshot()

	/**
	 * Rows named by either key are found, in read order, and a row naming the
	 * learner under both fields comes back once.
	 *
	 * @return void
	 */
	public function testRowsOfEitherKeyComeBackOnceInReadOrder(): void {
		$snapshot = $this->snapshot(
			enrolments: [
				['id' => 'e1', 'learnerId' => 'anna'],
				['id' => 'e2', 'learnerRef' => 'uuid-bob', 'learnerId' => 'bob'],
				['id' => 'e3', 'learnerRef' => 'uuid-anna'],
				['id' => 'e4', 'learnerRef' => 'uuid-anna', 'learnerId' => 'anna'],
			]
		);

		$ids = array_column($snapshot->enrolmentsOf(keys: ['uuid-anna', 'anna']), 'id');

		$this->assertSame(['e1', 'e3', 'e4'], $ids);
	}//end testRowsOfEitherKeyComeBackOnceInReadOrder()

	/**
	 * Empty and non-string owner fields own nothing, and a learner without
	 * keys gets no rows.
	 *
	 * @return void
	 */
	public function testEmptyOrNonStringOwnersMatchNothing(): void {
		$snapshot = $this->snapshot(
			enrolments: [],
			credentials: [
				['id' => 'c1', 'learnerId' => ''],
				['id' => 'c2', 'learnerRef' => ['anna']],
				['id' => 'c3', 'learnerId' => 'anna'],
			]
		);

		$this->assertSame(['c3'], array_column($snapshot->credentialsOf(keys: ['anna']), 'id'));
		$this->assertSame([], $snapshot->credentialsOf(keys: []));
		$this->assertSame([], $snapshot->credentialsOf(keys: ['']));
		$this->assertSame([], $snapshot->enrolmentsOf(keys: ['anna']));
	}//end testEmptyOrNonStringOwnersMatchNothing()

	/**
	 * Enrolments and credentials are indexed apart: a key that owns an
	 * enrolment does not pull in another learner's credential.
	 *
	 * @return void
	 */
	public function testEnrolmentsAndCredentialsAreSeparate(): void {
		$snapshot = $this->snapshot(
			enrolments: [['id' => 'e1', 'learnerId' => 'anna']],
			credentials: [['id' => 'c1', 'learnerId' => 'bob'], ['id' => 'c2', 'learnerRef' => '42']]
		);

		$this->assertSame(['e1'], array_column($snapshot->enrolmentsOf(keys: ['anna']), 'id'));
		$this->assertSame([], $snapshot->credentialsOf(keys: ['anna']));
		$this->assertSame(['c2'], array_column($snapshot->credentialsOf(keys: ['42']), 'id'));
	}//end testEnrolmentsAndCredentialsAreSeparate()
}//end class
