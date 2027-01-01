<?php

/**
 * Learniq Admissions Review Board Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One read-only endpoint: the applications that have completed intake and wait
 * for a placement decision, each joined to its admissions round (kind,
 * deadline) and to the seats that round has left. The join crosses two
 * schemas and counts placed rows per round, which a single OpenRegister query
 * cannot express; the manifest index page reads these rows and links each to
 * the application page, where the decision guards still apply.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-frontend-is-declarative-with-one-named-admissions-review-exception
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Composes the rows of the admissions review board.
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
 */
class AdmissionsReviewBoardController extends Controller {

	/**
	 * OR register slug for Learniq objects.
	 */
	private const REGISTER = 'learniq';

	/**
	 * OR schema slug of an application.
	 */
	private const APPLICATION_SCHEMA = 'admission';

	/**
	 * OR schema slug of an admissions round.
	 */
	private const ROUND_SCHEMA = 'admissions-round';

	/**
	 * The most rows read from either schema in one request.
	 */
	private const READ_LIMIT = 200;

	/**
	 * Lifecycle of an application that waits for a decision.
	 */
	private const PENDING = 'intake-completed';

	/**
	 * Lifecycles that use up a seat of the round.
	 *
	 * @var list<string>
	 */
	private const SEAT_TAKING = ['placed', 'converted'];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param IUserSession $userSession Current user session.
	 * @param ObjectService $objectService OR object service for the reads.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The applications awaiting a decision, with their round and seats left.
	 *
	 * OpenRegister's RBAC on the two schemas decides what the caller may read;
	 * this endpoint only needs an authenticated session.
	 *
	 * @return JSONResponse `{results: [...], total: int}`.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$applications = $this->readRows(schema: self::APPLICATION_SCHEMA);
			$rounds       = $this->readRows(schema: self::ROUND_SCHEMA);
		} catch (Throwable $e) {
			$this->logger->warning('[AdmissionsReviewBoardController] read failed: {message}', ['message' => $e->getMessage()]);
			return new JSONResponse(data: ['error' => 'The board could not be read'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$results = self::compose(applications: $applications, rounds: $rounds);

		return new JSONResponse(data: ['results' => $results, 'total' => count($results)]);
	}//end index()

	/**
	 * Join the pending applications to their rounds.
	 *
	 * @param list<array<string,mixed>> $applications All applications read.
	 * @param list<array<string,mixed>> $rounds       All rounds read.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
	 */
	public static function compose(array $applications, array $rounds): array {
		$roundsById = [];
		foreach ($rounds as $round) {
			$roundsById[(string) ($round['id'] ?? ($round['uuid'] ?? ''))] = $round;
		}

		$seatsTaken = [];
		foreach ($applications as $application) {
			if (in_array($application['lifecycle'] ?? null, self::SEAT_TAKING, true) === true) {
				$roundId              = (string) ($application['admissionsRoundId'] ?? '');
				$seatsTaken[$roundId] = (($seatsTaken[$roundId] ?? 0) + 1);
			}
		}

		$rows = [];
		foreach ($applications as $application) {
			if (($application['lifecycle'] ?? null) !== self::PENDING) {
				continue;
			}

			$roundId = (string) ($application['admissionsRoundId'] ?? '');
			$round   = ($roundsById[$roundId] ?? null);
			$seats   = null;
			if ($round !== null && isset($round['capacity']) === true) {
				$seats = max(0, ((int) $round['capacity'] - ($seatsTaken[$roundId] ?? 0)));
			}

			$rows[] = [
				'id'             => ($application['id'] ?? ($application['uuid'] ?? null)),
				'applicant'      => self::applicantName(application: $application),
				'roundKind'      => ($round['kind'] ?? null),
				'deadline'       => ($round['applicationDeadline'] ?? null),
				'capacity'       => ($round['capacity'] ?? null),
				'seatsRemaining' => $seats,
				'submittedAt'    => ($application['submittedAt'] ?? null),
			];
		}

		return $rows;
	}//end compose()

	/**
	 * The applicant's display name, falling back to the application id.
	 *
	 * @param array<string,mixed> $application The application row.
	 *
	 * @return string
	 */
	private static function applicantName(array $application): string {
		$name = trim(((string) ($application['applicantGivenName'] ?? '')) . ' ' . ((string) ($application['applicantFamilyName'] ?? '')));
		if ($name !== '') {
			return $name;
		}

		return (string) ($application['id'] ?? ($application['uuid'] ?? ''));
	}//end applicantName()

	/**
	 * Read the rows of one schema as arrays.
	 *
	 * @param string $schema Schema slug.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function readRows(string $schema): array {
		$found = $this->objectService->findAll(
			['filters' => ['register' => self::REGISTER, 'schema' => $schema], 'limit' => self::READ_LIMIT]
		);

		$rows = [];
		foreach ($found as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end readRows()
}//end class
