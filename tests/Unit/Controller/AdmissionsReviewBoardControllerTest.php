<?php

/**
 * Learniq AdmissionsReviewBoardController tests.
 *
 * The review board joins each pending application to its round and counts the
 * seats the round has left, so the join is pinned: which applications are
 * listed, the seats remaining, the uncapped round, the missing round and the
 * order, and the endpoint's own refusals.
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
 *
 * @spec openspec/changes/declarative-pages-g1-1-admissions-review-board/specs/enrolment/spec.md#scenario-the-review-board-lists-pending-applications-over-an-endpoint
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
use RuntimeException;

/**
 * Tests the joined rows of the admissions review board.
 */
class AdmissionsReviewBoardControllerTest extends TestCase {
	/**
	 * Applications and rounds for the join.
	 *
	 * @return array{0: array<int,array<string,mixed>>, 1: array<int,array<string,mixed>>}
	 */
	private static function fixtures(): array {
		$applications = [
			['id' => 'a2', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r1', 'applicantGivenName' => 'Bo', 'applicantFamilyName' => 'Berg', 'submittedAt' => '2027-01-03'],
			['id' => 'a1', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r1', 'applicantGivenName' => 'Ada', 'applicantFamilyName' => 'Aa', 'submittedAt' => '2027-01-02'],
			['id' => 'a3', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r1'],
			['id' => 'a4', 'lifecycle' => 'converted', 'admissionsRoundId' => 'r1'],
			['id' => 'a5', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r2'],
			['id' => 'a6', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r2', 'submittedAt' => '2027-01-04'],
			['id' => 'a7', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'gone', 'submittedAt' => '2027-01-05'],
			['id' => 'a8', 'lifecycle' => 'draft', 'admissionsRoundId' => 'r1'],
		];
		$rounds       = [
			['id' => 'r1', 'kind' => 'generic', 'applicationDeadline' => '2027-02-01', 'capacity' => 3],
			['id' => 'r2', 'kind' => 'mbo-toelatingsrecht', 'applicationDeadline' => '2027-03-01', 'capacity' => null],
		];

		return [$applications, $rounds];
	}//end fixtures()

	/**
	 * A controller over the given object reads.
	 *
	 * @param IUser|null $user  The signed-in user, or null.
	 * @param callable   $reads Answers findAll(config).
	 *
	 * @return AdmissionsReviewBoardController
	 */
	private function controller(?IUser $user, callable $reads): AdmissionsReviewBoardController {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$objects = $this->createStub(ObjectService::class);
		$objects->method('findAll')->willReturnCallback($reads);

		return new AdmissionsReviewBoardController(
			request: $this->createStub(IRequest::class),
			userSession: $session,
			objectService: $objects,
			logger: $this->createStub(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * Only pending applications are listed, oldest first, with their round and seats left.
	 *
	 * @return void
	 */
	public function testJoinListsPendingApplicationsWithRoundAndSeatsLeft(): void {
		[$applications, $rounds] = self::fixtures();
		$rows                    = AdmissionsReviewBoardController::join(applications: $applications, rounds: $rounds);

		$this->assertSame(['a1', 'a2', 'a6', 'a7'], array_column($rows, 'id'));
		$this->assertSame('Ada Aa', $rows[0]['applicant']);
		$this->assertSame('generic', $rows[0]['roundKind']);
		$this->assertSame('2027-02-01', $rows[0]['deadline']);
		$this->assertSame(3, $rows[0]['capacity']);
		$this->assertSame(1, $rows[0]['remaining'], 'three seats, one placed and one converted');
	}//end testJoinListsPendingApplicationsWithRoundAndSeatsLeft()

	/**
	 * An uncapped round and a missing round leave the seats empty; a nameless applicant shows the id.
	 *
	 * @return void
	 */
	public function testJoinHandlesUncappedAndMissingRounds(): void {
		[$applications, $rounds] = self::fixtures();
		$rows                    = array_column(AdmissionsReviewBoardController::join(applications: $applications, rounds: $rounds), null, 'id');

		$this->assertNull($rows['a6']['remaining']);
		$this->assertSame('a6', $rows['a6']['applicant']);
		$this->assertSame('mbo-toelatingsrecht', $rows['a6']['roundKind']);
		$this->assertSame('unknown', $rows['a7']['roundKind']);
		$this->assertNull($rows['a7']['remaining']);
	}//end testJoinHandlesUncappedAndMissingRounds()

	/**
	 * Seats never go below zero when more were placed than the round holds.
	 *
	 * @return void
	 */
	public function testRemainingSeatsNeverNegative(): void {
		$applications = [
			['id' => 'p1', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r'],
			['id' => 'p2', 'lifecycle' => 'placed', 'admissionsRoundId' => 'r'],
			['id' => 'q', 'lifecycle' => 'intake-completed', 'admissionsRoundId' => 'r', 'submittedAt' => '2027-01-01'],
		];
		$rows         = AdmissionsReviewBoardController::join(applications: $applications, rounds: [['id' => 'r', 'capacity' => 1]]);

		$this->assertSame(0, $rows[0]['remaining']);
	}//end testRemainingSeatsNeverNegative()

	/**
	 * The endpoint answers the joined rows under results.
	 *
	 * @return void
	 */
	public function testRowsAnswersResults(): void {
		[$applications, $rounds] = self::fixtures();
		$controller              = $this->controller(
			user: $this->createStub(IUser::class),
			reads: static fn (array $config): array => (($config['filters']['schema'] === 'admission') ? $applications : $rounds),
		);

		$response = $controller->rows();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['a1', 'a2', 'a6', 'a7'], array_column($response->getData()['results'], 'id'));
	}//end testRowsAnswersResults()

	/**
	 * A caller who is not signed in is refused.
	 *
	 * @return void
	 */
	public function testRowsRefusesAnonymous(): void {
		$controller = $this->controller(user: null, reads: static fn (array $config): array => []);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->rows()->getStatus());
	}//end testRowsRefusesAnonymous()

	/**
	 * A failed read is an error, never an empty board.
	 *
	 * @return void
	 */
	public function testRowsReportsAFailedRead(): void {
		$controller = $this->controller(
			user: $this->createStub(IUser::class),
			reads: static function (array $config): array {
				throw new RuntimeException('down');
			},
		);

		$response = $controller->rows();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertArrayNotHasKey('results', $response->getData());
	}//end testRowsReportsAFailedRead()
}//end class
