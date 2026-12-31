<?php

/**
 * Learniq TodayHeadController tests.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\TodayHeadController;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each head endpoint reads its own data for the signed-in user, or answers 401 and 503.
 */
#[CoversClass(\OCA\Learniq\Controller\TodayHeadController::class)]
class TodayHeadControllerTest extends TestCase {

	/**
	 * The five endpoints, the read each one calls and its failure message.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function endpoints(): array {
		return [
			'bpv hours'  => ['bpvHours', 'hoursPerCompanyFor', 'The BPV hours on Today could not be read. Try again.'],
			'dropped'    => ['dropped', 'droppedFor', 'The cancelled lessons could not be read. Try again.'],
			'to report'  => ['toReport', 'toReportFor', 'The pupils to report could not be read. Try again.'],
			'per year'   => ['perYear', 'perYearFor', 'Absence and results per year could not be read. Try again.'],
			'group day'  => ['groupDay', 'groupDayFor', 'The day of your mentor group could not be read. Try again.'],
		];
	}//end endpoints()

	/**
	 * A signed-in user gets what the matching read returned.
	 *
	 * @param string $action The controller method.
	 * @param string $read   The read it must call.
	 * @param string $failed Its failure message.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testAnswersWithTheReadResult(string $action, string $read, string $failed): void {
		$user = $this->createStub(IUser::class);
		$head = $this->createMock(FirstTodayHeadReads::class);
		$head->expects($this->once())->method($read)->willReturn(['rows' => [1, 2]]);

		$response = $this->controller($user, $head)->$action();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['rows' => [1, 2]], $response->getData());
	}//end testAnswersWithTheReadResult()

	/**
	 * A failed read answers 503 with the endpoint's own message.
	 *
	 * @param string $action The controller method.
	 * @param string $read   The read it must call.
	 * @param string $failed Its failure message.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testFailedReadAnswers503WithItsMessage(string $action, string $read, string $failed): void {
		$head = $this->createStub(FirstTodayHeadReads::class);
		$head->method($read)->willReturn(null);

		$response = $this->controller($this->createStub(IUser::class), $head)->$action();

		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		self::assertSame(['error' => $failed], $response->getData());
	}//end testFailedReadAnswers503WithItsMessage()

	/**
	 * Nobody signed in: 401 and no read is made.
	 *
	 * @param string $action The controller method.
	 * @param string $read   The read it must not call.
	 * @param string $failed Its failure message.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testNoUserAnswers401WithoutReading(string $action, string $read, string $failed): void {
		$head = $this->createMock(FirstTodayHeadReads::class);
		$head->expects($this->never())->method($read);

		$response = $this->controller(null, $head)->$action();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		self::assertSame(['error' => 'Sign in to open this page.'], $response->getData());
	}//end testNoUserAnswers401WithoutReading()

	/**
	 * Build the controller for a session user.
	 *
	 * @param IUser|null          $user The signed-in user.
	 * @param FirstTodayHeadReads $head The head reads.
	 *
	 * @return TodayHeadController
	 */
	private function controller(?IUser $user, FirstTodayHeadReads $head): TodayHeadController {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturn('');
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TodayHeadController($request, $session, $l10n, $head);
	}//end controller()
}//end class
