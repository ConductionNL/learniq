<?php

/**
 * Unit tests for DashboardRolesController.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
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

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\DashboardRolesController;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The declared landing page reads the reader's dashboard views from here.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
 */
#[CoversClass(DashboardRolesController::class)]
class DashboardRolesControllerTest extends TestCase
{
	/**
	 * A controller whose session holds the given user.
	 *
	 * @param IUser|null                    $user  The signed-in user, or null.
	 * @param DashboardRoleServiceInterface $roles The role service.
	 *
	 * @return DashboardRolesController
	 */
	private function controller(?IUser $user, DashboardRoleServiceInterface $roles): DashboardRolesController {
		$session = $this->createStub(type: IUserSession::class);
		$session->method('getUser')->willReturn(value: $user);

		return new DashboardRolesController(
			request: $this->createStub(type: IRequest::class),
			userSession: $session,
			dashboardRoleSvc: $roles,
		);
	}//end controller()

	/**
	 * A teacher gets their views, highest first, and the one that opens by default.
	 *
	 * @return void
	 */
	public function testTheReaderGetsTheirViewsAndTheDefault(): void {
		$user  = $this->createStub(type: IUser::class);
		$roles = $this->createMock(type: DashboardRoleServiceInterface::class);
		$roles->expects($this->once())->method('resolveViews')->with(user: $user)->willReturn(value: ['teacher', 'student']);
		$roles->expects($this->once())->method('resolveDefaultView')->with(user: $user)->willReturn(value: 'teacher');

		$response = $this->controller(user: $user, roles: $roles)->roles();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['roles' => ['teacher', 'student'], 'default' => 'teacher'], actual: $response->getData());
	}//end testTheReaderGetsTheirViewsAndTheDefault()

	/**
	 * Without a session the answer is 401 and no role is resolved.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheAnswerIs401(): void {
		$roles = $this->createMock(type: DashboardRoleServiceInterface::class);
		$roles->expects($this->never())->method('resolveViews');
		$roles->expects($this->never())->method('resolveDefaultView');

		$response = $this->controller(user: null, roles: $roles)->roles();

		$this->assertSame(expected: 401, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testWithoutASessionTheAnswerIs401()

	/**
	 * Every signed-in user may ask, not only an admin.
	 *
	 * @return void
	 */
	public function testEverySignedInUserMayAsk(): void {
		$method = new ReflectionMethod(objectOrMethod: DashboardRolesController::class, method: 'roles');
		$this->assertCount(expectedCount: 1, haystack: $method->getAttributes(name: NoAdminRequired::class));
	}//end testEverySignedInUserMayAsk()
}//end class
