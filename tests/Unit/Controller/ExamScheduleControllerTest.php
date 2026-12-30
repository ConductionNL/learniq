<?php
/**
 * Learniq ExamScheduleController tests
 *
 * Only an administrator or a member of a planner group reads a sitting's
 * overview and its available invigilators; everyone else gets a 403, and an
 * unknown sitting gets a 404.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/exam-schedule/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ExamScheduleController;
use OCA\Learniq\Kernel\Contracts\ExamSittingOverviewInterface;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the exam schedule endpoints and their planner check.
 *
 * @spec openspec/specs/exam-schedule/spec.md
 */
class ExamScheduleControllerTest extends TestCase {

	private ExamSittingOverviewInterface&MockObject $overview;

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	/**
	 * Build the controller over mocks, with nobody signed in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->overview = $this->createMock(originalClassName: ExamSittingOverviewInterface::class);
		$this->session  = $this->createMock(originalClassName: IUserSession::class);
		$this->groups   = $this->createMock(originalClassName: IGroupManager::class);
		$this->session->method('getUser')->willReturn(null);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return ExamScheduleController
	 */
	private function controller(): ExamScheduleController {
		return new ExamScheduleController(
			request: $this->createMock(originalClassName: IRequest::class),
			overview: $this->overview,
			userSession: $this->session,
			groupManager: $this->groups
		);
	}//end controller()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->session = $session;
	}//end signIn()

	/**
	 * Nobody signed in is forbidden and the overview is never read.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsForbidden(): void {
		$this->overview->expects($this->never())->method('overview');
		$this->overview->expects($this->never())->method('availableInvigilators');

		$overview = $this->controller()->overview(id: 's1');
		$people   = $this->controller()->availableInvigilators(id: 's1');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $overview->getStatus());
		self::assertSame(expected: ['error' => 'forbidden'], actual: $overview->getData());
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $people->getStatus());
	}//end testNobodySignedInIsForbidden()

	/**
	 * A user who is neither an admin nor in a planner group is forbidden.
	 *
	 * @return void
	 */
	public function testAUserOutsideEveryPlannerGroupIsForbidden(): void {
		$this->signIn(uid: 'anna');
		$this->groups->method('isAdmin')->with('anna')->willReturn(false);
		$this->groups->method('isInGroup')->willReturn(false);
		$this->overview->expects($this->never())->method('overview');

		$response = $this->controller()->overview(id: 's1');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAUserOutsideEveryPlannerGroupIsForbidden()

	/**
	 * An administrator reads the overview of a sitting.
	 *
	 * @return void
	 */
	public function testAnAdminReadsTheOverview(): void {
		$this->signIn(uid: 'root');
		$this->groups->method('isAdmin')->with('root')->willReturn(true);
		$this->overview->expects($this->once())->method('overview')->with(sittingId: 's9')->willReturn(['sitting' => 's9']);

		$response = $this->controller()->overview(id: 's9');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['sitting' => 's9'], actual: $response->getData());
	}//end testAnAdminReadsTheOverview()

	/**
	 * Each planner group, and only those, let a member through.
	 *
	 * @return void
	 */
	public function testEveryPlannerGroupLetsAMemberThrough(): void {
		foreach (['instructors', 'hr', 'compliance-officers', 'team-leads'] as $group) {
			$this->signIn(uid: 'anna');
			$groups = $this->createMock(originalClassName: IGroupManager::class);
			$groups->method('isAdmin')->willReturn(false);
			$groups->method('isInGroup')->willReturnCallback(
				static fn (string $uid, string $name): bool => $uid === 'anna' && $name === $group
			);
			$this->groups = $groups;
			$this->overview = $this->createMock(originalClassName: ExamSittingOverviewInterface::class);
			$this->overview->method('overview')->willReturn(['ok' => true]);

			$response = $this->controller()->overview(id: 's1');

			self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus(), message: $group);
		}
	}//end testEveryPlannerGroupLetsAMemberThrough()

	/**
	 * A planner asking for an unknown sitting gets a 404 on both endpoints.
	 *
	 * @return void
	 */
	public function testAnUnknownSittingIsNotFound(): void {
		$this->signIn(uid: 'root');
		$this->groups->method('isAdmin')->willReturn(true);
		$this->overview->method('overview')->willReturn(null);
		$this->overview->method('availableInvigilators')->willReturn(null);

		$overview = $this->controller()->overview(id: 'nope');
		$people   = $this->controller()->availableInvigilators(id: 'nope');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $overview->getStatus());
		self::assertSame(expected: ['error' => 'not_found'], actual: $overview->getData());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $people->getStatus());
		self::assertSame(expected: ['error' => 'not_found'], actual: $people->getData());
	}//end testAnUnknownSittingIsNotFound()

	/**
	 * The available invigilators come back under an `invigilators` key.
	 *
	 * @return void
	 */
	public function testAvailableInvigilatorsAreListedUnderTheirKey(): void {
		$this->signIn(uid: 'root');
		$this->groups->method('isAdmin')->willReturn(true);
		$this->overview->expects($this->once())->method('availableInvigilators')->with(sittingId: 's2')->willReturn([['id' => 'u1']]);

		$response = $this->controller()->availableInvigilators(id: 's2');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['invigilators' => [['id' => 'u1']]], actual: $response->getData());
	}//end testAvailableInvigilatorsAreListedUnderTheirKey()
}//end class
