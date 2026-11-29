<?php

/**
 * Learniq SchoolActivityPlanning
 *
 * Creates, closes and supervises school activities for staff. The records are
 * portaliq's `activityOffer` and `activitySignup` rows, read and written
 * through OpenRegister by ActivityRecords, as for the rest of the staff side.
 *
 * @category Service
 * @package  OCA\Learniq\Service\SchoolActivity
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
 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\SchoolActivity;

use OCA\Learniq\Kernel\Contracts\SchoolActivityPlanningInterface;
use OCA\Learniq\Kernel\Contracts\SchoolActivityStaffInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;

/**
 * Create, close and supervise school activities.
 *
 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md
 */
class SchoolActivityPlanning implements SchoolActivityPlanningInterface {

	/**
	 * Constructor.
	 *
	 * @param ActivityRecords $records The activity rows.
	 * @param ActivityPlaces  $places  Places and lists.
	 * @param ActivityDraft   $drafts  The rules for a new activity.
	 * @param ITimeFactory    $time    The clock for `confirmedAt`.
	 */
	public function __construct(
		private readonly ActivityRecords $records,
		private readonly ActivityPlaces $places,
		private readonly ActivityDraft $drafts,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Save a new draft activity, refused with `invalid_activity`.
	 *
	 * @param array<string, mixed> $params    The request body.
	 * @param string               $authorRef Who creates it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 */
	#[Override]
	public function create(array $params, string $authorRef): array {
		$draft = $this->drafts->build(params: $params, authorRef: $authorRef);
		if ($draft === null) {
			return ['error' => self::REASON_INVALID_ACTIVITY];
		}

		return $this->saved(row: $this->records->save(schema: ActivityRecords::OFFER, data: $draft));
	}//end create()

	/**
	 * Close an activity for sign-up; it stays visible.
	 *
	 * @param string $activityId The activity.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 */
	#[Override]
	public function close(string $activityId): array {
		$activity = $this->records->activity(id: $activityId);
		if ($activity === null) {
			return ['error' => SchoolActivityStaffInterface::REASON_NOT_FOUND];
		}

		return $this->saved(
			row: $this->records->save(
				schema: ActivityRecords::OFFER,
				data: array_merge($activity, ['status' => 'closed']),
				id: $this->records->idOf(row: $activity)
			)
		);
	}//end close()

	/**
	 * Replace the supervisors; more places confirm the longest-waiting children.
	 * Fewer supervisors never takes a place away; it only stops new confirmations.
	 *
	 * @param string            $activityId     The activity.
	 * @param array<int, mixed> $supervisorRefs The new supervisors.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 */
	#[Override]
	public function setSupervisors(string $activityId, array $supervisorRefs): array {
		$activity = $this->records->activity(id: $activityId);
		if ($activity === null) {
			return ['error' => SchoolActivityStaffInterface::REASON_NOT_FOUND];
		}

		$saved = $this->records->save(
			schema: ActivityRecords::OFFER,
			data: array_merge($activity, ['supervisorRefs' => $this->drafts->refs(refs: $supervisorRefs)]),
			id: $this->records->idOf(row: $activity)
		);
		if ($saved === null) {
			return ['error' => SchoolActivityStaffInterface::REASON_UNAVAILABLE];
		}

		return ['activity' => $saved, 'promoted' => $this->promote(activity: $saved)];
	}//end setSupervisors()

	/**
	 * Confirm waiting children, longest waiting first, until the places are full.
	 *
	 * @param array<string, mixed> $activity The activity as saved.
	 *
	 * @return int How many were confirmed.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 */
	private function promote(array $activity): int {
		$signups = $this->records->signupsOf(activity: $activity);
		if ($signups === null) {
			return 0;
		}

		$free     = ($this->places->placesFor(activity: $activity) - count($this->places->confirmed(signups: $signups)));
		$promoted = 0;
		foreach ($this->places->waitlist(signups: $signups) as $waiting) {
			if ($promoted >= $free) {
				break;
			}

			$confirmed = $this->records->save(
				schema: ActivityRecords::SIGNUP,
				data: array_merge($waiting, ['status' => ActivityPlaces::CONFIRMED, 'confirmedAt' => gmdate('c', $this->time->getTime())]),
				id: $this->records->idOf(row: $waiting)
			);
			if ($confirmed !== null) {
				$promoted++;
			}
		}

		return $promoted;
	}//end promote()

	/**
	 * A saved row, or the refusal when the write failed.
	 *
	 * @param array<string, mixed>|null $row The saved row.
	 *
	 * @return array<string, mixed>
	 */
	private function saved(?array $row): array {
		if ($row === null) {
			return ['error' => SchoolActivityStaffInterface::REASON_UNAVAILABLE];
		}

		return $row;
	}//end saved()
}//end class
