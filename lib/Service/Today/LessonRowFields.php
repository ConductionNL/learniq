<?php

/**
 * Learniq LessonRowFields
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The state, date and roll-call link on a lesson row of a teacher's Today.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;

/**
 * Derives the state, date and roll-call link of a lesson row.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */
class LessonRowFields {

	/**
	 * A lesson still to come that holds a test shows as a test.
	 *
	 * @param string $state The lesson's state.
	 * @param string $test  The title of the lesson's test, or ''.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function withTest(string $state, string $test): string {
		if ($test !== '' && $state === 'later') {
			return 'test';
		}

		return $state;
	}//end withTest()

	/**
	 * The lesson's date in her time zone, or '' when its start is unreadable.
	 *
	 * @param DateTimeImmutable|null $starts The lesson's start.
	 * @param DateTimeImmutable      $now    Now, in her time zone.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function dateOf(?DateTimeImmutable $starts, DateTimeImmutable $now): string {
		if ($starts === null) {
			return '';
		}

		return $starts->setTimezone($now->getTimezone())->format('Y-m-d');
	}//end dateOf()

	/**
	 * The roll-call page to fill an open lesson's register, or '' otherwise.
	 *
	 * @param string                $state The lesson's state.
	 * @param array<string, string> $query The cohort, date and session of the lesson.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function fillPathOf(string $state, array $query): string {
		if ($state !== 'open') {
			return '';
		}

		return LessonsToday::ROLL_CALL_PATH . '?' . http_build_query($query);
	}//end fillPathOf()
}//end class
