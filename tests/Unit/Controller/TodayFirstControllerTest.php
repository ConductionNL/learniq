<?php

/**
 * The First today endpoint: session, view and failures.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\TodayFirstController;
use OCA\Learniq\Controller\TodayHeadController;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCA\Learniq\Service\Today\FirstTodayService;
use OCA\Learniq\Service\Today\MentorSignalsService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Controller\TodayFirstController::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayCard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Controller\TodayHeadController::class)]
class TodayFirstControllerTest extends TestCase {

	/**
	 * The controller with a signed-in user, or none.
	 *
	 * @param FirstTodayService         $service  The service double.
	 * @param bool                      $signedIn Whether a user is signed in.
	 * @param array<string, mixed>      $params   The query parameters.
	 * @param MentorSignalsService|null $signals  The Signals in my class double.
	 *
	 * @return TodayFirstController|TodayHeadController
	 */
	private function controller(
		FirstTodayService|FirstTodayHeadReads $service,
		bool $signedIn=true,
		array $params=[],
		?MentorSignalsService $signals=null
	): TodayFirstController|TodayHeadController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10n->method('n')->willReturnArgument(1);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));

		if ($service instanceof FirstTodayHeadReads) {
			return new TodayHeadController(request: $request, userSession: $session, l10n: $l10n, head: $service);
		}

		return new TodayFirstController(
			request: $request,
			userSession: $session,
			firstToday: $service,
			l10n: $l10n,
			signals: $signals ?? $this->createMock(originalClassName: MentorSignalsService::class)
		);
	}//end controller()

	/**
	 * The card comes back as the service answers it, for the view asked.
	 *
	 * @return void
	 */
	public function testShowAnswersTheCardForTheViewAsked(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::once())->method('cardFor')
			->with(self::isInstanceOf(className: IUser::class), 'mentor')
			->willReturn(['role' => 'mentor', 'rule' => 'unauthorised-absence', 'count' => 1]);

		$response = $this->controller(service: $service, params: ['view' => 'mentor'])->show();

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 'unauthorised-absence', actual: $response->getData()['rule']);
	}//end testShowAnswersTheCardForTheViewAsked()

	/**
	 * A rule Today has a card for comes back with the card's sentence, line and page; no rule comes back without.
	 *
	 * @return void
	 */
	public function testShowAddsWhatTheCardSaysAndOpens(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->method('cardFor')->willReturnOnConsecutiveCalls(
			['role' => 'mentor', 'rule' => 'unauthorised-absence', 'count' => 2],
			['role' => 'mentor', 'rule' => null, 'count' => 0]
		);
		$controller = $this->controller(service: $service, params: ['view' => 'mentor']);

		$card = $controller->show()->getData();
		$none = $controller->show()->getData();

		self::assertSame(expected: 'AttendanceFlags', actual: $card['page']);
		self::assertNotSame(expected: '', actual: $card['title']);
		self::assertSame(expected: 'In the last two weeks, and not yet handled.', actual: $card['reason']);
		self::assertArrayNotHasKey(key: 'title', array: $none);
	}//end testShowAddsWhatTheCardSaysAndOpens()

	/**
	 * A view that is no string is read as the default view.
	 *
	 * @return void
	 */
	public function testANonStringViewIsTheDefault(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::once())->method('cardFor')->with(self::anything(), '')->willReturn(['role' => null, 'rule' => null, 'count' => 0]);

		self::assertSame(expected: 200, actual: $this->controller(service: $service, params: ['view' => ['x']])->show()->getStatus());
	}//end testANonStringViewIsTheDefault()

	/**
	 * Without a session there is no card.
	 *
	 * @return void
	 */
	public function testSignedOutIsRefused(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::never())->method('cardFor');

		self::assertSame(expected: 401, actual: $this->controller(service: $service, signedIn: false)->show()->getStatus());
	}//end testSignedOutIsRefused()

	/**
	 * A card that could not be read answers 503 with a sentence, never the cause.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswers503(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->method('cardFor')->willReturn(null);

		$response = $this->controller(service: $service)->show();

		self::assertSame(expected: 503, actual: $response->getStatus());
		self::assertSame(expected: 'What comes first today could not be read. Try again.', actual: $response->getData()['error']);
	}//end testAFailedReadAnswers503()

	/**
	 * The role tiles come back as the service answers them, for the view asked.
	 *
	 * @return void
	 */
	public function testCountsAnswersTheTilesForTheViewAsked(): void {
		$tiles = ['role' => 'mentor', 'tiles' => [['id' => 'conference-times', 'count' => 1, 'chosen' => 16, 'total' => 27]]];
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::once())->method('tilesFor')->with(self::isInstanceOf(className: IUser::class), 'mentor')->willReturn($tiles);

		$response = $this->controller(service: $service, params: ['view' => 'mentor'])->counts();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: $tiles, actual: $response->getData());
	}//end testCountsAnswersTheTilesForTheViewAsked()

	/**
	 * The role tiles: a view that is no string is the default view.
	 *
	 * @return void
	 */
	public function testCountsReadsAViewThatIsNoStringAsTheDefault(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::once())->method('tilesFor')->with(self::anything(), '')->willReturn(['role' => null, 'tiles' => []]);

		self::assertSame(expected: Http::STATUS_OK, actual: $this->controller(service: $service, params: ['view' => ['x']])->counts()->getStatus());
	}//end testCountsReadsAViewThatIsNoStringAsTheDefault()

	/**
	 * The role tiles: nobody signed in answers 401 and reads nothing.
	 *
	 * @return void
	 */
	public function testCountsRefusesWithoutASignedInUser(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::never())->method('tilesFor');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(service: $service, signedIn: false)->counts()->getStatus());
	}//end testCountsRefusesWithoutASignedInUser()

	/**
	 * The role tiles: a failed read answers 503 with a message.
	 *
	 * @return void
	 */
	public function testCountsAnswers503WhenTheReadFailed(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->method('tilesFor')->willReturn(null);

		$response = $this->controller(service: $service)->counts();

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: 'The counts on Today could not be read. Try again.', actual: $response->getData()['error']);
	}//end testCountsAnswers503WhenTheReadFailed()

	/**
	 * The BPV hours per company come back as the service answers them; nobody signed in gets 401; a failed read 503.
	 *
	 * @return void
	 */
	public function testBpvHoursAnswersTheCompaniesOr401Or503(): void {
		$companies = ['companies' => [['company' => 'Van Dijk Machinebouw', 'students' => 2, 'weeks' => 2, 'hours' => 56.0]]];
		$service = $this->createMock(originalClassName: FirstTodayHeadReads::class);
		$service->expects(self::once())->method('hoursPerCompanyFor')->with(self::isInstanceOf(className: IUser::class))->willReturn($companies);

		$response = $this->controller(service: $service)->bpvHours();
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: $companies, actual: $response->getData());

		$none = $this->createMock(originalClassName: FirstTodayHeadReads::class);
		$none->expects(self::never())->method('hoursPerCompanyFor');
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(service: $none, signedIn: false)->bpvHours()->getStatus());

		$failed = $this->createMock(originalClassName: FirstTodayHeadReads::class);
		$failed->method('hoursPerCompanyFor')->willReturn(null);
		$response = $this->controller(service: $failed)->bpvHours();
		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: 'The BPV hours on Today could not be read. Try again.', actual: $response->getData()['error']);
	}//end testBpvHoursAnswersTheCompaniesOr401Or503()

	/**
	 * The committee's lists come back with the agenda in words; nobody signed in gets 401; a failed read 503.
	 *
	 * @return void
	 */
	public function testExamCommitteeAnswersTheListsWithTheAgendaInWords(): void {
		$service = $this->createMock(originalClassName: FirstTodayService::class);
		$service->expects(self::once())->method('examCommitteeFor')->willReturn(
			['sittings' => [], 'agenda' => [['key' => 'objections', 'count' => 1], ['key' => 'exemptions', 'count' => 2]]]
		);

		$response = $this->controller(service: $service)->examCommittee();
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(
			expected: [
				['key' => 'objections', 'count' => 1, 'item' => 'Objections to decide'],
				['key' => 'exemptions', 'count' => 2, 'item' => 'Exemption requests to decide'],
			],
			actual: $response->getData()['agenda']
		);

		$none = $this->createMock(originalClassName: FirstTodayService::class);
		$none->expects(self::never())->method('examCommitteeFor');
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(service: $none, signedIn: false)->examCommittee()->getStatus());

		$failed = $this->createMock(originalClassName: FirstTodayService::class);
		$failed->method('examCommitteeFor')->willReturn(null);
		$response = $this->controller(service: $failed)->examCommittee();
		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: 'What waits for the exam committee could not be read. Try again.', actual: $response->getData()['error']);
	}//end testExamCommitteeAnswersTheListsWithTheAgendaInWords()

	/**
	 * The lists of Today that the service words with the caller's translations, with their 503 message.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function wordedLists(): array {
		return [
			'my lessons today' => ['lessons', 'lessonsFor', 'Your lessons of today could not be read. Try again.'],
			'marking' => ['review', 'reviewFor', 'The work to mark could not be read. Try again.'],
			'leave requests' => ['leave', 'leaveFor', 'The leave requests could not be read. Try again.'],
			'lessons cancelled' => ['dropped', 'droppedFor', 'The cancelled lessons could not be read. Try again.'],
			'to report' => ['toReport', 'toReportFor', 'The pupils to report could not be read. Try again.'],
			'per year' => ['perYear', 'perYearFor', 'Absence and results per year could not be read. Try again.'],
			'absent in my lessons' => ['absent', 'absentFor', 'The pupils absent in your lessons could not be read. Try again.'],
			'my mentor group today' => ['groupDay', 'groupDayFor', 'The day of your mentor group could not be read. Try again.'],
		];
	}//end wordedLists()

	/**
	 * Each list is read for the signed-in user with the translations and answered as is; a failed read is a 503
	 * with its own sentence, and nobody signed in gets 401 without a read.
	 *
	 * @param string $endpoint The controller method.
	 * @param string $read     The service method it reads.
	 * @param string $failed   The sentence of a failed read.
	 *
	 * @return void
	 */
	#[DataProvider('wordedLists')]
	public function testAWordedListAnswersTheReadOr401Or503(string $endpoint, string $read, string $failed): void {
		$rows    = ['rows' => [['id' => $endpoint]], 'total' => 1];
		$class   = (in_array($read, ['droppedFor', 'toReportFor', 'perYearFor', 'groupDayFor'], true) === true) ? FirstTodayHeadReads::class : FirstTodayService::class;
		$service = $this->createMock(originalClassName: $class);
		$service->expects(self::exactly(count: 2))->method($read)
			->with(self::isInstanceOf(className: IUser::class), self::isInstanceOf(className: IL10N::class))
			->willReturnOnConsecutiveCalls($rows, null);
		$controller = $this->controller(service: $service);

		$response = $controller->$endpoint();
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: $rows, actual: $response->getData());

		$response = $controller->$endpoint();
		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: ['error' => $failed], actual: $response->getData());

		$none = $this->createMock(originalClassName: $class);
		$none->expects(self::never())->method($read);
		$response = $this->controller(service: $none, signedIn: false)->$endpoint();
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Sign in to open this page.'], actual: $response->getData());
	}//end testAWordedListAnswersTheReadOr401Or503()

	/**
	 * Signals in my class comes back as the service answers it; a failed read is a 503.
	 *
	 * @return void
	 */
	public function testSignalsAnswerTheMentorsRowsOrA503(): void {
		$signals = $this->createMock(originalClassName: MentorSignalsService::class);
		$signals->expects(self::exactly(count: 2))->method('signalsFor')->willReturnOnConsecutiveCalls(
			['rows' => [['learnerId' => 'fenna', 'kind' => 'grades']], 'groupName' => '3HV-B'],
			null
		);
		$controller = $this->controller(service: $this->createMock(originalClassName: FirstTodayService::class), signals: $signals);

		$first = $controller->signals();
		self::assertSame(expected: 200, actual: $first->getStatus());
		self::assertSame(expected: '3HV-B', actual: $first->getData()['groupName']);
		self::assertSame(expected: 503, actual: $controller->signals()->getStatus());
	}//end testSignalsAnswerTheMentorsRowsOrA503()
}//end class
