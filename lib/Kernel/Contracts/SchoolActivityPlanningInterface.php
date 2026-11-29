<?php

/**
 * Contract of SchoolActivityPlanning
 *
 * The public surface of SchoolActivityPlanning that other components call, so
 * they depend on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Learniq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

/**
 * Contract of SchoolActivityPlanning: create, close and supervise an activity.
 *
 * Every write answers either the saved row or `['error' => <reason>]` with a
 * reason of SchoolActivityStaffInterface or REASON_INVALID_ACTIVITY.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface SchoolActivityPlanningInterface {

	/**
	 * The new activity lacks a title, kind, target, term start or capacity.
	 */
	public const REASON_INVALID_ACTIVITY = 'invalid_activity';

	/**
	 * Save a new draft activity.
	 *
	 * @param array<string, mixed> $params    The request body.
	 * @param string               $authorRef Who creates it.
	 *
	 * @return array<string, mixed> The draft, or the refusal.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 */
	public function create(array $params, string $authorRef): array;

	/**
	 * Close an activity for sign-up; it stays visible.
	 *
	 * @param string $activityId The activity.
	 *
	 * @return array<string, mixed> The activity, or the refusal.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 */
	public function close(string $activityId): array;

	/**
	 * Replace the supervisors and confirm waiting children into new places.
	 *
	 * @param string            $activityId     The activity.
	 * @param array<int, mixed> $supervisorRefs The new supervisors.
	 *
	 * @return array<string, mixed> `{activity, promoted}`, or the refusal.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 */
	public function setSupervisors(string $activityId, array $supervisorRefs): array;
}//end interface
