<?php

/**
 * Unit tests for AbsenceToReport: the rows of To report to the attendance officer on a head's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeZone;
use OCA\Learniq\Service\Today\AbsenceReportRule;
use OCA\Learniq\Service\Today\AbsenceToReport;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */
class AbsenceToReportTest extends TestCase {

	/**
	 * An IL10N that speaks Dutch: the card's sentences in Dutch, and Dutch dates.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$dutch = [
			'no contact with home yet' => 'nog geen contact met thuis',
			'last contact on %s'       => 'laatste contact op %s',
			'Mentor %1$s · %2$s'       => 'Mentor %1$s · %2$s',
			'A pupil'                  => 'Een leerling',
		];
		$l10n  = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]) use ($dutch): string {
				$text = ($dutch[$text] ?? $text);
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%'.($index + 1).'$s', (string)$value, $text);
				}

				return str_replace('%s', (string)($parameters[0] ?? ''), $text);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count): string {
				$form = '%n lesuren';
				if ($count === 1) {
					$form = '%n lesuur';
				}

				return str_replace('%n', (string)$count, $form);
			}
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		return $l10n;
	}//end l10n()

	/**
	 * An attendance flag.
	 *
	 * @param string $id        The id.
	 * @param string $learner   The pupil's user id.
	 * @param float  $hours     Lesson hours.
	 * @param string $kind      The flag kind.
	 * @param string $lifecycle Its state.
	 * @param array  $steps     Its interventions.
	 *
	 * @return array<string, mixed>
	 */
	private static function flag(
		string $id,
		string $learner,
		float $hours,
		string $kind='signal-verzuim',
		string $lifecycle='open',
		array $steps=[]
	): array {
		return [
			'id'            => $id,
			'learnerId'     => $learner,
			'metricValue'   => $hours,
			'flagKind'      => $kind,
			'lifecycle'     => $lifecycle,
			'mentorId'      => 'mentor-'.$learner,
			'interventions' => $steps,
		];
	}//end flag()

