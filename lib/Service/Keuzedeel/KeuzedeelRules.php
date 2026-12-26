<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-an-mbo-student-chooses-a-keuzedeel-inside-its-window
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Keuzedeel;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Portal\CourseDayLines;

/**
 * Whether a student may choose a keuzedeel, and the page line of her choice.
 *
 * Pure: the choose endpoint, the profile restamp and a test read the same
 * rules. Days are compared in the school's time zone; the window's last day
 * counts in full.
 *
 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
 */
class KeuzedeelRules {

	/**
	 * The school's time zone.
	 *
	 * @var string
	 */
	private const ZONE = 'Europe/Amsterdam';

	/**
	 * The choice states that hold a place.
	 *
	 * @var list<string>
	 */
	public const OCCUPYING = ['chosen', 'approved', 'placed'];

	/**
	 * Constructor.
	 *
	 * @param CourseDayLines $lines Writes "16 oktober".
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function __construct(
		private readonly CourseDayLines $lines = new CourseDayLines(),
	) {
	}//end __construct()

	/**
	 * Why the student may not choose this offer now, or null when she may.
	 *
	 * @param array<string, mixed>       $offer   The offer.
	 * @param list<array<string, mixed>> $taken   The offer's choices that hold a place (anyone's).
	 * @param list<array<string, mixed>> $mine    The student's own choices.
	 * @param DateTimeImmutable          $now     The moment.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function refusal(array $offer, array $taken, array $mine, DateTimeImmutable $now): ?string {
		if (($offer['lifecycle'] ?? 'offered') !== 'offered') {
			return 'Dit keuzedeel wordt niet meer aangeboden.';
		}

		return $this->windowRefusal(offer: $offer, now: $now) ?? self::choiceRefusal(offer: $offer, taken: $taken, mine: $mine);
	}//end refusal()

	/**
	 * Why the choice window does not allow a choice today, or null.
	 *
	 * @param array<string, mixed> $offer The offer.
	 * @param DateTimeImmutable    $now   The moment.
	 *
	 * @return string|null
	 */
	private function windowRefusal(array $offer, DateTimeImmutable $now): ?string {
		$today  = $now->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d');
		$opens  = $this->day(value: $offer['choiceOpensOn'] ?? null);
		$closes = $this->day(value: $offer['choiceClosesOn'] ?? null);
		if ($opens !== null && $today < $opens->format('Y-m-d')) {
			return 'Je kunt dit keuzedeel kiezen vanaf ' . $this->lines->dayMonth($opens) . '.';
		}

		if ($closes === null || $today > $closes->format('Y-m-d')) {
			return 'De keuze voor dit keuzedeel is gesloten.';
		}

		return null;
	}//end windowRefusal()

	/**
	 * Why the student's own choices or the offer's places refuse it, or null.
	 *
	 * @param array<string, mixed>       $offer The offer.
	 * @param list<array<string, mixed>> $taken The offer's choices that hold a place (anyone's).
	 * @param list<array<string, mixed>> $mine  The student's own choices.
	 *
	 * @return string|null
	 */
	private static function choiceRefusal(array $offer, array $taken, array $mine): ?string {
		$own = self::ownChoiceRefusal(offer: $offer, mine: $mine);
		if ($own !== null) {
			return $own;
		}

		if (is_numeric($offer['places'] ?? null) === true && count(self::occupying(choices: $taken)) >= (int) $offer['places']) {
			return 'Dit keuzedeel is vol.';
		}

		return null;
	}//end choiceRefusal()

	/**
	 * Why the student's own choices refuse the offer, or null.
	 *
	 * @param array<string, mixed>       $offer The offer.
	 * @param list<array<string, mixed>> $mine  The student's own choices.
	 *
	 * @return string|null
	 */
	private static function ownChoiceRefusal(array $offer, array $mine): ?string {
		$offerId = (string) ($offer['id'] ?? ($offer['uuid'] ?? ''));
		$period  = (string) ($offer['period'] ?? '');
		foreach (self::occupying(choices: $mine) as $choice) {
			if ((string) ($choice['offerId'] ?? '') === $offerId) {
				return 'Je hebt dit keuzedeel al gekozen.';
			}

			if ((string) ($choice['period'] ?? '') === $period) {
				return 'Je hebt voor periode ' . $period . ' al een keuzedeel gekozen.';
			}
		}

		return null;
	}//end ownChoiceRefusal()

