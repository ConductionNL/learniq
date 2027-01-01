<?php

/**
 * The rows of Leave requests on a head's Today (board vaartveld/LqRoleC, "Verlofaanvragen").
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IL10N;

/**
 * Builds the rows of Leave requests: each request that waits for a decision, with who asks and for what.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */
final class LeaveToDecide {
	use RowValues;
	use TodayDayText;

	/**
	 * Where a request opens, the detail page of the leave list (LeaveRequestDetail).
	 */
	public const DETAIL_PATH = '/attendance/leave/';

	/**
	 * The most rows the card lists; the header link opens the whole list.
	 */
	public const LIMIT = 5;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The requests that wait for a decision, the one to decide first on top.
	 *
	 * A request waits while its lifecycle is `submitted`. Its row is titled
	 * with the pupil's name and group ("Lisa van Dijk · H4b"); its line is the
	 * reason with the day or days asked ("Bruiloft in de familie op vrijdag
	 * 30 oktober"). The requests are listed by the date the school must
	 * decide by, then by their first day; at most LIMIT rows. `pill` is the
	 * card's header pill ("2 nieuw": every waiting request, not only the
	 * listed ones), empty when none waits.
	 *
	 * @param list<array<string, mixed>>          $requests The leave requests the reader may read.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles by id.
	 * @param DateTimeZone                        $zone     The reader's time zone.
	 *
	 * @return array{rows: list<array<string, string>>, waiting: int, pill: string}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
	 */
	public function rows(array $requests, array $profiles, DateTimeZone $zone): array {
		$waiting = self::waitingOf(requests: $requests);
		$rows    = [];
		foreach (array_slice($waiting, 0, self::LIMIT) as $request) {
			$id      = self::idOf(row: $request);
			$profile = (array)($profiles[(string)($request['learnerRef'] ?? '')] ?? []);
			$rows[]  = [
				'id'       => $id,
				'title'    => $this->who(profile: $profile),
				'line'     => $this->what(request: $request, zone: $zone),
				'openPath' => self::DETAIL_PATH.rawurlencode($id),
			];
		}

		return ['rows' => $rows, 'waiting' => count($waiting), 'pill' => $this->pillOf(waiting: count($waiting))];
	}//end rows()

	/**
	 * The requests that wait for a decision, the one to decide first on top.
	 *
	 * @param list<array<string, mixed>> $requests The leave requests the reader may read.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function waitingOf(array $requests): array {
		$waiting = array_values(
			array_filter(
				$requests,
				static fn ($request): bool => is_array($request) === true && ($request['lifecycle'] ?? '') === 'submitted'
			)
		);
		usort(
			$waiting,
			static fn (array $one, array $other): int => self::order(request: $one) <=> self::order(request: $other)
		);

		return $waiting;
	}//end waitingOf()

	/**
	 * The card's header pill ("2 new"), empty when no request waits.
	 *
	 * @param int $waiting How many requests wait.
	 *
	 * @return string
	 */
	private function pillOf(int $waiting): string {
		if ($waiting === 0) {
			return '';
		}

		return $this->l10n->n('%n new', '%n new', $waiting);
	}//end pillOf()

	/**
	 * Where a request sorts: by the date the school must decide by, then by its first day.
	 *
	 * @param array<string, mixed> $request The leave request.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function order(array $request): array {
		return [(string)($request['decideBy'] ?? ''), (string)($request['dateFrom'] ?? '')];
	}//end order()

	/**
	 * The pupil's name and group, "Lisa van Dijk · H4b".
	 *
	 * @param array<string, mixed> $profile The pupil's profile.
	 *
	 * @return string
	 */
	private function who(array $profile): string {
		$name = trim((string)($profile['fullName'] ?? ''));
		if ($name === '') {
			$name = trim(((string)($profile['givenName'] ?? '')).' '.((string)($profile['familyName'] ?? '')));
		}

		if ($name === '') {
			$name = $this->l10n->t('A pupil');
		}

		$group = trim((string)($profile['groupLabel'] ?? ''));
		if ($group === '') {
			return $name;
		}

		return $name.' · '.$group;
	}//end who()

	/**
	 * The reason with the day asked, "Bruiloft in de familie op vrijdag 30 oktober", or with the first and the
	 * last day of a longer request.
	 *
	 * @param array<string, mixed> $request The leave request.
	 * @param DateTimeZone         $zone    The reader's time zone.
	 *
	 * @return string
	 */
	private function what(array $request, DateTimeZone $zone): string {
		$reason = rtrim(trim((string)($request['reason'] ?? '')), '.');
		if ($reason === '') {
			$reason = $this->l10n->t('Leave requested');
		}

		$from = self::moment(value: $request['dateFrom'] ?? null);
		if ($from === null) {
			return $reason;
		}

		$from  = new DateTimeImmutable($from->format('Y-m-d'), $zone);
		$until = self::moment(value: $request['dateTo'] ?? null);
		if ($until === null || $until->format('Y-m-d') <= $from->format('Y-m-d')) {
			return $this->l10n->t('%1$s on %2$s', [$reason, $this->dayInPattern(day: $from, pattern: 'EEEE d MMMM')]);
		}

		return $this->spanText(reason: $reason, days: [$from, new DateTimeImmutable($until->format('Y-m-d'), $zone)]);
	}//end what()

	/**
	 * The reason with the first and last day of a longer request; the month of the first day is left out within one month.
	 *
	 * @param string                                            $reason The reason.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $days   The first and the last day.
	 *
	 * @return string
	 */
	private function spanText(string $reason, array $days): string {
		[$from, $until] = $days;
		$first          = 'EEEE d';
		if ($from->format('Y-m') !== $until->format('Y-m')) {
			$first = 'EEEE d MMMM';
		}

		return $this->l10n->t(
			'%1$s from %2$s to %3$s',
			[$reason, $this->dayInPattern(day: $from, pattern: $first), $this->dayInPattern(day: $until, pattern: 'EEEE d MMMM')]
		);
	}//end spanText()

}//end class
