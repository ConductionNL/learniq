<?php

/**
 * Tests for ImportCaller.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ImportCaller;
use OCA\Learniq\Service\ActionAuthService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ImportCaller.
 */
#[CoversClass(\OCA\Learniq\Controller\ImportCaller::class)]
class ImportCallerTest extends TestCase {

	/**
	 * Without a session user the caller is refused with 401 and the action is never checked.
	 *
	 * @return void
	 */
	public function testAnonymousIsUnauthorised(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$auth = $this->createMock(ActionAuthService::class);
		$auth->expects(self::never())->method('requireAction');

		$result = (new ImportCaller(userSession: $session, actionAuth: $auth))->admit(action: 'import');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());
		self::assertSame(['error' => 'Not authenticated'], $result->getData());
	}//end testAnonymousIsUnauthorised()

	/**
	 * A signed-in user is admitted after the action is checked for that user.
	 *
	 * @return void
	 */
	public function testSignedInUserIsAdmittedAfterActionCheck(): void {
		$user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$auth = $this->createMock(ActionAuthService::class);
		$auth->expects(self::once())->method('requireAction')->with($user, 'import');

		$result = (new ImportCaller(userSession: $session, actionAuth: $auth))->admit(action: 'import');

		self::assertSame($user, $result);
	}//end testSignedInUserIsAdmittedAfterActionCheck()

	/**
	 * A refusal from the action check propagates and the user is not admitted.
	 *
	 * @return void
	 */
	public function testActionRefusalPropagates(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$auth = $this->createMock(ActionAuthService::class);
		$auth->method('requireAction')->willThrowException(new \RuntimeException('forbidden'));

		$this->expectException(\RuntimeException::class);
		(new ImportCaller(userSession: $session, actionAuth: $auth))->admit(action: 'import');
	}//end testActionRefusalPropagates()
}//end class
