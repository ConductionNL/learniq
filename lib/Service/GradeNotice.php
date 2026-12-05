<?php

/**
 * Learniq GradeNotice
 *
 * The message a pupil reads in her Berichten when a grade of hers is
 * published (board vaartveld/Berichten): the line "Je cijfer voor de
 * leestoets Engels staat erin" and the text "Je hebt een 6,9. Je gemiddelde
 * voor Engels is nu 7,1." Written once, by the server, when the grade is
 * published and her final grade is recomputed, in the language of the
 * portal's other server-written notices. The grade and the average are her
 * own to read; a guardian's notice (GradeNotification) never carries them.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * Words the line and the text of a pupil's new-grade notice.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
 */
final class GradeNotice {

	/**
	 * The scale kind whose values are marks a sentence may name ("een 6,9").
	 * Words, bands and letters are read on her grades page instead.
	 */
	public const NUMERIC_SCALE = 'numeric';

	/**
	 * The line: which test and subject the grade is for. A one-word test
	 * reads as on the board ("de leestoets Engels"); a longer test name is
	 * kept as the plan writes it, with the subject after it.
	 *
	 * @param string $componentLabel The test, as the curriculum plan names it.
	 * @param string $courseName     The subject.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
	 */
	public static function subject(string $componentLabel, string $courseName): string {
		$test = trim($componentLabel);
		$course = trim($courseName);

		if ($test === '' && $course === '') {
			return 'Je nieuwe cijfer staat erin';
		}

		if ($test === '') {
			return 'Je cijfer voor ' . $course . ' staat erin';
		}

		if (preg_match('/\s/u', $test) !== 1) {
			$test = 'de ' . self::lowerFirst(word: $test);
		}

		if ($course === '') {
			return 'Je cijfer voor ' . $test . ' staat erin';
		}

		if (str_starts_with($test, 'de ') === true) {
			return 'Je cijfer voor ' . $test . ' ' . $course . ' staat erin';
		}

		return 'Je cijfer voor ' . $test . ' (' . $course . ') staat erin';
	}//end subject()

	/**
	 * The text: her mark and her new average for the subject. Only a mark on
	 * a numeric scale is named; a judgement in words points to her grades.
	 *
	 * @param mixed  $value      The mark.
	 * @param mixed  $average    Her recomputed final grade for the subject, or null.
	 * @param string $courseName The subject.
	 * @param string $scaleKind  The kind of the mark's grade scale; empty when unknown.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
	 */
	public static function text(mixed $value, mixed $average, string $courseName, string $scaleKind): string {
		if (($scaleKind !== '' && $scaleKind !== self::NUMERIC_SCALE) || is_numeric($value) === false) {
			return 'Je leest je beoordeling bij Cijfers.';
		}

		$text = 'Je hebt een ' . self::mark(value: (float) $value) . '.';
		$course = trim($courseName);
		if ($course !== '' && is_numeric($average) === true) {
			$text .= ' Je gemiddelde voor ' . $course . ' is nu ' . self::mark(value: (float) $average) . '.';
		}

		return $text;
	}//end text()

	/**
	 * A mark as a Dutch pupil reads it: one decimal, a comma ("6,9").
	 *
	 * @param float $value The mark.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
	 */
	public static function mark(float $value): string {
		return number_format($value, 1, ',', '');
	}//end mark()

	/**
	 * "Leestoets" as "leestoets"; an abbreviation such as "SO" stays.
	 *
	 * @param string $word The word.
	 *
	 * @return string
	 */
	private static function lowerFirst(string $word): string {
		if (mb_strlen($word) > 1 && mb_strtoupper(mb_substr($word, 1, 1)) === mb_substr($word, 1, 1)) {
			return $word;
		}

		return mb_strtolower(mb_substr($word, 0, 1)) . mb_substr($word, 1);
	}//end lowerFirst()
}//end class
