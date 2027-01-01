<?php

/**
 * Learniq Skills Gap Controller
 *
 * `GET /api/skills-gap`: the skills gap of the caller, of another learner
 * (`?learnerId=`, for the learner's manager and for staff) or of a cohort
 * (`?cohortId=`, for staff). The check is in the method body (gate 7).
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
 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SkillsGapServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Serves the skills gap of a learner or a cohort.
 *
 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
 */
class SkillsGapController extends Controller {

	/**
	 * Learniq views (DashboardRoleService::resolveViews) that may read another learner's gap or a cohort's.
	 */
	private const STAFF_VIEWS = ['admin', 'teacher'];

	/**
	 * Constructor.
	 *
	 * @param DashboardRoleServiceInterface $dashboardRoleService Staff check.
	 * @param SkillsGapServiceInterface     $skillsGap            Reads the comparison.
	 * @param IUserSession                  $userSession          The caller.
	 * @param IRequest                      $request              The request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DashboardRoleServiceInterface $dashboardRoleService,
		private readonly SkillsGapServiceInterface $skillsGap,
		private readonly IUserSession $userSession,
		IRequest $request,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The skills gap of the caller, of a learner, or of a cohort.
	 *
	 * @param string $learnerId Another learner (optional).
	 * @param string $cohortId  A cohort (optional; wins over the learner).
	 *
	 * @return JSONResponse 200 with the comparison; 401 without a user; 403 when the caller
	 *                      may not read it; 404 for an unknown cohort.
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(string $learnerId='', string $cohortId=''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if ($cohortId !== '') {
			return $this->cohort(user: $user, cohortId: $cohortId);
		}

		return $this->learner(user: $user, learnerId: $learnerId);
	}//end show()

	/**
	 * The gap of a cohort, for staff.
	 *
	 * @param IUser  $user     The caller.
	 * @param string $cohortId The cohort.
	 *
	 * @return JSONResponse
	 */
	private function cohort(IUser $user, string $cohortId): JSONResponse {
		if ($this->isStaff(user: $user) === false) {
			return new JSONResponse(data: ['error' => 'Only staff can read the skills gap of a cohort.'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$answer = $this->skillsGap->forCohort(cohortId: $cohortId);
		if ($answer === null) {
			return new JSONResponse(data: ['error' => 'Cohort not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $answer);
	}//end cohort()

	/**
	 * The gap of one learner, the caller by default.
	 *
	 * @param IUser  $user      The caller.
	 * @param string $learnerId The learner asked for; blank for the caller.
	 *
	 * @return JSONResponse
	 */
	private function learner(IUser $user, string $learnerId): JSONResponse {
		$target = $learnerId;
		if ($target === '') {
			$target = $user->getUID();
		}

		if ($this->mayRead(user: $user, learnerId: $target) === false) {
			return new JSONResponse(data: ['error' => 'You may not read this learner\'s skills gap.'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse(data: $this->skillsGap->forLearner(learnerId: $target));
	}//end learner()

	/**
	 * Whether the caller may read a learner's gap: their own, their report's, or anyone's for staff.
	 *
	 * @param IUser  $user      The caller.
	 * @param string $learnerId The learner.
	 *
	 * @return bool
	 */
	private function mayRead(IUser $user, string $learnerId): bool {
		if ($learnerId === $user->getUID()) {
			return true;
		}

		return $this->isStaff(user: $user) || $this->skillsGap->managerOf(learnerId: $learnerId) === $user->getUID();
	}//end mayRead()

	/**
	 * Whether the caller holds a staff view.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return bool
	 */
	private function isStaff(IUser $user): bool {
		return count(array_intersect($this->dashboardRoleService->resolveViews(user: $user), self::STAFF_VIEWS)) > 0;
	}//end isStaff()
}//end class