	/**
	 * The board's three pupils, the most hours on top; an early warning, a reported flag and a course
	 * requirement are left out, and a pupil with two flags is one row.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-three-pupils-missed-16-lesson-hours-or-more
	 */
	public function testTheBoardsThreePupilsMostHoursFirst(): void {
		$flags  = [
			self::flag(id: 'f-milan', learner: 'milan', hours: 16.0),
			self::flag(
				id: 'f-kevin',
				learner: 'kevin',
				hours: 19.25,
				steps: [
					['recordedBy' => 'tw', 'recordedAt' => '2026-09-22T10:00:00+02:00', 'note' => 'Gebeld.'],
					['recordedBy' => 'tw', 'recordedAt' => '2026-09-29T16:00:00+02:00', 'note' => 'Ouders gesproken.'],
				]
			),
			self::flag(id: 'f-sara', learner: 'sara', hours: 17.0, lifecycle: 'in-handling'),
			self::flag(id: 'f-sara-old', learner: 'sara', hours: 12.0, kind: 'thuiszitter'),
			self::flag(id: 'f-early', learner: 'noor', hours: 11.0),
			self::flag(id: 'f-done', learner: 'tim', hours: 30.0, lifecycle: 'reported'),
			self::flag(id: 'f-course', learner: 'lisa', hours: 40.0, kind: 'attendance-requirement'),
		];
		$pupils = [
			'kevin' => ['fullName' => 'Kevin de Groot', 'groupLabel' => 'H5b'],
			'sara'  => ['givenName' => 'Sara', 'familyName' => 'Yildiz', 'groupLabel' => 'H4c'],
			'milan' => ['fullName' => 'Milan Peeters', 'groupLabel' => 'V6a'],
		];
		$staff  = [
			'mentor-kevin' => ['name' => 'Thomas Willems'],
			'mentor-sara'  => ['name' => 'Laura Jansen'],
			'mentor-milan' => ['name' => 'Bas Mulder'],
		];

		$answer = (new AbsenceToReport(l10n: $this->l10n()))->rows(
			flags: $flags,
			pupils: $pupils,
			staff: $staff,
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		self::assertSame(expected: 3, actual: $answer['pupils']);
		self::assertSame(
			expected: [
				['Kevin de Groot · H5b', 'Mentor Thomas Willems · laatste contact op 29 september', '19 lesuren', '/attendance/flags/f-kevin'],
				['Sara Yildiz · H4c', 'Mentor Laura Jansen · nog geen contact met thuis', '17 lesuren', '/attendance/flags/f-sara'],
				['Milan Peeters · V6a', 'Mentor Bas Mulder · nog geen contact met thuis', '16 lesuren', '/attendance/flags/f-milan'],
			],
			actual: array_map(
				static fn (array $row): array => [$row['title'], $row['line'], $row['hours'], $row['openPath']],
				$answer['rows']
			)
		);
		self::assertSame(expected: 'Kevin de Groot', actual: $answer['rows'][0]['name']);
	}//end testTheBoardsThreePupilsMostHoursFirst()

	/**
	 * A pupil with several flags shows the one with the most lesson hours, whatever the order.
	 *
	 * @return void
	 */
	public function testTheFlagWithTheMostHoursOfAPupilWins(): void {
		$answer = (new AbsenceToReport(l10n: $this->l10n()))->rows(
			flags: [
				self::flag(id: 'f-low', learner: 'milan', hours: 16.0),
				self::flag(id: 'f-high', learner: 'milan', hours: 20.0),
				self::flag(id: 'f-mid', learner: 'milan', hours: 18.0),
			],
			pupils: [],
			staff: [],
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		self::assertSame(expected: 1, actual: $answer['pupils']);
		self::assertSame(expected: 'f-high', actual: $answer['rows'][0]['id']);
		self::assertSame(expected: 20, actual: $answer['rows'][0]['count']);
	}//end testTheFlagWithTheMostHoursOfAPupilWins()

	/**
	 * Which flags the school must still report.
	 *
	 * @return void
	 */
	public function testWhichFlagsAreToReport(): void {
		self::assertTrue(condition: AbsenceToReport::toReport(flag: self::flag(id: 'a', learner: 'a', hours: 16.0)));
		self::assertFalse(condition: AbsenceToReport::toReport(flag: self::flag(id: 'b', learner: 'b', hours: 15.9)));
		self::assertTrue(condition: AbsenceToReport::toReport(flag: self::flag(id: 'c', learner: 'c', hours: 0.0, kind: 'langdurig-relatief-verzuim')));
		$home = self::flag(id: 'd', learner: 'd', hours: 0.0, kind: 'thuiszitter', lifecycle: 'in-handling');
		self::assertTrue(condition: AbsenceToReport::toReport(flag: $home));
		self::assertFalse(condition: AbsenceToReport::toReport(flag: self::flag(id: 'e', learner: 'e', hours: 20.0, lifecycle: 'resolved')));
		self::assertFalse(condition: AbsenceToReport::toReport(flag: self::flag(id: 'f', learner: 'f', hours: 20.0, kind: 'attendance-requirement')));
		self::assertFalse(condition: AbsenceToReport::toReport(flag: ['learnerId' => 'g', 'lifecycle' => 'open']));
	}//end testWhichFlagsAreToReport()

	/**
	 * The rule instance answers what the static check answers, and the statutory limit is the same one.
	 *
	 * @return void
	 */
	public function testTheRuleInstanceAgreesWithTheStaticCheck(): void {
		$rule = new AbsenceReportRule();
		self::assertTrue(condition: $rule->toReport(flag: self::flag(id: 'a', learner: 'a', hours: 16.0)));
		self::assertFalse(condition: $rule->toReport(flag: self::flag(id: 'b', learner: 'b', hours: 15.9)));
		self::assertFalse(condition: $rule->toReport(flag: self::flag(id: 'e', learner: 'e', hours: 20.0, lifecycle: 'resolved')));
		self::assertSame(expected: AbsenceReportRule::STATUTORY_HOURS, actual: AbsenceToReport::STATUTORY_HOURS);
	}//end testTheRuleInstanceAgreesWithTheStaticCheck()

	/**
	 * A pupil without a known name or mentor still gets a row; nothing to report reads no rows.
	 *
	 * @return void
	 */
	public function testUnknownPupilAndMentor(): void {
		$service = new AbsenceToReport(l10n: $this->l10n());
		$zone    = new DateTimeZone('Europe/Amsterdam');
		$flag    = self::flag(id: 'x', learner: 'x', hours: 1.0, kind: 'thuiszitter');
		unset($flag['mentorId']);

		$answer = $service->rows(flags: [$flag], pupils: [], staff: [], zone: $zone);
		self::assertSame(expected: 'Een leerling', actual: $answer['rows'][0]['title']);
		self::assertSame(expected: 'nog geen contact met thuis', actual: $answer['rows'][0]['line']);
		self::assertSame(expected: '1 lesuur', actual: $answer['rows'][0]['hours']);

		self::assertSame(expected: ['rows' => [], 'pupils' => 0], actual: $service->rows(flags: [], pupils: [], staff: [], zone: $zone));
	}//end testUnknownPupilAndMentor()
	/**
	 * A flag without a pupil is skipped, an unreadable hour count reads as none, and a step that is not a
	 * record does not end the walk over the steps.
	 *
	 * @return void
	 */
	public function testFlagWithoutPupilAndUnreadableHours(): void {
		$service  = new AbsenceToReport(l10n: $this->l10n());
		$nobody   = self::flag(id: 'n', learner: '', hours: 30.0, kind: 'thuiszitter');
		$odd      = self::flag(
			id: 'y',
			learner: 'y',
			hours: 0.0,
			kind: 'thuiszitter',
			steps: ['not a step', ['recordedAt' => '2026-09-29T16:00:00+02:00']]
		);
		$odd['metricValue'] = 'onbekend';

		$answer = $service->rows(
			flags: [$nobody, $odd],
			pupils: [],
			staff: ['mentor-y' => ['name' => 'Bas Mulder']],
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		self::assertSame(expected: 1, actual: $answer['pupils']);
		self::assertSame(expected: 'y', actual: $answer['rows'][0]['id']);
		self::assertSame(expected: 0, actual: $answer['rows'][0]['count']);
		self::assertSame(expected: 'Mentor Bas Mulder · laatste contact op 29 september', actual: $answer['rows'][0]['line']);
	}//end testFlagWithoutPupilAndUnreadableHours()
}//end class
