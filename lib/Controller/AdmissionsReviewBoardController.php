<?php

/**
 * Learniq Admissions Review Board Controller
 *
 * The coordinator's queue of applications waiting for a decision, each joined
 * to its admissions round (kind, deadline) and the seats the round has left.
 * A list page cannot join two schemas, so the page reads this endpoint.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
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
 * Pending applications joined to their round and remaining capacity.
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
 */
class AdmissionsReviewBoardController extends Controller {
	private const PENDING = 'intake-completed';

	private const PLACED = ['placed', 'converted'];

	/**
	 * Constructor.
	 *
	 * @param IRequest        $request       HTTP request.
	 * @param IUserSession    $userSession   Current user session.
	 * @param ObjectService   $objectService OpenRegister object access (reads as the caller).
	 * @param LoggerInterface $logger        Logger.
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
	 * The applications waiting for a decision, oldest submission first.
	 *
	 * OpenRegister reads as the caller, so what a reader may see is what their
	 * rights on applications and rounds allow, as on the old page.
	 *
	 * @return JSONResponse { results: list of review rows }.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
	 */
	#[NoAdminRequired]
	public function rows(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$applications = $this->read(schema: 'admission');
			$rounds       = $this->read(schema: 'admissions-round');
		} catch (Throwable $e) {
			$this->logger->warning('Admissions review board read failed: {message}', ['message' => $e->getMessage()]);
			return new JSONResponse(data: ['error' => 'Could not read the applications'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: ['results' => self::join(applications: $applications, rounds: $rounds)]);
	}//end rows()

	/**
	 * Join pending applications to their round.
	 *
	 * @param array<int,array<string,mixed>> $applications Every application.
	 * @param array<int,array<string,mixed>> $rounds       Every admissions round.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
	 */
	public static function join(array $applications, array $rounds): array {
		$roundsById = [];
		foreach ($rounds as $round) {
			$roundsById[(string) ($round['id'] ?? ($round['uuid'] ?? ''))] = $round;
		}

		$placed = [];
		foreach ($applications as $application) {
			if (in_array($application['lifecycle'] ?? null, self::PLACED, true) === true) {
				$key          = (string) ($application['admissionsRoundId'] ?? '');
				$placed[$key] = (($placed[$key] ?? 0) + 1);
			}
		}

		$rows = [];
		foreach ($applications as $application) {
			if (($application['lifecycle'] ?? null) !== self::PENDING) {
				continue;
			}

			$roundId  = (string) ($application['admissionsRoundId'] ?? '');
			$round    = ($roundsById[$roundId] ?? null);
			$capacity = ($round['capacity'] ?? null);
			$given    = (string) ($application['applicantGivenName'] ?? '');
			$family   = (string) ($application['applicantFamilyName'] ?? '');
			$id       = ($application['id'] ?? ($application['uuid'] ?? null));
			$name     = trim($given.' '.$family);
			if ($name === '') {
				$name = (string) $id;
			}

			$remaining = null;
			if ($capacity !== null) {
				$remaining = max(0, ((int) $capacity - ($placed[$roundId] ?? 0)));
			}

			$rows[] = [
				'id'          => $id,
				'applicant'   => $name,
				'roundKind'   => ($round['kind'] ?? null),
				'deadline'    => ($round['applicationDeadline'] ?? null),
				'capacity'    => $capacity,
				'remaining'   => $remaining,
				'submittedAt' => ($application['submittedAt'] ?? null),
			];
		}

		usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['submittedAt'], (string) $b['submittedAt']));

		return $rows;
	}//end join()

	/**
	 * Every object of a schema as an array.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read(string $schema): array {
		$rows = $this->objectService->findAll(config: ['filters' => ['register' => 'learniq', 'schema' => $schema], 'limit' => 1000]);
		$out  = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$out[] = $row;
			}
		}

		return $out;
	}//end read()
}//end class
