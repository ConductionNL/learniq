<?php

/**
 * Learniq Timetable Import Controller
 *
 * `POST /api/timetable/imports`: asks integriq to deliver a rostering system's
 * timetable into planninq (decision D10), then scans the delivered lessons for
 * conflicts. Before data-exchange-to-integriq this ran when a timetable-import
 * DataExchangeJob moved to running; that schema is gone, so the request is
 * made here directly.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/timetable-source/spec.md#requirement-a-timetable-import-job-delivers-into-planninq-when-planninq-is-the-source-req-003
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\PlanninqTimetableImportInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCA\Learniq\Service\CallerActions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use RuntimeException;

/**
 * One timetable delivery into planninq, requested by an administrator.
 *
 * @spec openspec/specs/timetable-source/spec.md#requirement-a-timetable-import-job-delivers-into-planninq-when-planninq-is-the-source-req-003
 */
class TimetableImportController extends Controller {

	/**
	 * The scope keys a request may carry, as PlanninqTimetableImport reads them.
	 *
	 * @var array<int, string>
	 */
	private const SCOPE_KEYS = ['rosterSource', 'groupMap', 'teacherMap', 'from', 'to'];

	/**
	 * Current user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * ADR-023 action matrix.
	 *
	 * @var ActionAuthService
	 */
	private readonly ActionAuthService $actionAuth;

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request       HTTP request.
	 * @param CallerActions $caller The user session and the ADR-023 action matrix.
	 * @param PlanninqTimetableImportInterface $planninq      Delivers through integriq into planninq.
	 * @param ISecureRandom           $secureRandom  Correlation id for the delivery.
	 */
	public function __construct(
		IRequest $request,
		CallerActions $caller,
		private readonly PlanninqTimetableImportInterface $planninq,
		private readonly ISecureRandom $secureRandom,
	) {
		$this->userSession = $caller->userSession;
		$this->actionAuth = $caller->actionAuth;
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Whether the caller may ask for a timetable import, and whether planninq
	 * takes one, so the timetable page shows its import button only to someone
	 * the endpoint would admit.
	 *
	 * @return JSONResponse `{canImport, planninq}`; 401 without a session.
	 *
	 * @spec openspec/specs/timetabling/spec.md#requirement-the-timetable-page-offers-the-import-to-whoever-may-request-an-exchange
	 */
	#[NoAdminRequired]
	public function access(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			data: [
				'canImport' => $this->actionAuth->can(user: $user, action: 'exchange.request'),
				'planninq'  => $this->planninq->applies(),
			]
		);
	}//end access()

	/**
	 * Deliver one timetable into planninq.
	 *
	 * @return JSONResponse `{correlationId, state, result}` (201), or 401/403/409.
	 *
	 * @spec openspec/specs/timetable-source/spec.md#requirement-a-timetable-import-job-delivers-into-planninq-when-planninq-is-the-source-req-003
	 * @spec openspec/specs/timetable-source/spec.md#requirement-conflict-detection-runs-on-the-adapters-lessons-req-004
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->actionAuth->requireAction(user: $user, action: 'exchange.request');
		} catch (OCSForbiddenException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($this->planninq->applies() === false) {
			return new JSONResponse(
				data: ['code' => 'planninq-required', 'reason' => 'Planninq owns the timetable; install planninq to import one.'],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		return $this->deliver();
	}//end create()

	/**
	 * Hand a new import job to planninq and scan the result for conflicts.
	 *
	 * @return JSONResponse 201 with the job's state, or 409 when planninq refuses it.
	 *
	 * @spec openspec/specs/timetable-source/spec.md#requirement-conflict-detection-runs-on-the-adapters-lessons-req-004
	 */
	private function deliver(): JSONResponse {
		$job = ['id' => $this->secureRandom->generate(32, ISecureRandom::CHAR_ALPHANUMERIC), 'scope' => $this->scopeFromRequest(), 'tenant_id' => ''];

		try {
			$outcome = $this->planninq->deliver(job: $job, profile: null);
		} catch (RuntimeException $exception) {
			return new JSONResponse(
				data: ['code' => 'delivery-refused', 'reason' => $exception->getMessage()],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		if ($outcome['state'] !== 'fail') {
			$this->planninq->scanConflicts(job: $job);
		}

		return new JSONResponse(
			data: ['correlationId' => $job['id'], 'state' => $outcome['state'], 'result' => ($outcome['fields']['result'] ?? null)],
			statusCode: Http::STATUS_CREATED
		);
	}//end deliver()

	/**
	 * The import scope the caller sent: every scope key with a non-empty value.
	 *
	 * @return array<string, mixed>
	 */
	private function scopeFromRequest(): array {
		$scope = [];
		foreach (self::SCOPE_KEYS as $key) {
			$value = $this->request->getParam($key);
			if ($value !== null && $value !== '') {
				$scope[$key] = $value;
			}
		}

		return $scope;
	}//end scopeFromRequest()
}//end class
