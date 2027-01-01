<?php

/**
 * Learniq Accessibility Statement Controller
 *
 * The signed-in side of the accessibility statement: the same public evidence
 * table the anonymous export serves, plus whether the reader may record a
 * criterion result. The flag is copied onto every criterion row, because a
 * manifest row action can only be shown or hidden by a field of its own row.
 * The public evidence endpoint stays free of anything about the reader.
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
use OCA\Learniq\Kernel\Contracts\ConformanceEvidenceInterface;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The accessibility statement page's read, with the reader's record right.
 *
 * @psalm-api
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
 */
class AccessibilityStatementController extends Controller {

	/**
	 * The primary roles that may record a criterion result: the same gate as the
	 * Accessibility limitations menu entry. OpenRegister's RBAC on
	 * accessibility-criterion-result still decides every write.
	 *
	 * @var list<string>
	 */
	private const RECORDER_ROLES = ['compliance-officer', 'admin'];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param IUserSession $userSession The current user session.
	 * @param ConformanceEvidenceInterface $evidence Builds the public conformance table.
	 * @param DashboardRoleServiceInterface $roles The caller's primary role.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ConformanceEvidenceInterface $evidence,
		private readonly DashboardRoleServiceInterface $roles,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The published statement's evidence, with `may.record` and each criterion's `mayRecord`.
	 *
	 * @return JSONResponse The evidence table (an empty one when nothing is published), or an error with 401 or 503.
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$published = $this->evidence->publishedStatement(statementId: null);
			// No published statement is a page state, not an error: the page still
			// shows its empty statement and the "Report an accessibility problem" entry.
			$table = ['statement' => null, 'summary' => null, 'criteria' => [], 'limitations' => []];
			if ($published !== null) {
				$table = $this->evidence->forStatement(statement: $published);
			}
		} catch (Throwable $failure) {
			$this->logger->warning(
				'AccessibilityStatementController: the statement could not be read: ' . $failure->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			return new JSONResponse(data: ['error' => 'The statement could not be read.'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$mayRecord = in_array($this->roles->resolvePrimaryRole($user), self::RECORDER_ROLES, true);

		$criteria = [];
		foreach (($table['criteria'] ?? []) as $row) {
			$criteria[] = array_merge($row, ['mayRecord' => $mayRecord]);
		}

		$table['criteria'] = $criteria;
		$table['may']      = ['record' => $mayRecord];

		return new JSONResponse(data: $table);
	}//end show()
}//end class
