<?php

/**
 * Learniq SubstitutionDeadline unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Portal\SubstitutionDeadline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the substitution deadline of a course date and the refusal once it passed.
 */
#[CoversClass(SubstitutionDeadline::class)]
class SubstitutionDeadlineTest extends TestCase {

	/**
	 * The class under test.
	 *
	 * @var SubstitutionDeadline
	 */
	private SubstitutionDeadline $deadline;

	/**
	 * Set up the class under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->deadline = new SubstitutionDeadline();
	}//end setUp()

	/**
	 * Without `substituteUntil` the deadline is the working day before the first
	 * course day at 12.00, Amsterdam time.
	 *
	 * @param string $firstDay The first course day.
	 * @param string $expected The expected deadline, Amsterdam time.
	 *
	 * @return void
	 */
	#[DataProvider('defaultDeadlineProvider')]
	public function testDefaultDeadlineIsTheWorkingDayBeforeAtNoon(string $firstDay, string $expected): void {
		$moment = $this->deadline->moment([], $firstDay);

		$this->assertInstanceOf(DateTimeImmutable::class, $moment);
		$this->assertSame($expected, $moment->format('Y-m-d H:i'));
		$this->assertSame('Europe/Amsterdam', $moment->getTimezone()->getName());
	}//end testDefaultDeadlineIsTheWorkingDayBeforeAtNoon()

	/**
	 * First course days and their default deadlines.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function defaultDeadlineProvider(): array {
		return [
			'wednesday start, tuesday deadline'      => ['2027-01-13', '2027-01-12 12:00'],
			'monday start, friday before'            => ['2027-01-11', '2027-01-08 12:00'],
			'sunday start, friday before'            => ['2027-01-17', '2027-01-15 12:00'],
			'saturday start, friday before'          => ['2027-01-16', '2027-01-15 12:00'],
			'tuesday start in summer time, monday'   => ['2027-07-06', '2027-07-05 12:00'],
		];
	}//end defaultDeadlineProvider()

	/**
	 * The cohort's own `substituteUntil` wins over the default rule, read in Amsterdam time.
	 *
	 * @return void
	 */
	public function testExplicitSubstituteUntilWins(): void {
		$moment = $this->deadline->moment(['substituteUntil' => '2027-01-05T09:30:00Z'], '2027-01-13');

		$this->assertInstanceOf(DateTimeImmutable::class, $moment);
		$this->assertSame('2027-01-05 10:30', $moment->format('Y-m-d H:i'));
		$this->assertSame('Europe/Amsterdam', $moment->getTimezone()->getName());
	}//end testExplicitSubstituteUntilWins()

	/**
	 * An unreadable or blank `substituteUntil` falls back to the default rule.
	 *
	 * @param string $value The cohort's value.
	 *
	 * @return void
	 */
	#[DataProvider('fallbackValueProvider')]
	public function testUnreadableOrBlankSubstituteUntilFallsBack(string $value): void {
		$moment = $this->deadline->moment(['substituteUntil' => $value], '2027-01-13');

		$this->assertInstanceOf(DateTimeImmutable::class, $moment);
		$this->assertSame('2027-01-12 12:00', $moment->format('Y-m-d H:i'));
	}//end testUnreadableOrBlankSubstituteUntilFallsBack()

	/**
	 * Values that fall back to the default rule.
	 *
	 * @return array<string,array{string}>
	 */
	public static function fallbackValueProvider(): array {
		return [
			'not a date' => ['geen idee'],
			'blank'      => ['   '],
		];
	}//end fallbackValueProvider()

	/**
	 * A booking without a known first course day has no deadline yet.
	 *
	 * @param string|null $firstDay The first course day.
	 *
	 * @return void
	 */
	#[DataProvider('unknownFirstDayProvider')]
	public function testNoDeadlineWithoutAFirstCourseDay(?string $firstDay): void {
		$this->assertNull($this->deadline->moment([], $firstDay));
	}//end testNoDeadlineWithoutAFirstCourseDay()

	/**
	 * First course days that are not known.
	 *
	 * @return array<string,array{?string}>
	 */
	public static function unknownFirstDayProvider(): array {
		return [
			'none planned'  => [null],
			'empty'         => [''],
			'wrong format'  => ['13-01-2027'],
		];
	}//end unknownFirstDayProvider()

	/**
	 * While the deadline has not passed a substitute may still be sent.
	 *
	 * @return void
	 */
	public function testNoRefusalUpToAndAtTheDeadline(): void {
		$zone     = new DateTimeZone('Europe/Amsterdam');
		$deadline = new DateTimeImmutable('2027-01-12 12:00', $zone);

		$this->assertNull($this->deadline->refusal($deadline, new DateTimeImmutable('2027-01-12 11:59', $zone)));
		$this->assertNull($this->deadline->refusal($deadline, $deadline));
		$this->assertNull($this->deadline->refusal(null, new DateTimeImmutable('2030-01-01', $zone)));
	}//end testNoRefusalUpToAndAtTheDeadline()

	/**
	 * Once the deadline passed the refusal names its weekday and time in Dutch.
	 *
	 * @return void
	 */
	public function testRefusalNamesTheDeadlineDayAndTime(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');

		$this->assertSame(
			'Vervangen kan tot dinsdag 12:00 uur. Bel de planning.',
			$this->deadline->refusal(
				new DateTimeImmutable('2027-01-12 12:00', $zone),
				new DateTimeImmutable('2027-01-12 12:01', $zone)
			)
		);
		$this->assertSame(
			'Vervangen kan tot zondag 09:15 uur. Bel de planning.',
			$this->deadline->refusal(
				new DateTimeImmutable('2027-01-17 09:15', $zone),
				new DateTimeImmutable('2027-01-18 08:00', $zone)
			)
		);
	}//end testRefusalNamesTheDeadlineDayAndTime()
}//end class
