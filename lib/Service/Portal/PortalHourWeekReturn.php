<?php

/**
 * Learniq PortalHourWeekReturn
 *
 * Decides whether a trainer sends a week of BPV hours back to the student
 * about one day, and if so what the returned week holds.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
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
 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCA\Learniq\Service\HourDayLines;

/**
 * Reads the trainer's form and answers with the return, null or a refusal.
 *
 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
 */
final class PortalHourWeekReturn {

	/**
	 * The return the trainer asks for, null when she approves, or the refusal.
	 *
	 * She returns a week by sending `outcome: returned`, or by approving no
	 * hours of a week that has day lines. A week with day lines is returned
	 * about one of its days (`returnedDate`) with a question; the question is
	 * written on that day line. A week without day lines needs the question
	 * only. Approving no hours of a week without day lines stays the plain
	 * rejection it was.
	 *
	 * @param array<string, mixed> $week The stored week.
	 * @param array<string, mixed> $body What the form sent.
	 *
	 * @return array{days: array<int, array<string, mixed>>|null, question: string, date: string}|PortalOutcome|null
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
	 */
	public function returnFor(array $week, array $body): array|PortalOutcome|null {
		$days = ($week['days'] ?? null);
		$hasDays = is_array($days) === true && $days !== [];
		if ($this->returnAsked(body: $body, hasDays: $hasDays) === false) {
			return null;
		}

		$question = $this->text(value: ($body['question'] ?? null));
		$date = $this->text(value: ($body['returnedDate'] ?? null));
		if (self::returnIncomplete(question: $question, date: $date, hasDays: $hasDays) === true) {
			return self::incompleteOutcome();
		}

		return self::returnedDays(days: $days, date: $date, question: $question);
	}//end returnFor()

	/**
	 * The refusal for a return that lacks its question or its day.
	 *
	 * @return PortalOutcome
	 */
	private static function incompleteOutcome(): PortalOutcome {
		return new PortalOutcome(
			status: 422,
			body: ['error' => 'return_needs_day_and_question', 'message' => 'Name the day you have a question about, and write your question.'],
			reason: 'return-incomplete'
		);
	}//end incompleteOutcome()

	/**
	 * Whether the trainer returns the week: she asked to, or she approves no
	 * hours of a week that has day lines.
	 *
	 * @param array<string, mixed> $body    What the form sent.
	 * @param bool                 $hasDays Whether the week has day lines.
	 *
	 * @return bool
	 */
	private function returnAsked(array $body, bool $hasDays): bool {
		$asked = $this->text(value: ($body['outcome'] ?? null)) === 'returned';
		$none = is_numeric(($body['hoursApproved'] ?? null)) === true && (float)$body['hoursApproved'] <= 0.0;

		return $asked === true || ($none === true && $hasDays === true);
	}//end returnAsked()

	/**
	 * Whether a return lacks its question, or the day of a week with day lines.
	 *
	 * @param string $question The question.
	 * @param string $date     The day the question is about.
	 * @param bool   $hasDays  Whether the week has day lines.
	 *
	 * @return bool
	 */
	private static function returnIncomplete(string $question, string $date, bool $hasDays): bool {
		return $question === '' || ($hasDays === true && $date === '');
	}//end returnIncomplete()

	/**
	 * The return of a week: the day lines with the question on the named day,
	 * the question alone for a week without day lines, or the refusal when no
	 * line holds that day.
	 *
	 * @param mixed                    $days     The day lines, when the week has any.
	 * @param string                   $date     The day the question is about.
	 * @param string                   $question The question.
	 *
	 * @return array{days: array<int, array<string, mixed>>|null, question: string, date: string}|PortalOutcome
	 */
	private static function returnedDays(mixed $days, string $date, string $question): array|PortalOutcome {
		if (is_array($days) === false || $days === []) {
			return ['days' => null, 'question' => $question, 'date' => ''];
		}

		$lines = (new HourDayLines())->withQuestion(days: $days, date: $date, question: $question);
		if ($lines === null) {
			return new PortalOutcome(
				status: 422,
				body: ['error' => 'returned_day_unknown', 'message' => 'The day you named is not one of the days of this week.'],
				reason: 'return-day-unknown'
			);
		}

		return ['days' => $lines, 'question' => $question, 'date' => $date];
	}//end returnedDays()

	/**
	 * A string value, or '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		$text = '';
		if (is_string($value) === true) {
			$text = trim($value);
		}

		return $text;
	}//end text()
}//end class
