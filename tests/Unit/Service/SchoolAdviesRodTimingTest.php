<?php

/**
 * Learniq SchoolAdviesRodTiming unit tests.
 *
 * A voorlopig advice is due to ROD only while it is given (level, date and
 * learner present), still in the voorlopig lifecycle and not yet sent.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-exchange/spec.md#requirement-the-voorlopig-school-advice-goes-to-rod-when-it-is-given
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SchoolAdviesRodTiming;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SchoolAdviesRodTiming::voorlopigDue.
 */
#[CoversClass(SchoolAdviesRodTiming::class)]
final class SchoolAdviesRodTimingTest extends TestCase {

	/**
	 * A given advice that has not been sent yet.
	 *
	 * @return array<string, mixed> The advice.
	 */
	private static function given(): array {
		return [
			'voorlopigAdviesLevel' => 'havo',
			'voorlopigAdviesDate'  => '2026-12-01',
			'learnerId'            => 'learner-1',
		];
	}//end given()

	/**
	 * A given advice without a lifecycle or exchange job is due.
	 *
	 * @return void
	 */
	public function testAGivenAdviceThatWasNotSentIsDue(): void {
		$this->assertTrue((new SchoolAdviesRodTiming())->voorlopigDue(advies: self::given()));
	}//end testAGivenAdviceThatWasNotSentIsDue()

	/**
	 * An explicit voorlopig lifecycle is due too.
	 *
	 * @return void
	 */
	public function testAnExplicitVoorlopigLifecycleIsDue(): void {
		$advies = self::given() + ['lifecycle' => 'voorlopig', 'voorlopigExchangeJobId' => ''];

		$this->assertTrue((new SchoolAdviesRodTiming())->voorlopigDue(advies: $advies));
	}//end testAnExplicitVoorlopigLifecycleIsDue()

	/**
	 * An advice missing any of its three required fields is not due.
	 *
	 * @param string $field The field left out or emptied.
	 *
	 * @return void
	 */
	#[DataProvider('requiredFields')]
	public function testAnAdviceWithoutARequiredFieldIsNotDue(string $field): void {
		$timing = new SchoolAdviesRodTiming();

		$missing = self::given();
		unset($missing[$field]);
		$this->assertFalse($timing->voorlopigDue(advies: $missing), $field . ' missing');

		$empty = self::given();
		$empty[$field] = '';
		$this->assertFalse($timing->voorlopigDue(advies: $empty), $field . ' empty');
	}//end testAnAdviceWithoutARequiredFieldIsNotDue()

	/**
	 * The three fields a due advice needs.
	 *
	 * @return array<string, array<int, string>> The field names.
	 */
	public static function requiredFields(): array {
		return [
			'level'   => ['voorlopigAdviesLevel'],
			'date'    => ['voorlopigAdviesDate'],
			'learner' => ['learnerId'],
		];
	}//end requiredFields()

	/**
	 * An advice past the voorlopig lifecycle is not due.
	 *
	 * @return void
	 */
	public function testAnAdviceThatLeftTheVoorlopigLifecycleIsNotDue(): void {
		$advies = self::given() + ['lifecycle' => 'definitief'];

		$this->assertFalse((new SchoolAdviesRodTiming())->voorlopigDue(advies: $advies));
	}//end testAnAdviceThatLeftTheVoorlopigLifecycleIsNotDue()

	/**
	 * An advice that already has an exchange job was sent, so it is not due again.
	 *
	 * @return void
	 */
	public function testAnAdviceWithAnExchangeJobIsNotDueAgain(): void {
		$advies = self::given() + ['voorlopigExchangeJobId' => 'job-9'];

		$this->assertFalse((new SchoolAdviesRodTiming())->voorlopigDue(advies: $advies));
	}//end testAnAdviceWithAnExchangeJobIsNotDueAgain()
}//end class
