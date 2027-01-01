<?php

/**
 * CallerActionCheckTest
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
 * @spec exclude Test of controller plumbing, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CallerActionCheck;
use OCA\Learniq\Service\ActionAuthService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * The check refuses a caller who is not signed in with 401, a caller the action matrix
 * refuses with 403 and the matrix's own message, and lets everyone else through with null.
 */
#[CoversClass(CallerActionCheck::class)]
final class CallerActionCheckTest extends TestCase {

	/**
	 * The mocked user session.
	 *
	 * @var IUserSession&Stub
	 */
	private IUserSession&Stub $session;

	/**
	 * The mocked action matrix.
	 *
	 * @var ActionAuthService&MockObject
	 */
	private ActionAuthService&MockObject $auth;

	/**
	 * Builds the check on a mocked session and action matrix.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session = $this->createStub(type: IUserSession::class);
		$this->auth    = $this->createMock(type: ActionAuthService::class);
	}//end setUp()

	/**
	 * Nobody signed in is refused with 401, and the matrix is never asked.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsRefusedWith401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->auth->expects($this->never())->method('requireAction');

		$response = (new CallerActionCheck(userSession: $this->session, actionAuth: $this->auth))->refusal(action: 'course.plan');

		self::assertNotNull(actual: $response);
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testNobodySignedInIsRefusedWith401()

	/**
	 * A caller the matrix refuses gets 403 with the matrix's message.
	 *
	 * @return void
	 */
	public function testACallerTheMatrixRefusesGets403WithItsMessage(): void {
		$user = $this->createStub(type: IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->auth->expects($this->once())->method('requireAction')
			->with($user, 'course.plan')
			->willThrowException(new OCSForbiddenException('Not allowed to plan.'));

		$response = (new CallerActionCheck(userSession: $this->session, actionAuth: $this->auth))->refusal(action: 'course.plan');

		self::assertNotNull(actual: $response);
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Not allowed to plan.'], actual: $response->getData());
	}//end testACallerTheMatrixRefusesGets403WithItsMessage()

	/**
	 * A signed-in caller the matrix allows is not refused, and the matrix is asked once for that action.
	 *
	 * @return void
	 */
	public function testAnAllowedCallerIsNotRefused(): void {
		$user = $this->createStub(type: IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->auth->expects($this->once())->method('requireAction')->with($user, 'course.plan');

		self::assertNull(actual: (new CallerActionCheck(userSession: $this->session, actionAuth: $this->auth))->refusal(action: 'course.plan'));
	}//end testAnAllowedCallerIsNotRefused()
}//end class
