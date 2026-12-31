<?php

/**
 * Unit tests for LeaveToDecide: the rows of Leave requests on a head's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeZone;
use OCA\Learniq\Service\Today\LeaveToDecide;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */
class LeaveToDecideTest extends TestCase {

	/**
	 * An IL10N that speaks Dutch: the card's sentences in Dutch, and Dutch dates.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$dutch = [
			'%1$s on %2$s'           => '%1$s op %2$s',
			'%1$s from %2$s to %3$s' => '%1$s van %2$s tot en met %3$s',
			'A pupil'                => 'Een leerling',
			'Leave requested'        => 'Verlof aangevraagd',
		];
		$l10n  = $this->createMock(IL10N::class);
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
			static function (string $singular, string $plural, int $count): string {
				$form = $plural;
				if ($count === 1) {
					$form = $singular;
				}

				return str_replace(search: '%n', replace: (string)$count, subject: $form);
			}
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		return $l10n;
	}//end l10n()

	/**
	 * A leave request.
	 *
	 * @param string $id        The id.
	 * @param string $learner   The pupil's profile id.
	 * @param string $from      First day.
	 * @param string $until     Last day.
	 * @param string $reason    Why.
	 * @param string $decideBy  Decide by.
	 * @param string $lifecycle Its state.
	 *
	 * @return array<string, mixed>
	 */
	private static function request(string $id, string $learner, string $from, string $until, string $reason, string $decideBy, string $lifecycle='submitted'): array {
		return [
			'id'         => $id,
			'learnerRef' => $learner,
			'dateFrom'   => $from,
			'dateTo'     => $until,
			'reason'     => $reason,
			'decideBy'   => $decideBy,
			'lifecycle'  => $lifecycle,
		];
	}//end request()

	/**
	 * The board's two requests: Tim's (decide first) is listed above Lisa's, a decided one is left out, and the
	 * answer says how many wait.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-two-requests-wait-for-jeroen-smit
	 * @spec   openspec/specs/attendance/spec.md#scenario-two-requests-wait
	 */
	public function testTheBoardsTwoRequestsTheOneToDecideFirstOnTop(): void {
		$profiles = [
			'p-lisa' => ['fullName' => 'Lisa van Dijk', 'groupLabel' => 'H4b'],
			'p-tim'  => ['fullName' => '', 'givenName' => 'Tim', 'familyName' => 'Bos', 'groupLabel' => 'V4c'],
		];
		$requests = [
			self::request('r-lisa', 'p-lisa', '2026-10-30', '2026-10-30', 'Bruiloft in de familie.', '2026-10-20'),
			self::request('r-tim', 'p-tim', '2026-11-05', '2026-11-05', 'Wedstrijddag topsport', '2026-10-15'),
			self::request('r-old', 'p-lisa', '2026-09-01', '2026-09-01', 'Verhuizing', '2026-08-20', 'allowed'),
		];

		$answer = (new LeaveToDecide(l10n: $this->l10n()))->rows(requests: $requests, profiles: $profiles, zone: new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame(2, $answer['waiting']);
		$this->assertSame('2 new', $answer['pill']);
		$this->assertSame(
			[
				['id' => 'r-tim', 'title' => 'Tim Bos · V4c', 'line' => 'Wedstrijddag topsport op donderdag 5 november', 'openPath' => '/attendance/leave/r-tim'],
				['id' => 'r-lisa', 'title' => 'Lisa van Dijk · H4b', 'line' => 'Bruiloft in de familie op vrijdag 30 oktober', 'openPath' => '/attendance/leave/r-lisa'],
			],
			$answer['rows']
		);
	}//end testTheBoardsTwoRequestsTheOneToDecideFirstOnTop()

	/**
	 * A request over more days names its first and last day; one across two months names both months.
	 *
	 * @return void
	 */
	public function testARequestOverMoreDaysNamesItsFirstAndLastDay(): void {
		$requests = [
			self::request('r-1', 'p-1', '2026-11-26', '2026-11-27', 'Begrafenis van een oudoom in Groningen.', '2026-10-13'),
			self::request('r-2', 'p-1', '2026-11-30', '2026-12-01', 'Familiebezoek', '2026-10-14'),
		];

		$rows = (new LeaveToDecide(l10n: $this->l10n()))->rows(requests: $requests, profiles: [], zone: new DateTimeZone('Europe/Amsterdam'))['rows'];

		$this->assertSame('Begrafenis van een oudoom in Groningen van donderdag 26 tot en met vrijdag 27 november', $rows[0]['line']);
		$this->assertSame('Familiebezoek van maandag 30 november tot en met dinsdag 1 december', $rows[1]['line']);
		$this->assertSame('Een leerling', $rows[0]['title']);
	}//end testARequestOverMoreDaysNamesItsFirstAndLastDay()

	/**
	 * Nothing waits: no rows.
	 *
	 * @return void
	 */
	public function testNothingWaitingGivesNoRows(): void {
		$answer = (new LeaveToDecide(l10n: $this->l10n()))->rows(
			requests: [self::request('r-1', 'p-1', '2026-11-26', '2026-11-26', 'Bruiloft', '2026-10-13', 'refused')],
			profiles: [],
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertSame(['rows' => [], 'waiting' => 0, 'pill' => ''], $answer);
	}//end testNothingWaitingGivesNoRows()

	/**
	 * A request without a reason reads "Leave requested"; without a readable
	 * first day it is the reason alone.
	 *
	 * @return void
	 */
	public function testNoReasonAndNoDayReadAsLeaveRequested(): void {
		$rows = (new LeaveToDecide(l10n: $this->l10n()))->rows(
			requests: [self::request('r-1', 'p-1', '', '', ' . ', '2026-10-13')],
			profiles: [],
			zone: new DateTimeZone('Europe/Amsterdam')
		)['rows'];

		$this->assertSame('Verlof aangevraagd', $rows[0]['line']);
	}//end testNoReasonAndNoDayReadAsLeaveRequested()
}//end class
