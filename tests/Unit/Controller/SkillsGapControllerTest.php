<?php

/**
 * Tests for the skills gap controller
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
 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\SkillsGapController;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SkillsGapServiceInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SkillsGapController.
 */
class SkillsGapControllerTest extends TestCase {

	/**
	 * The controller for a caller with the given views, over a service that answers a fixed comparison.
	 *
	 * @param string|null        $uid     The caller, or null when signed out.
	 * @param array<int, string> $views   The caller's learniq views.
	 * @param string|null        $manager The manager of any learner.
	 * @param array|null         $cohort  What the service answers for a cohort.
	 *
	 * @return SkillsGapController
	 */
	private function controller(?string $uid, array $views = [], ?string $manager = null, ?array $cohort = null): SkillsGapController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$service = $this->createMock(SkillsGapServiceInterface::class);
		$service->method('forLearner')->willReturnCallback(static fn (string $id): array => ['learnerId' => $id]);
		$service->method('managerOf')->willReturn($manager);
		$service->method('forCohort')->willReturn($cohort);
		$roles = $this->createMock(DashboardRoleServiceInterface::class);
		$roles->method('resolveViews')->willReturn($views);

		return new SkillsGapController(request: $this->createMock(IRequest::class), userSession: $session, skillsGap: $service, dashboardRoleService: $roles);
	}//end controller()

	/**
	 * Signed out is 401, and a learner reads their own gap by default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
	 */
	public function testSignedOutIs401AndALearnerReadsTheirOwn(): void {
		self::assertSame(401, $this->controller(uid: null)->show()->getStatus());

		$own = $this->controller(uid: 'anna')->show();
		self::assertSame(200, $own->getStatus());
		self::assertSame('anna', $own->getData()['learnerId']);
	}//end testSignedOutIs401AndALearnerReadsTheirOwn()

	/**
	 * Another learner is readable by their manager and by staff, and by nobody else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
	 */
	public function testAnotherLearnerNeedsTheManagerOrStaff(): void {
		self::assertSame(403, $this->controller(uid: 'eve')->show(learnerId: 'anna')->getStatus());
		self::assertSame(200, $this->controller(uid: 'mara', manager: 'mara')->show(learnerId: 'anna')->getStatus());
		self::assertSame(200, $this->controller(uid: 'tina', views: ['teacher'])->show(learnerId: 'anna')->getStatus());
	}//end testAnotherLearnerNeedsTheManagerOrStaff()

	/**
	 * A cohort is for staff only, and an unknown cohort is 404.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
	 */
	public function testACohortIsStaffOnlyAnd404WhenUnknown(): void {
		self::assertSame(403, $this->controller(uid: 'anna', manager: 'anna')->show(cohortId: 'co-1')->getStatus());
		self::assertSame(404, $this->controller(uid: 'tina', views: ['admin'])->show(cohortId: 'co-1')->getStatus());

		$found = $this->controller(uid: 'tina', views: ['teacher'], cohort: ['cohortId' => 'co-1', 'cohortName' => 'Class 1', 'rows' => []])->show(cohortId: 'co-1');
		self::assertSame(200, $found->getStatus());
		self::assertSame('Class 1', $found->getData()['cohortName']);
	}//end testACohortIsStaffOnlyAnd404WhenUnknown()
}//end class
