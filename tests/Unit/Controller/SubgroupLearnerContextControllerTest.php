<?php

/**
 * Learniq Subgroup Learner Context Controller Tests
 *
 * Only staff read the learner context of a subgroup.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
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

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\SubgroupLearnerContextController;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SubgroupLearnerContextServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SubgroupLearnerContextController.
 */
class SubgroupLearnerContextControllerTest extends TestCase {

	/**
	 * The controller for a caller with the given views.
	 *
	 * @param string|null $uid   The caller, or null for no session.
	 * @param array       $views The caller's learniq views.
	 *
	 * @return SubgroupLearnerContextController
	 */
	private function controller(?string $uid, array $views = ['student']): SubgroupLearnerContextController {
		$context = $this->createMock(SubgroupLearnerContextServiceInterface::class);
		$context->method('read')->willReturnCallback(
			static fn (string $subgroupId): ?array => $subgroupId === 'sg-1' ? ['id' => 'sg-1', 'name' => 'Intensive', 'members' => []] : null
		);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$roles = $this->createMock(DashboardRoleServiceInterface::class);
		$roles->method('resolveViews')->willReturn($views);

		return new SubgroupLearnerContextController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			context: $context,
			dashboardRoleService: $roles,
		);
	}//end controller()

	/**
	 * Staff read the context; an unknown subgroup is a 404.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-reader-who-is-not-staff-is-refused
	 */
	public function testStaffReadTheContext(): void {
		$teacher = $this->controller(uid: 'tom', views: ['teacher', 'student']);
		$found   = $teacher->show(id: 'sg-1');
		self::assertSame(Http::STATUS_OK, $found->getStatus());
		self::assertSame('Intensive', $found->getData()['name']);
		self::assertSame(Http::STATUS_NOT_FOUND, $teacher->show(id: 'sg-gone')->getStatus());
		self::assertSame(Http::STATUS_OK, $this->controller(uid: 'ada', views: ['admin'])->show(id: 'sg-1')->getStatus());
	}//end testStaffReadTheContext()

	/**
	 * A learner is refused, and a request without a session is unauthorised.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-reader-who-is-not-staff-is-refused
	 */
	public function testOthersAreRefused(): void {
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(uid: 'jan')->show(id: 'sg-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(uid: null)->show(id: 'sg-1')->getStatus());
	}//end testOthersAreRefused()
}//end class
