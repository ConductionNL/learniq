<?php
/**
 * SubstitutionDeadline test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
use PHPUnit\Framework\TestCase;

/**
 * The substitution deadline is the cohort's own, else noon on the working day before the first course day.
 */
class SubstitutionDeadlineTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var SubstitutionDeadline
	 */
	private SubstitutionDeadline $deadline;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->deadline = new SubstitutionDeadline();
	}//end setUp()

	/**
	 * A course day on a Wednesday has its deadline on Tuesday at 12.00, Amsterdam time.
	 *
	 * @return void
	 */
	public function testDefaultIsNoonOnTheDayBefore(): void {
		$moment = $this->deadline->moment(cohort: [], firstDay: '2027-01-13');

		$this->assertNotNull(actual: $moment);
		$this->assertSame(expected: '2027-01-12 12:00', actual: $moment->format('Y-m-d H:i'));
		$this->assertSame(expected: 'Europe/Amsterdam', actual: $moment->getTimezone()->getName());
	}//end testDefaultIsNoonOnTheDayBefore()

	/**
	 * A course day on a Monday has its deadline on the Friday before, not on the weekend.
	 *
	 * @return void
	 */
	public function testDefaultSkipsTheWeekend(): void {
		$moment = $this->deadline->moment(cohort: [], firstDay: '2027-01-11');

		$this->assertNotNull(actual: $moment);
		$this->assertSame(expected: '2027-01-08 12:00', actual: $moment->format('Y-m-d H:i'));
	}//end testDefaultSkipsTheWeekend()

	/**
	 * The cohort's own substituteUntil wins over the default rule, shown in Amsterdam time.
	 *
	 * @return void
	 */
	public function testExplicitDeadlineWins(): void {
		$moment = $this->deadline->moment(cohort: ['substituteUntil' => '2027-01-05T10:00:00+00:00'], firstDay: '2027-01-13');

		$this->assertNotNull(actual: $moment);
		$this->assertSame(expected: '2027-01-05 11:00', actual: $moment->format('Y-m-d H:i'));
	}//end testExplicitDeadlineWins()

	/**
	 * An unreadable substituteUntil falls back to the default rule.
	 *
	 * @return void
	 */
	public function testUnreadableExplicitDeadlineFallsBack(): void {
		$moment = $this->deadline->moment(cohort: ['substituteUntil' => 'not a date'], firstDay: '2027-01-13');

		$this->assertNotNull(actual: $moment);
		$this->assertSame(expected: '2027-01-12 12:00', actual: $moment->format('Y-m-d H:i'));
	}//end testUnreadableExplicitDeadlineFallsBack()

	/**
	 * Without a first course day (or with a bad one) there is no deadline yet.
	 *
	 * @return void
	 */
	public function testNoCourseDayMeansNoDeadline(): void {
		$this->assertNull(actual: $this->deadline->moment(cohort: [], firstDay: null));
		$this->assertNull(actual: $this->deadline->moment(cohort: [], firstDay: 'soon'));
	}//end testNoCourseDayMeansNoDeadline()

	/**
	 * Nothing is refused without a deadline or up to and including the deadline itself.
	 *
	 * @return void
	 */
	public function testNoRefusalBeforeOrAtTheDeadline(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$deadline = new DateTimeImmutable('2027-01-12 12:00', $zone);

		$this->assertNull(actual: $this->deadline->refusal(deadline: null, now: new DateTimeImmutable('2027-01-20', $zone)));
		$this->assertNull(actual: $this->deadline->refusal(deadline: $deadline, now: new DateTimeImmutable('2027-01-12 11:59', $zone)));
		$this->assertNull(actual: $this->deadline->refusal(deadline: $deadline, now: $deadline));
	}//end testNoRefusalBeforeOrAtTheDeadline()

	/**
	 * After the deadline the refusal names the Dutch weekday and the time.
	 *
	 * @return void
	 */
	public function testRefusalNamesTheWeekdayAndTime(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$deadline = new DateTimeImmutable('2027-01-12 12:00', $zone);

		$this->assertSame(
			expected: 'Vervangen kan tot dinsdag 12:00 uur. Bel de planning.',
			actual: $this->deadline->refusal(deadline: $deadline, now: new DateTimeImmutable('2027-01-12 12:01', $zone))
		);
	}//end testRefusalNamesTheWeekdayAndTime()
}//end class
