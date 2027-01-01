<?php

/**
 * Learniq CheckInCodeController unit tests: the signed-out answer and the board's code answer.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-teacher-opens-a-self-check-in-window-for-a-lesson
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CheckInCodeController;
use OCA\Learniq\Service\CheckIn\CheckInCodeService;
use OCA\Learniq\Service\StaffGroupCheck;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A signed-out caller gets 401; for a staff caller the board answer carries the
 * window's mode, the code service's seconds left and the self check-ins so far.
 */
#[CoversClass(CheckInCodeController::class)]
#[UsesClass(StaffGroupCheck::class)]
class CheckInCodeControllerCountTest extends TestCase {

	/**
	 * A controller over the given user session and objects, with an admin group manager.
	 *
	 * @param IUserSession  $session The user session.
	 * @param ObjectService $objects The OpenRegister objects.
	 * @param string        $code    The code the service answers.
	 *
	 * @return CheckInCodeController
	 */
	private function controller(IUserSession $session, ObjectService $objects, string $code = 'ABCD2345'): CheckInCodeController {
		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$codes = $this->createMock(type: CheckInCodeService::class);
		$codes->method('current')->willReturn($code);
		$codes->method('secondsLeft')->willReturn(12);

		$urls = $this->createMock(type: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://x/apps/learniq/check-in');

		return new CheckInCodeController(
			request: $this->createMock(type: IRequest::class),
			userSession: $session,
			groupManager: $groups,
			codes: $codes,
			objects: $objects,
			urls: $urls
		);
	}//end controller()

	/**
	 * A session with a signed-in user.
	 *
	 * @return IUserSession
	 */
	private function signedIn(): IUserSession {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('teacher-1');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end signedIn()

	/**
	 * Nobody is signed in: 401, and no window is read.
	 *
	 * @return void
	 */
	public function testASignedOutCallerIsUnauthorized(): void {
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$objects = $this->createMock(type: ObjectService::class);
		$objects->expects(self::never())->method('find');

		$response = $this->controller(session: $session, objects: $objects)->code(windowId: 'w-1');

		self::assertSame(expected: 401, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'unauthorized'], actual: $response->getData());
	}//end testASignedOutCallerIsUnauthorized()

	/**
	 * A window with a session counts that session's self check-ins, and the answer carries its mode and seconds left.
	 *
	 * @return void
	 */
	public function testTheBoardAnswerCountsTheSessionsSelfCheckIns(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('find')->willReturn(
			OrEntityFactory::make(['id' => 'w-3', 'mode' => 'static-code', 'sessionId' => 's-9'], 'check-in-window')
		);
		$objects->expects(self::once())->method('findAll')->with(
			config: [
				'filters' => [
					'register'  => 'learniq',
					'schema'    => 'attendance-record',
					'sessionId' => 's-9',
					'markedVia' => 'self-check-in',
				],
				'limit'   => 1000,
			],
			_rbac: false
		)->willReturn([['id' => 'a'], ['id' => 'b'], ['id' => 'c']]);

		$response = $this->controller(session: $this->signedIn(), objects: $objects)->code(windowId: 'w-3');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 3, actual: $response->getData()['checkInCount']);
		self::assertSame(expected: 'static-code', actual: $response->getData()['mode']);
		self::assertSame(expected: 12, actual: $response->getData()['secondsLeft']);
		self::assertSame(expected: 'ABCD2345', actual: $response->getData()['code']);
	}//end testTheBoardAnswerCountsTheSessionsSelfCheckIns()

	/**
	 * The check-in link carries the window id percent-encoded.
	 *
	 * @return void
	 */
	public function testTheLinkEncodesTheWindowId(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('find')->willReturn(OrEntityFactory::make(['id' => 'w a&b'], 'check-in-window'));

		$response = $this->controller(session: $this->signedIn(), objects: $objects)->code(windowId: 'w a&b');

		self::assertSame(
			expected: 'https://x/apps/learniq/check-in?window=w%20a%26b&code=ABCD2345',
			actual: $response->getData()['url']
		);
	}//end testTheLinkEncodesTheWindowId()
}//end class