	/**
	 * The page line for one period: "Keuzedeel periode 3: Nog niet gekozen, kan tot 16 oktober".
	 *
	 * Picks the period of the student's open offers that closes first, else
	 * the period of her latest choice. Null when there is nothing to say.
	 *
	 * @param list<array<string, mixed>> $offers The offers open to the student.
	 * @param list<array<string, mixed>> $mine   The student's own choices.
	 * @param DateTimeImmutable          $now    The moment.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function line(array $offers, array $mine, DateTimeImmutable $now): ?string {
		$chosen = [];
		foreach (self::occupying(choices: $mine) as $choice) {
			$chosen[(string) ($choice['period'] ?? '')] = $choice;
		}

		$open = $this->firstClosing(offers: $offers, chosen: $chosen, now: $now);
		if ($open !== null) {
			return 'Keuzedeel periode ' . $open['period'] . ': Nog niet gekozen, kan tot ' . $this->lines->dayMonth($open['until']);
		}

		return self::chosenLine(chosen: $chosen);
	}//end line()

	/**
	 * The open period, not yet chosen, whose choice closes first.
	 *
	 * @param list<array<string, mixed>>          $offers The offers open to the student.
	 * @param array<string, array<string, mixed>> $chosen Her choices by period.
	 * @param DateTimeImmutable                   $now    The moment.
	 *
	 * @return array{period: string, until: DateTimeImmutable}|null
	 */
	private function firstClosing(array $offers, array $chosen, DateTimeImmutable $now): ?array {
		$today = $now->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d');
		$first = null;
		foreach ($offers as $offer) {
			$candidate = $this->unchosen(choice: $this->openChoice(offer: $offer, today: $today), chosen: $chosen);
			$first = self::earlier(first: $first, candidate: $candidate);
		}

		return $first;
	}//end firstClosing()

	/**
	 * An offer's open period and closing day, or null when it is not open or already chosen.
	 *
	 * @param array<string, mixed> $offer The offer.
	 * @param string               $today Today as Y-m-d in the school's zone.
	 *
	 * @return array{period: string, until: DateTimeImmutable}|null
	 */
	private function openChoice(array $offer, string $today): array|null {
		$closes = $this->day(value: $offer['choiceClosesOn'] ?? null);
		$period = (string) ($offer['period'] ?? '');
		if ($closes === null || ($offer['lifecycle'] ?? 'offered') !== 'offered') {
			return null;
		}

		if ($today > $closes->format('Y-m-d')) {
			return null;
		}

		return ['period' => $period, 'until' => $closes];
	}//end openChoice()

	/**
	 * An open choice, or null when its period is already chosen.
	 *
	 * @param array{period: string, until: DateTimeImmutable}|null $choice The open choice, if any.
	 * @param array<string, array<string, mixed>>                  $chosen Her choices by period.
	 *
	 * @return array{period: string, until: DateTimeImmutable}|null
	 */
	private function unchosen(array|null $choice, array $chosen): array|null {
		if ($choice === null || isset($chosen[$choice['period']]) === true) {
			return null;
		}

		return $choice;
	}//end unchosen()

	/**
	 * The choice that closes first of two, the candidate being ignored when it is null.
	 *
	 * @param array{period: string, until: DateTimeImmutable}|null $first     The earliest so far.
	 * @param array{period: string, until: DateTimeImmutable}|null $candidate The choice under test.
	 *
	 * @return array{period: string, until: DateTimeImmutable}|null
	 */
	private static function earlier(array|null $first, array|null $candidate): array|null {
		if ($candidate === null) {
			return $first;
		}

		if ($first === null || $candidate['until'] < $first['until']) {
			return $candidate;
		}

		return $first;
	}//end earlier()

	/**
	 * "Keuzedeel periode 3: Robotica gekozen" for her latest choice, or null without one.
	 *
	 * @param array<string, array<string, mixed>> $chosen Her choices by period.
	 *
	 * @return string|null
	 */
	private static function chosenLine(array $chosen): ?string {
		if ($chosen === []) {
			return null;
		}

		$period = (string) array_key_last($chosen);
		$name   = trim((string) ($chosen[$period]['offerName'] ?? ''));
		if ($name === '') {
			return 'Keuzedeel periode ' . $period . ': gekozen';
		}

		return 'Keuzedeel periode ' . $period . ': ' . $name . ' gekozen';
	}//end chosenLine()

	/**
	 * Whether the offer is meant for a student of these programmes and groups.
	 *
	 * @param array<string, mixed> $offer        The offer.
	 * @param list<string>         $programmeIds The student's programmes.
	 * @param list<string>         $cohortIds    The student's groups.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function isFor(array $offer, array $programmeIds, array $cohortIds): bool {
		$programme = $offer['programmeId'] ?? null;
		if (is_string($programme) === true && $programme !== '' && in_array($programme, $programmeIds, true) === false) {
			return false;
		}

		$groups = array_values(array_filter((array) ($offer['cohortIds'] ?? []), 'is_string'));

		return $groups === [] || array_intersect($groups, $cohortIds) !== [];
	}//end isFor()

	/**
	 * The choices that hold a place.
	 *
	 * @param list<array<string, mixed>> $choices The choices.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function occupying(array $choices): array {
		return array_values(
			array_filter(
				$choices,
				static fn (array $choice): bool => in_array($choice['lifecycle'] ?? 'chosen', self::OCCUPYING, true)
			)
		);
	}//end occupying()

	/**
	 * A date field as a day in the school's zone.
	 *
	 * @param mixed $value The stored date.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function day(mixed $value): ?DateTimeImmutable {
		return $this->lines->date($value);
	}//end day()
}//end class
