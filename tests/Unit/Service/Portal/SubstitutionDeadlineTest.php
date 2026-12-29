<?php

/**
 * Tests for SubstitutionDeadline: the deadline of a course date and the refusal once it passed.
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Portal\SubstitutionDeadline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SubstitutionDeadline.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\SubstitutionDeadline::class)]
class SubstitutionDeadlineTest extends TestCase {

	/**
	 * The default deadline is noon on the working day before the first course day.
	 *
	 * @return void
	 */
	public function testDefaultDeadlineIsNoonTheDayBefore(): void {
		// 2027-01-13 is a Wednesday.
		$moment = (new SubstitutionDeadline())->moment([], '2027-01-13');

		self::assertSame('2027-01-12 12:00', $moment?->format('Y-m-d H:i'));
		self::assertSame('Europe/Amsterdam', $moment?->getTimezone()->getName());
	}

	/**
	 * A first course day on a Monday or Sunday falls back to the Friday before.
	 *
	 * @return void
	 */
	public function testWeekendIsSkipped(): void {
		$deadline = new SubstitutionDeadline();

		// 2027-01-11 is a Monday, 2027-01-10 a Sunday.
		self::assertSame('2027-01-08 12:00', $deadline->moment([], '2027-01-11')?->format('Y-m-d H:i'));
		self::assertSame('2027-01-08 12:00', $deadline->moment([], '2027-01-10')?->format('Y-m-d H:i'));
	}

	/**
	 * An explicit substituteUntil wins, shown in Amsterdam time.
	 *
	 * @return void
	 */
	public function testExplicitDeadlineWins(): void {
		$moment = (new SubstitutionDeadline())->moment(['substituteUntil' => '2027-01-05T10:00:00+00:00'], '2027-01-13');

		self::assertSame('2027-01-05 11:00', $moment?->format('Y-m-d H:i'));
	}

	/**
	 * An unreadable explicit value falls back to the default rule.
	 *
	 * @return void
	 */
	public function testUnreadableExplicitValueFallsBack(): void {
		$moment = (new SubstitutionDeadline())->moment(['substituteUntil' => 'not a date'], '2027-01-13');

		self::assertSame('2027-01-12 12:00', $moment?->format('Y-m-d H:i'));
	}

	/**
	 * Without a first course day, and without an explicit value, there is no deadline.
	 *
	 * @return void
	 */
	public function testNoCourseDayMeansNoDeadline(): void {
		$deadline = new SubstitutionDeadline();

		self::assertNull($deadline->moment([], null));
		self::assertNull($deadline->moment([], 'tomorrow-ish'));
	}

	/**
	 * Until and at the deadline there is no refusal; after it the refusal names the day and hour.
	 *
	 * @return void
	 */
	public function testRefusalOnlyAfterTheDeadline(): void {
		$deadline = new SubstitutionDeadline();
		$zone = new DateTimeZone('Europe/Amsterdam');
		$limit = new DateTimeImmutable('2027-01-13 12:00', $zone);

		self::assertNull($deadline->refusal(null, $limit));
		self::assertNull($deadline->refusal($limit, $limit));
		self::assertSame(
			'Vervangen kan tot woensdag 12:00 uur. Bel de planning.',
			$deadline->refusal($limit, new DateTimeImmutable('2027-01-13 12:01', $zone))
		);
	}
}
