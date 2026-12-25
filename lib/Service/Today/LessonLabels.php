<?php

/**
 * Learniq LessonLabels
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The words on a lesson row of a teacher's Today.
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

/**
 * Words the title and hour of a lesson row.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */
class LessonLabels {

	/**
	 * The lesson's title with its group, unless the title already names it ("Nederlands · 3HV-B").
	 *
	 * @param array<string, mixed> $session    The lesson.
	 * @param string               $cohortName The group's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function titleOf(array $session, string $cohortName): string {
		$title = trim((string)($session['title'] ?? ''));
		if ($cohortName === '' || str_contains($title, $cohortName) === true) {
			return $title;
		}

		if ($title === '') {
			return $cohortName;
		}

		return $title . ' · ' . $cohortName;
	}//end titleOf()

	/**
	 * The lesson hour as text, '' without one.
	 *
	 * @param int|null $hour The hour.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function hourText(?int $hour): string {
		if ($hour === null) {
			return '';
		}

		return (string)$hour;
	}//end hourText()
}//end class
