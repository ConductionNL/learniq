<?php

/**
 * Learniq ResultLines
 *
 * The lines of a learner's overview of results ("Cijferoverzicht"): her final
 * grades that carry a value, each with the name of its course (or of its
 * programme, for a programme-level grade), the grade and whether it is
 * achieved, sorted by subject. A grade of another programme than the
 * enrolment's is left out; a course-level grade without a programme is kept.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCP\IL10N;

/**
 * Builds the lines of a learner's overview of results.
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */
class ResultLines {

	/**
	 * Constructor.
	 *
	 * @param EnrolmentReads $reads Her final grades and their subjects.
	 */
	public function __construct(
		private readonly EnrolmentReads $reads,
	) {
	}//end __construct()

	/**
	 * Her final grades with a value, as lines of the overview, by subject.
	 *
	 * @param array<string, mixed> $enrolment Her active enrolment: whose grades, and of which programme.
	 * @param IL10N                $l10n      Her words for achieved and not achieved.
	 *
	 * @return array<int, array{subject: string, value: float, passed: bool|null, passedText: string}>
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function forEnrolment(array $enrolment, IL10N $l10n): array {
		$programmeId = (string)($enrolment['programmeId'] ?? '');
		$lines       = [];
		foreach ($this->reads->finalGrades(learnerRef: (string)($enrolment['learnerRef'] ?? '')) as $grade) {
			$own = (string)($grade['programmeId'] ?? '');
			if ($programmeId !== '' && $own !== '' && $own !== $programmeId) {
				continue;
			}

			$passed = null;
			if (is_bool($grade['passed'] ?? null) === true) {
				$passed = $grade['passed'];
			}

			$lines[] = [
				'subject' => $this->subject(grade: $grade),
				'value' => (float)$grade['value'],
				'passed' => $passed,
				'passedText' => $this->passedText(passed: $passed, l10n: $l10n),
			];
		}

		usort($lines, static fn (array $a, array $b): int => strcmp($a['subject'], $b['subject']));

		return $lines;
	}//end forEnrolment()

	/**
	 * Achieved or not, in her words; '' when the formula has not said so yet.
	 *
	 * @param bool|null $passed Whether the grade is passed.
	 * @param IL10N     $l10n   Her words.
	 *
	 * @return string
	 */
	private function passedText(?bool $passed, IL10N $l10n): string {
		if ($passed === null) {
			return '';
		}

		if ($passed === true) {
			return $l10n->t('Achieved');
		}

		return $l10n->t('Not achieved');
	}//end passedText()

	/**
	 * The subject a grade is for: its course's name, else its programme's.
	 *
	 * @param array<string, mixed> $grade The final grade.
	 *
	 * @return string
	 */
	private function subject(array $grade): string {
		$courseId = (string)($grade['courseId'] ?? '');
		if ($courseId !== '') {
			return $this->reads->name(schema: 'course', id: $courseId);
		}

		return $this->reads->name(schema: 'programme', id: (string)($grade['programmeId'] ?? ''));
	}//end subject()
}//end class
