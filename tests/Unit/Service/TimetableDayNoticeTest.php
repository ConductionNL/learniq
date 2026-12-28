<?php

/**
 * Learniq TimetableDayNotice unit tests.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\TimetableDayNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The words of a group's day-of-changes message.
 */
#[CoversClass(\OCA\Learniq\Service\TimetableDayNotice::class)]
class TimetableDayNoticeTest extends TestCase {

	/**
	 * Fenna's Monday 5 October: economie moved, lichamelijke opvoeding cancelled, the rest as planned.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function monday(): array {
		return [
			['title' => 'Lichamelijke opvoeding', 'lessonHour' => 7, 'startsAt' => '2026-10-05T14:30:00+02:00', 'location' => 'Gymzaal', 'lifecycle' => 'cancelled', 'changeReasonKind' => 'teacher-absence'],
			['title' => 'Nederlands', 'lessonHour' => 1, 'startsAt' => '2026-10-05T08:30:00+02:00', 'location' => 'Lokaal 1.12', 'lifecycle' => 'scheduled'],
			['title' => 'Economie', 'lessonHour' => 3, 'startsAt' => '2026-10-05T10:30:00+02:00', 'location' => 'Lokaal 0.21', 'lifecycle' => 'scheduled', 'changeReasonKind' => 'room-unavailable'],
		];
	}//end monday()

	/**
	 * The board's message, in the order of the day.
	 *
	 * @return void
	 */
	public function testTheBoardsMonday(): void {
		self::assertSame('Roosterwijziging voor maandag 5 oktober', (new TimetableDayNotice())->subject(day: '2026-10-05'));
		self::assertSame(
			'Economie zit het 3e uur in lokaal 0.21. Het 7e uur lichamelijke opvoeding vervalt.',
			(new TimetableDayNotice())->text(sessions: $this->monday())
		);
	}//end testTheBoardsMonday()

	/**
	 * Without a lesson hour the start time is named; a substitute is told without a name.
	 *
	 * @return void
	 */
	public function testStartTimeAndSubstitute(): void {
		self::assertSame(
			'Frans om 13:30 uur vervalt.',
			(new TimetableDayNotice())->sentence(session: ['title' => 'Frans', 'startsAt' => '2026-10-07T11:30:00Z', 'lifecycle' => 'cancelled'])
		);
		self::assertSame(
			'Het 6e uur Frans vervalt.',
			(new TimetableDayNotice())->sentence(session: ['title' => 'Frans', 'lessonHour' => 6, 'lifecycle' => 'cancelled'])
		);
		self::assertSame(
			'Frans om 13:30 uur vervalt.',
			(new TimetableDayNotice())->sentence(session: ['title' => 'Frans', 'startsAt' => '2026-10-07T11:30:00Z', 'lifecycle' => 'cancelled'])
		);
		self::assertSame(
			'Engels krijg je het 4e uur van een invaller.',
			(new TimetableDayNotice())->sentence(session: ['title' => 'Engels', 'lessonHour' => 4, 'substituteTeacherId' => 'vo-docent-07', 'lifecycle' => 'scheduled'])
		);
	}//end testStartTimeAndSubstitute()

	/**
	 * Only a cancelled, substituted, moved or reasoned lesson counts as changed.
	 *
	 * @return void
	 */
	public function testWhatCountsAsChanged(): void {
		self::assertFalse((new TimetableDayNotice())->isChanged(session: ['lifecycle' => 'scheduled', 'changeReasonKind' => '']));
		self::assertTrue((new TimetableDayNotice())->isChanged(session: ['lifecycle' => 'scheduled', 'movedAt' => '2026-10-05T07:00:00Z']));
		self::assertTrue((new TimetableDayNotice())->isChanged(session: ['lifecycle' => 'cancelled']));
		self::assertSame('2026-10-05', (new TimetableDayNotice())->dayOf(startsAt: '2026-10-04T22:30:00Z'));
		self::assertSame('', (new TimetableDayNotice())->dayOf(startsAt: null));
	}//end testWhatCountsAsChanged()

	/**
	 * The fallbacks: no readable day, no title, no hour or start, no room, an
	 * abbreviation kept as written, and lessons without a start last.
	 *
	 * @return void
	 */
	public function testFallbacks(): void {
		self::assertSame(expected: 'Roosterwijziging', actual: (new TimetableDayNotice())->subject(day: 'maandag'));
		self::assertSame(expected: '', actual: (new TimetableDayNotice())->dayOf(startsAt: 'not a moment'));
		self::assertSame(expected: '', actual: (new TimetableDayNotice())->dayOf(startsAt: '  '));
		self::assertSame(
			expected: 'De les vandaag vervalt.',
			actual: (new TimetableDayNotice())->sentence(session: ['title' => ' ', 'startsAt' => 'garbage', 'lifecycle' => 'cancelled'])
		);
		self::assertSame(
			expected: 'Wiskunde is het 2e uur anders dan in je rooster.',
			actual: (new TimetableDayNotice())->sentence(session: ['title' => 'wiskunde', 'lessonHour' => '2', 'movedAt' => '2026-10-05T07:00:00Z'])
		);
		self::assertSame(
			expected: 'Het 3e uur CKV vervalt.',
			actual: (new TimetableDayNotice())->sentence(session: ['title' => 'CKV', 'lessonHour' => 3, 'lifecycle' => 'cancelled'])
		);
		self::assertSame(
			expected: 'Biologie zit het 1e uur in BIO-lab.',
			actual: (new TimetableDayNotice())->sentence(session: ['title' => 'Biologie', 'lessonHour' => 1, 'location' => 'BIO-lab', 'changeReasonKind' => 'room'])
		);
		self::assertSame(
			expected: 'Het 1e uur biologie vervalt. Muziek vandaag vervalt.',
			actual: (new TimetableDayNotice())->text(
				sessions: [
					['title' => 'Muziek', 'lifecycle' => 'cancelled'],
					['title' => 'Biologie', 'lessonHour' => 1, 'startsAt' => '2026-10-05T08:30:00+02:00', 'lifecycle' => 'cancelled'],
				]
			)
		);
	}//end testFallbacks()
}//end class
