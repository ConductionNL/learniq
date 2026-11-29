<?php

/**
 * Learniq School Activity Planning Controller
 *
 * The staff page "Activiteiten" creates, closes and supervises an activity
 * here (school-activities-create-close-supervise), so portaliq's admin can
 * drop its staff routes. Every call is staff-only, behind the action
 * `activity.manage`, like the rest of the staff side.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\SchoolActivityPlanningInterface;
use OCA\Learniq\Kernel\Contracts\SchoolActivityStaffInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Create, close and supervise school activities.
 *
 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md
 */
class SchoolActivityPlanningController extends Controller {

	/**
	 * The action that gates every endpoint here.
	 */
	public const ACTION = 'activity.manage';

	/**
	 * HTTP status per refusal; an unknown reason answers 502.
	 */
	private const REFUSALS = [
		SchoolActivityPlanningInterface::REASON_INVALID_ACTIVITY => Http::STATUS_BAD_REQUEST,
		SchoolActivityStaffInterface::REASON_NOT_FOUND => Http::STATUS_NOT_FOUND,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request     The request.
	 * @param IUserSession                    $userSession Who is calling.
	 * @param CallerActionCheck               $check       401/403 unless the caller holds the action.
	 * @param SchoolActivityPlanningInterface $planning    Create, close and supervise.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CallerActionCheck $check,
		private readonly SchoolActivityPlanningInterface $planning,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Create a draft activity from the request body: 400 `invalid_activity`
	 * without a title, kind, target, term start or capacity.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$refusal = $this->check->refusal(action: self::ACTION);
		if ($refusal !== null) {
			return $refusal;
		}

		$author = (string)$this->userSession->getUser()?->getUID();

		return self::answer(result: $this->planning->create(params: $this->request->getParams(), authorRef: $author));
	}//end create()

	/**
	 * Close an activity for sign-up; it stays visible.
	 *
	 * @param string $id The activity.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 */
	#[NoAdminRequired]
	public function close(string $id): JSONResponse {
		return $this->check->refusal(action: self::ACTION) ?? self::answer(result: $this->planning->close(activityId: $id));
	}//end close()

	/**
	 * Replace the supervisors; answers `{activity, promoted}`.
	 *
	 * @param string            $id             The activity.
	 * @param array<int, mixed> $supervisorRefs The new supervisors.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 */
	#[NoAdminRequired]
	public function supervisors(string $id, array $supervisorRefs = []): JSONResponse {
		return $this->check->refusal(action: self::ACTION)
			?? self::answer(result: $this->planning->setSupervisors(activityId: $id, supervisorRefs: $supervisorRefs));
	}//end supervisors()

	/**
	 * A service answer as a response: the row, or its refusal with its status.
	 *
	 * @param array<string, mixed> $result The answer.
	 *
	 * @return JSONResponse
	 */
	private static function answer(array $result): JSONResponse {
		$reason = ($result['error'] ?? null);
		if (is_string($reason) === false) {
			return new JSONResponse(data: $result);
		}

		return new JSONResponse(data: ['error' => $reason], statusCode: (self::REFUSALS[$reason] ?? Http::STATUS_BAD_GATEWAY));
	}//end answer()
}//end class
