<?php

/**
 * Learniq CheckInCodeController refusal unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The board's code route refuses a non-staff user and an unknown window, and
 * counts nothing for a window that has no session yet.
 */
#[CoversClass(CheckInCodeController::class)]
#[UsesClass(StaffGroupCheck::class)]
class CheckInCodeControllerRefusalsTest extends TestCase {

	/**
	 * A controller for a signed-in user over the given objects and group manager.
	 *
	 * @param ObjectService $objects The OpenRegister objects.
	 * @param IGroupManager $groups  The group manager.
	 * @param bool          $withCodeService Whether the code service answers a code.
	 *
	 * @return CheckInCodeController
	 */
	private function controller(ObjectService $objects, IGroupManager $groups, bool $withCodeService = false): CheckInCodeController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user-1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$codes = $this->createMock(CheckInCodeService::class);
		if ($withCodeService === true) {
			$codes->method('current')->willReturn('ABCD2345');
			$codes->method('secondsLeft')->willReturn(30);
		} else {
			$codes->expects(self::never())->method('current');
		}

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://x/apps/learniq/check-in');

		return new CheckInCodeController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			groupManager: $groups,
			codes: $codes,
			objects: $objects,
			urls: $urls
		);
	}//end controller()

	/**
	 * A user who is neither admin nor in a staff group gets 403 and nothing is read.
	 *
	 * @return void
	 */
	public function testANonStaffUserIsRefused(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(false);
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::never())->method('find');

		$response = $this->controller(objects: $objects, groups: $groups)->code(windowId: 'w-1');

		self::assertSame(403, $response->getStatus());
		self::assertSame(['error' => 'forbidden'], $response->getData());
	}//end testANonStaffUserIsRefused()

	/**
	 * An unknown window answers 404 and no code is made.
	 *
	 * @return void
	 */
	public function testAnUnknownWindowAnswersNotFound(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('no such window'));

		$response = $this->controller(objects: $objects, groups: $groups)->code(windowId: 'w-missing');

		self::assertSame(404, $response->getStatus());
		self::assertSame(['error' => 'not_found'], $response->getData());
	}//end testAnUnknownWindowAnswersNotFound()

	/**
	 * An admin reads the code of a window that has no session: the count is 0 and no list is read.
	 *
	 * @return void
	 */
	public function testAWindowWithoutASessionCountsNothing(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(OrEntityFactory::make(['id' => 'w-2'], 'check-in-window'));
		$objects->expects(self::never())->method('findAll');

		$response = $this->controller(objects: $objects, groups: $groups, withCodeService: true)->code(windowId: 'w-2');

		self::assertSame(200, $response->getStatus());
		self::assertSame(0, $response->getData()['checkInCount']);
		self::assertSame('rotating-qr', $response->getData()['mode'], 'a window without a mode rotates its QR code');
		self::assertSame('https://x/apps/learniq/check-in?window=w-2&code=ABCD2345', $response->getData()['url']);
	}//end testAWindowWithoutASessionCountsNothing()
}//end class
