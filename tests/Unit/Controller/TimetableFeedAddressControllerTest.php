<?php

/**
 * Unit tests for TimetableFeedAddressController, the caller's own calendar-feed address.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-revoking-the-feed-address
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\TimetableFeedAddressController;
use OCA\Learniq\Kernel\Contracts\TimetableFeedTokenServiceInterface;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TimetableFeedAddressController.
 */
#[CoversClass(TimetableFeedAddressController::class)]
class TimetableFeedAddressControllerTest extends TestCase {

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The feed tokens.
	 *
	 * @var TimetableFeedTokenServiceInterface&MockObject
	 */
	private TimetableFeedTokenServiceInterface&MockObject $tokens;

	/**
	 * The URL generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * Fresh mocks for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->tokens = $this->createMock(originalClassName: TimetableFeedTokenServiceInterface::class);
		$this->urls = $this->createMock(originalClassName: IURLGenerator::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return TimetableFeedAddressController
	 */
	private function controller(): TimetableFeedAddressController {
		return new TimetableFeedAddressController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $this->session,
			tokens: $this->tokens,
			urls: $this->urls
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
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Status says whether the caller has a feed address.
	 *
	 * @return void
	 */
	public function testStatusReportsWhetherTheCallerHasAnAddress(): void {
		$this->signIn(uid: 'anna');
		$this->tokens->expects($this->once())->method('exists')->with('anna')->willReturn(true);

		$response = $this->controller()->status();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['exists' => true], actual: $response->getData());
	}//end testStatusReportsWhetherTheCallerHasAnAddress()

	/**
	 * Create issues a token for the caller and answers the feed and webcal addresses.
	 *
	 * @return void
	 */
	public function testCreateIssuesATokenAndAnswersBothAddresses(): void {
		$this->signIn(uid: 'anna');
		$this->tokens->expects($this->once())->method('issue')->with('anna')->willReturn('tok-1');
		$this->urls->expects($this->once())->method('linkToRouteAbsolute')
			->with('learniq.timetableFeed.feed', ['token' => 'tok-1'])
			->willReturn('https://cloud.example/apps/learniq/feed/tok-1');

		$response = $this->controller()->create();

		$this->assertSame(expected: 201, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'exists' => true,
				'url' => 'https://cloud.example/apps/learniq/feed/tok-1',
				'webcalUrl' => 'webcal://cloud.example/apps/learniq/feed/tok-1',
			],
			actual: $response->getData()
		);
	}//end testCreateIssuesATokenAndAnswersBothAddresses()

	/**
	 * A plain http address becomes a webcal address too.
	 *
	 * @return void
	 */
	public function testCreateTurnsAnHttpAddressIntoWebcal(): void {
		$this->signIn(uid: 'anna');
		$this->tokens->method('issue')->willReturn('tok-2');
		$this->urls->method('linkToRouteAbsolute')->willReturn('http://localhost/feed/tok-2');

		$this->assertSame(expected: 'webcal://localhost/feed/tok-2', actual: $this->controller()->create()->getData()['webcalUrl']);
	}//end testCreateTurnsAnHttpAddressIntoWebcal()

	/**
	 * Revoke drops the caller's token and says the address is gone.
	 *
	 * @return void
	 */
	public function testRevokeDropsTheCallersToken(): void {
		$this->signIn(uid: 'anna');
		$this->tokens->expects($this->once())->method('revoke')->with('anna');

		$response = $this->controller()->revoke();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['exists' => false], actual: $response->getData());
	}//end testRevokeDropsTheCallersToken()

	/**
	 * Without a signed-in user every action answers 401 and touches no token.
	 *
	 * @return void
	 */
	public function testEveryActionIsUnauthorisedWithoutAUser(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->tokens->expects($this->never())->method('exists');
		$this->tokens->expects($this->never())->method('issue');
		$this->tokens->expects($this->never())->method('revoke');

		foreach (['status', 'create', 'revoke'] as $action) {
			$response = $this->controller()->$action();
			$this->assertSame(expected: 401, actual: $response->getStatus(), message: $action);
			$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData(), message: $action);
		}
	}//end testEveryActionIsUnauthorisedWithoutAUser()
}//end class
