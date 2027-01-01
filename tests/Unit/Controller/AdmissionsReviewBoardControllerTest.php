<?php

/**
 * Tests for AdmissionsReviewBoardController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\AdmissionsReviewBoardController;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for AdmissionsReviewBoardController.
 */
class AdmissionsReviewBoardControllerTest extends TestCase {

	/**
	 * Build the controller around a session and an object service.
	 *
	 * @param IUser|null    $user          The signed-in user.
	 * @param ObjectService $objectService The object service.
	 *
	 * @return AdmissionsReviewBoardController
	 */
	private function controller(?IUser $user, ObjectService $objectService): AdmissionsReviewBoardController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new AdmissionsReviewBoardController(
			$this->createMock(IRequest::class),
			$session,
			$objectService,
			$this->createMock(LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A caller without a session is refused before anything is read.
	 *
	 * @return void
	 */
	public function testUnauthenticatedCallerIsRejected(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');

		$response = $this->controller(user: null, objectService: $objectService)->index();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testUnauthenticatedCallerIsRejected()

	/**
	 * Only intake-completed applications are listed, joined to their round,
	 * with the seats left after placed and converted applications.
	 *
	 * @return void
	 */
	public function testOnlyPendingApplicationsAreListedWithRoundAndSeats(): void {
		$applications = [
			['id' => 'a1', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r1', 'applicantGivenName' => 'Sam', 'applicantFamilyName' => 'Jansen', 'submittedAt' => '2027-01-02'],
			['id' => 'a2', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r1'],
			['id' => 'a3', 'lifecycle' => 'converted', 'admissionsRoundId' => 'r1'],
			['id' => 'a4', 'lifecycle' => 'submitted', 'admissionsRoundId' => 'r1'],
			['id' => 'a5', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r2'],
		];
		$rounds       = [
			['id' => 'r1', 'kind' => 'generic', 'applicationDeadline' => '2027-03-01', 'capacity' => 5],
			['id' => 'r2', 'kind' => 'mbo-toelatingsrecht', 'applicationDeadline' => '2027-04-01'],
		];

		$rows = AdmissionsReviewBoardController::compose(applications: $applications, rounds: $rounds);

		$this->assertCount(2, $rows);
		$this->assertSame(expected: 'a1', actual: $rows[0]['id']);
		$this->assertSame(expected: 'Sam Jansen', actual: $rows[0]['applicant']);
		$this->assertSame(expected: 'generic', actual: $rows[0]['roundKind']);
		$this->assertSame(expected: '2027-03-01', actual: $rows[0]['deadline']);
		$this->assertSame(expected: 3, actual: $rows[0]['seatsRemaining']);
		$this->assertSame(expected: 'a5', actual: $rows[1]['id']);
		$this->assertSame(expected: 'a5', actual: $rows[1]['applicant']);
		$this->assertNull($rows[1]['seatsRemaining']);
	}//end testOnlyPendingApplicationsAreListedWithRoundAndSeats()

	/**
	 * Seats left never go below zero, and an unknown round leaves the round
	 * columns empty.
	 *
	 * @return void
	 */
	public function testSeatsStayAtZeroAndUnknownRoundLeavesColumnsEmpty(): void {
		$applications = [
			['id' => 'a1', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r1'],
			['id' => 'a2', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r1'],
			['id' => 'a3', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r1'],
			['id' => 'a4', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'gone'],
		];
		$rounds       = [['id' => 'r1', 'kind' => 'generic', 'capacity' => 1]];

		$rows = AdmissionsReviewBoardController::compose(applications: $applications, rounds: $rounds);

		$this->assertSame(expected: 0, actual: $rows[0]['seatsRemaining']);
		$this->assertNull($rows[1]['roundKind']);
		$this->assertNull($rows[1]['seatsRemaining']);
	}//end testSeatsStayAtZeroAndUnknownRoundLeavesColumnsEmpty()

	/**
	 * The endpoint answers the rows and their total.
	 *
	 * @return void
	 */
	public function testIndexAnswersRowsAndTotal(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config): array {
				if ($config['filters']['schema'] === 'admission') {
					return [['id' => 'a1', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r1']];
				}

				return [['id' => 'r1', 'kind' => 'generic', 'capacity' => 2]];
			}
		);

		$response = $this->controller(user: $this->createMock(IUser::class), objectService: $objectService)->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 1, actual: $response->getData()['total']);
		$this->assertSame(expected: 2, actual: $response->getData()['results'][0]['seatsRemaining']);
	}//end testIndexAnswersRowsAndTotal()

	/**
	 * A failing read answers a server error, not a partial board.
	 *
	 * @return void
	 */
	public function testFailedReadAnswersServerError(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willThrowException(new \RuntimeException('down'));

		$response = $this->controller(user: $this->createMock(IUser::class), objectService: $objectService)->index();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
	}//end testFailedReadAnswersServerError()
}//end class
