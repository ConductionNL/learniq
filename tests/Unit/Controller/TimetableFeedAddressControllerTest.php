<?php

/**
 * TimetableFeedAddressController unit tests: a user's private calendar feed address.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\TimetableFeedAddressController;
use OCA\Learniq\Kernel\Contracts\TimetableFeedTokenServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Status, create and revoke answer for the signed-in user only.
 *
 * @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-revoking-the-feed-address
 */
#[CoversClass(TimetableFeedAddressController::class)]
class TimetableFeedAddressControllerTest extends TestCase {

	private IUserSession&MockObject $session;

	private TimetableFeedTokenServiceInterface&MockObject $tokens;

	private IURLGenerator&MockObject $urls;

	private TimetableFeedAddressController $controller;

	protected function setUp(): void {
		$this->session    = $this->createMock(IUserSession::class);
		$this->tokens     = $this->createMock(TimetableFeedTokenServiceInterface::class);
		$this->urls       = $this->createMock(IURLGenerator::class);
		$this->controller = new TimetableFeedAddressController($this->createMock(IRequest::class), $this->session, $this->tokens, $this->urls);
	}//end setUp()

	private function signIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	public function testEveryActionRefusesAnonymousCallersAndTouchesNoToken(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->tokens->expects($this->never())->method('exists');
		$this->tokens->expects($this->never())->method('issue');
		$this->tokens->expects($this->never())->method('revoke');

		foreach ([$this->controller->status(), $this->controller->create(), $this->controller->revoke()] as $response) {
			$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
			$this->assertSame(['error' => 'Not authenticated'], $response->getData());
		}
	}//end testEveryActionRefusesAnonymousCallersAndTouchesNoToken()

	public function testStatusSaysWhetherTheUserHasAnAddress(): void {
		$this->signIn();
		$this->tokens->method('exists')->with('anna')->willReturn(true);

		$this->assertSame(['exists' => true], $this->controller->status()->getData());
	}//end testStatusSaysWhetherTheUserHasAnAddress()

	public function testCreateIssuesATokenAndAnswersTheUrlAndItsWebcalTwin(): void {
		$this->signIn();
		$this->tokens->expects($this->once())->method('issue')->with('anna')->willReturn('secret-token');
		$this->urls->expects($this->once())->method('linkToRouteAbsolute')
			->with('learniq.timetableFeed.feed', ['token' => 'secret-token'])
			->willReturn('https://school.example/feed/secret-token');

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(
			['exists' => true, 'url' => 'https://school.example/feed/secret-token', 'webcalUrl' => 'webcal://school.example/feed/secret-token'],
			$response->getData()
		);
	}//end testCreateIssuesATokenAndAnswersTheUrlAndItsWebcalTwin()

	public function testRevokeDropsTheUsersAddress(): void {
		$this->signIn();
		$this->tokens->expects($this->once())->method('revoke')->with('anna');

		$this->assertSame(['exists' => false], $this->controller->revoke()->getData());
	}//end testRevokeDropsTheUsersAddress()
}//end class
