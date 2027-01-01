<?php

/**
 * Learniq Dashboard Roles Controller
 *
 * Answers which dashboard views the signed-in user may open, so a declared
 * dashboard page can show one view per role (learniq#4154).
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The signed-in user's dashboard views, as the page's initial state has them.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
 */
class DashboardRolesController extends Controller
{
	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request          The request.
	 * @param IUserSession                  $userSession      The session, for the signed-in user.
	 * @param DashboardRoleServiceInterface $dashboardRoleSvc Resolves the user's dashboard views.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly DashboardRoleServiceInterface $dashboardRoleSvc,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The views the user may open, highest first, and the one that opens by default.
	 *
	 * @return JSONResponse `{ roles: string[], default: string }`, or 401 without a session.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
	 */
	#[NoAdminRequired]
	public function roles(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			data: [
				'roles'   => $this->dashboardRoleSvc->resolveViews(user: $user),
				'default' => $this->dashboardRoleSvc->resolveDefaultView(user: $user),
			]
		);
	}//end roles()
}//end class
