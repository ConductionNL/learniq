<?php

/**
 * Learniq Portal Application Controller
 *
 * Receives an applicant's application from the school portal: portaliq
 * forwards the `submitApplication` action here with its signed
 * X-Portal-Subject assertion after a DigiD sign-in.
 *
 * Legitimate PHP per ADR-031: an external-system contract (the portaliq
 * endpoint-forward) that must bypass the Nextcloud session via #[PublicPage].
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Service\Portal\PortalApplicationSubmission;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Receives an applicant's application to an open admissions round.
 *
 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */
class PortalApplicationController extends Controller {

	use PortalFormFields;

	/**
	 * The brute-force bucket for rejected assertions, shared with the other
	 * portal receivers.
	 */
	private const THROTTLE_ACTION = 'learniq_portal_assertion';

	/**
	 * The audiences that may apply: the guardian who applies for a child.
	 */
	public const AUDIENCES = ['parent'];

	/**
	 * The fields the form may send, as the action whitelists them; read by PortalFormFields::body().
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = [
		'admissionsRoundId',
		'applicantGivenName',
		'applicantFamilyName',
		'applicantBirthDate',
		'priorSchool',
		'guardianGivenName',
		'guardianFamilyName',
		'guardianEmail',
		'guardianPhone',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request      The request.
	 * @param PortalAssertionVerifierInterface $verifier     Verifies X-Portal-Subject.
	 * @param PortalApplicationSubmission      $applications Stores and submits the application.
	 * @param LoggerInterface                  $logger       PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalApplicationSubmission $applications,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Store and submit the applicant's application.
	 *
	 * The applicant is the subject portaliq signed (`sub`), never a value the
	 * form sent; the round must be open and belong to the portal's own
	 * organisation (`organisation`).
	 *
	 * @return JSONResponse 201 `{applicationId, state}`, or 401 / 403 / 404 / 409 / 422 / 502.
	 *
	 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function submit(): JSONResponse {
		$claims = $this->verifier->verify(jwt: (string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			return $this->unauthorized();
		}

		$subjectRef = trim((string)($claims['sub'] ?? ''));
		if (in_array(($claims['audience'] ?? ''), self::AUDIENCES, true) === false || $subjectRef === '') {
			return new JSONResponse(data: ['error' => 'forbidden'], statusCode: Http::STATUS_FORBIDDEN);
		}

		try {
			$outcome = $this->applications->submit(
				claims: ['sub' => $subjectRef] + $claims,
				body: $this->body()
			);
		} catch (Throwable $exception) {
			// Never leak internals from a public route (ADR-005).
			$this->logger->error(
				'[PortalApplicationController] A portal application failed: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return new JSONResponse(data: ['error' => 'downstream_error'], statusCode: Http::STATUS_BAD_GATEWAY);
		}

		return new JSONResponse(data: $outcome->body, statusCode: $outcome->status);
	}//end submit()

	/**
	 * A 401 for a missing or invalid assertion, counted by the throttle.
	 *
	 * @return JSONResponse
	 */
	private function unauthorized(): JSONResponse {
		$response = new JSONResponse(data: ['error' => 'unauthorized'], statusCode: Http::STATUS_UNAUTHORIZED);
		$response->throttle(['action' => self::THROTTLE_ACTION]);

		return $response;
	}//end unauthorized()
}//end class
