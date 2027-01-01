<?php

/**
 * Learniq Subgroup Learner Context Controller
 *
 * `GET /api/group-plan-subgroups/{id}/learner-context`: the learners of a
 * subgroup and which of them already have an active learning plan. For staff
 * (admin and teacher views); the check is in the method body (gate 7).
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
 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SubgroupLearnerContextServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the learner context of a group plan subgroup to staff.
 *
 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
 */
class SubgroupLearnerContextController extends Controller {

	/**
	 * Learniq views (DashboardRoleService::resolveViews) that read group plans.
	 */
	private const STAFF_VIEWS = ['admin', 'teacher'];

	/**
	 * Constructor.
	 *
	 * @param IRequest                                $request              The request.
	 * @param IUserSession                            $userSession          The caller.
	 * @param SubgroupLearnerContextServiceInterface  $context              Reads the subgroup and its plans.
	 * @param DashboardRoleServiceInterface           $dashboardRoleService Staff check.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly SubgroupLearnerContextServiceInterface $context,
		private readonly DashboardRoleServiceInterface $dashboardRoleService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The learners of a subgroup with their active learning plan.
	 *
	 * @param string $id The subgroup.
	 *
	 * @return JSONResponse 200 with `id`, `name` and `members`; 401 without a user;
	 *                      403 for a caller who is not staff; 404 for an unknown subgroup.
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$views = $this->dashboardRoleService->resolveViews(user: $user);
		if (count(array_intersect($views, self::STAFF_VIEWS)) === 0) {
			return new JSONResponse(data: ['error' => 'Only staff can read a subgroup\'s learner context.'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$answer = $this->context->read(subgroupId: $id);
		if ($answer === null) {
			return new JSONResponse(data: ['error' => 'Subgroup not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $answer);
	}//end show()
}//end class
