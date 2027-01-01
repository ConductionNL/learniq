<?php

/**
 * Learniq Proctoring Review Queue Controller
 *
 * The read behind the proctoring review queue page: one row per open flag of
 * every ProctoringSession, with the session it belongs to, so a manifest index
 * page can list the flags staff still have to decide. A flag is open while its
 * reviewDecision is pending (or absent). Read-only: a decision is recorded on
 * the session itself, where ProctoringFlagReviewGuard stamps who decided and when
 * (EU AI Act Art. 14).
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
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
 * The open proctoring flags, one row each.
 *
 * @psalm-api
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
 */
class ProctoringReviewQueueController extends Controller {

	/**
	 * @var string
	 */
	private const REGISTER = 'learniq';

	/**
	 * @var string
	 */
	private const SESSION_SCHEMA = 'proctoring-session';

	/**
	 * The most sessions one read returns, as the old page read.
	 *
	 * @var integer
	 */
	private const READ_LIMIT = 100;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param IUserSession $userSession The current user session.
	 * @param ObjectService $objectService OpenRegister's object service, for the session read.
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
	 * The open flags, oldest first, as `{results, total}`.
	 *
	 * @return JSONResponse The rows, or an error with 401 or 500.
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$found = $this->objectService->findAll(
				['filters' => ['register' => self::REGISTER, 'schema' => self::SESSION_SCHEMA], 'limit' => self::READ_LIMIT]
			);
		} catch (Throwable $e) {
			$this->logger->warning('[ProctoringReviewQueueController] read failed: {message}', ['message' => $e->getMessage()]);
			return new JSONResponse(data: ['error' => 'The review queue could not be read'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$sessions = [];
		foreach ($found as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$sessions[] = $row;
			}
		}

		$results = self::openFlags(sessions: $sessions);
		return new JSONResponse(data: ['results' => $results, 'total' => count($results)]);
	}//end index()

	/**
	 * One row per open flag of the given sessions, oldest flag first.
	 *
	 * @param array<int, array<string, mixed>> $sessions The ProctoringSession objects.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
	 */
	public static function openFlags(array $sessions): array {
		$rows = [];
		foreach ($sessions as $session) {
			$sessionId = (string) ($session['id'] ?? ($session['uuid'] ?? ($session['@self']['id'] ?? '')));
			$flags     = $session['flags'] ?? [];
			if ($sessionId === '' || is_array($flags) === false) {
				continue;
			}

			foreach ($flags as $flag) {
				if (is_array($flag) === false || ($flag['reviewDecision'] ?? 'pending') !== 'pending') {
					continue;
				}

				$flagId = (string) ($flag['flagId'] ?? '');
				$rows[] = [
					'id'                 => $sessionId . ':' . $flagId,
					'sessionId'          => $sessionId,
					'flagId'             => $flagId,
					'learnerId'          => ($session['learnerId'] ?? null),
					'assessmentResultId' => ($session['assessmentResultId'] ?? null),
					'kind'               => ($flag['kind'] ?? null),
					'severity'           => ($flag['severity'] ?? null),
					'occurredAt'         => ($flag['occurredAt'] ?? null),
				];
			}
		}//end foreach

		usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['occurredAt'], (string) $b['occurredAt']));
		return $rows;
	}//end openFlags()
}//end class
