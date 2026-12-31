<?php

/**
 * Tests for RunningExemptions: which granted exemptions run on a given day.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/compliance-exemption-record/specs/compliance-exemptions/spec.md#scenario-the-exemption-lapses
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\RunningExemptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RunningExemptions.
 */
#[CoversClass(\OCA\Learniq\Service\RunningExemptions::class)]
class RunningExemptionsTest extends TestCase {

	/**
	 * One exemption record with the given overrides.
	 *
	 * @param array<string,mixed> $overrides Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private function exemption(array $overrides=[]): array {
		return array_merge(
			[
				'learnerId'      => 'anna',
				'lifecycle'      => 'granted',
				'regulationSlug' => 'bhv',
				'validFrom'      => '2027-01-01',
				'validUntil'     => '2027-12-31',
			],
			$overrides
		);
	}

	/**
	 * The regulations that run for anna on 15 June 2027.
	 *
	 * @param array<int,array<string,mixed>> $exemptions The records.
	 *
	 * @return array<string,true>
	 */
	private function runningOn(array $exemptions): array {
		return (new RunningExemptions())->regulationsFor(
			keys: ['anna'],
			exemptions: $exemptions,
			now: new DateTimeImmutable('2027-06-15 09:30:00')
		);
	}

	/**
	 * A granted exemption inside its dates runs, keyed by its regulation.
	 *
	 * @return void
	 */
	public function testGrantedExemptionInsideItsDatesRuns(): void {
		$this->assertSame(expected: ['bhv' => true], actual: $this->runningOn(exemptions: [$this->exemption()]));
	}

	/**
	 * Its last day still counts; the day after does not. Its first day counts too.
	 *
	 * @return void
	 */
	public function testBothEndDaysCountAndTheDayAfterDoesNot(): void {
		$this->assertSame(expected: ['bhv' => true], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['validUntil' => '2027-06-15'])]));
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['validUntil' => '2027-06-14'])]));
		$this->assertSame(expected: ['bhv' => true], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['validFrom' => '2027-06-15'])]));
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['validFrom' => '2027-06-16'])]));
	}

	/**
	 * An exemption without a start date has already started; one without an end date never runs.
	 *
	 * @return void
	 */
	public function testMissingStartRunsAndMissingEndNever(): void {
		$this->assertSame(expected: ['bhv' => true], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['validFrom' => ''])]));
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['validUntil' => ''])]));
	}

	/**
	 * Only the date part of a timestamp counts.
	 *
	 * @return void
	 */
	public function testTimestampsAreCutToTheirDate(): void {
		$record = $this->exemption(overrides: ['validFrom' => '2027-06-15T23:59:00+00:00', 'validUntil' => '2027-06-15T00:00:00+00:00']);

		$this->assertSame(expected: ['bhv' => true], actual: $this->runningOn(exemptions: [$record]));
	}

	/**
	 * Only granted exemptions run, whatever their dates.
	 *
	 * @return void
	 */
	public function testOnlyGrantedExemptionsRun(): void {
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['lifecycle' => 'requested'])]));
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['lifecycle' => 'revoked'])]));
		$noLifecycle = ['learnerId' => 'anna', 'regulationSlug' => 'bhv', 'validUntil' => '2027-12-31'];
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$noLifecycle]));
	}

	/**
	 * Only exemptions of the learner's own keys run; a blank learner never does.
	 *
	 * @return void
	 */
	public function testOnlyTheLearnersOwnKeysMatch(): void {
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['learnerId' => 'bert'])]));
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: [$this->exemption(overrides: ['learnerId' => ''])]));

		$byEmail = (new RunningExemptions())->regulationsFor(
			keys: ['anna', 'anna@example.org'],
			exemptions: [$this->exemption(overrides: ['learnerId' => 'anna@example.org'])],
			now: new DateTimeImmutable('2027-06-15')
		);
		$this->assertSame(expected: ['bhv' => true], actual: $byEmail);
	}

	/**
	 * Several exemptions give one entry per regulation, and a lapsed one does not hide a running one.
	 *
	 * @return void
	 */
	public function testSeveralExemptionsCollectByRegulation(): void {
		$slugs = $this->runningOn(
			exemptions: [
				$this->exemption(overrides: ['regulationSlug' => 'bhv']),
				$this->exemption(overrides: ['regulationSlug' => 'bhv', 'validUntil' => '2027-01-31']),
				$this->exemption(overrides: ['regulationSlug' => 'nen']),
				$this->exemption(overrides: ['regulationSlug' => 'gone', 'validUntil' => '2027-02-01']),
			]
		);

		$this->assertSame(expected: ['bhv' => true, 'nen' => true], actual: $slugs);
		$this->assertSame(expected: [], actual: $this->runningOn(exemptions: []));
	}
}//end class
