<?php

/**
 * Learniq PupilSignals
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The care and attendance signals of a pupil row on the list.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

/**
 * The care and attendance signals of a pupil row on the list.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */
class PupilSignals {

	/**
	 * Learning-plan states that count as a running plan.
	 *
	 * @var array<int, string>
	 */
	private const RUNNING_PLAN_STATES = ['active', 'under-evaluation'];

	/**
	 * Support-request states that are still open.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_SUPPORT_STATES = ['submitted', 'routed-to-swv', 'in-deliberation'];

	/**
	 * A support request in this state lies with the school's care coordinator,
	 * not yet routed on: the pupil is "in gesprek met IB".
	 */
	private const WITH_COORDINATOR_STATE = 'submitted';

	/**
	 * Attendance-flag states that are still open.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_FLAG_STATES = ['open', 'in-handling'];

	/**
	 * The pupil's care: a running plan, else a support request that lies with
	 * the care coordinator ("in gesprek met IB"), else another open support
	 * request, else ''.
	 *
	 * @param list<array<string, mixed>> $plans    The learning plans.
	 * @param list<array<string, mixed>> $requests The support requests.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T2
	 */
	public function care(array $plans, array $requests): string {
		foreach ($plans as $plan) {
			if (in_array($plan['lifecycle'] ?? '', self::RUNNING_PLAN_STATES, true) === true) {
				return PupilList::CARE_PLAN;
			}
		}

		$open = array_map(
			static fn (array $request): string => (string)($request['lifecycle'] ?? ''),
			array_values(array_filter($requests, static fn (array $request): bool => in_array($request['lifecycle'] ?? '', self::OPEN_SUPPORT_STATES, true)))
		);
		if (in_array(self::WITH_COORDINATOR_STATE, $open, true) === true) {
			return PupilList::CARE_WITH_COORDINATOR;
		}

		if ($open !== []) {
			return PupilList::CARE_SUPPORT_REQUEST;
		}

		return '';
	}//end care()

	/**
	 * The pupil's attendance signal: an open attendance flag, else a nearing
	 * threshold, else '' (orGradeSignal() then adds the grade signal).
	 *
	 * @param list<array<string, mixed>> $flags   The attendance flags.
	 * @param array<string, mixed>|null  $summary This school year's attendance summary.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function attendanceSignal(array $flags, ?array $summary): string {
		foreach ($flags as $flag) {
			if (in_array($flag['lifecycle'] ?? '', self::OPEN_FLAG_STATES, true) === true) {
				return PupilList::SIGNAL_ATTENDANCE_FLAG;
			}
		}

		if (($summary['thresholdNearing'] ?? false) === true) {
			return PupilList::SIGNAL_NEARING_THRESHOLD;
		}

		return '';
	}//end attendanceSignal()

	/**
	 * An attendance signal as it is; without one, the grade signal when enough grades are insufficient.
	 *
	 * @param string $signal       The attendance signal, '' for none.
	 * @param int    $insufficient The number of insufficient grades.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function orGradeSignal(string $signal, int $insufficient): string {
		if ($signal === '' && $insufficient >= PupilList::INSUFFICIENT_SIGNAL_COUNT) {
			return PupilList::SIGNAL_INSUFFICIENT_GRADES;
		}

		return $signal;
	}//end orGradeSignal()
}//end class
