<?php

/**
 * Learniq Portfolio Review Controller
 *
 * `GET /api/portfolios/{portfolioId}/review`: a portfolio with its entries, each
 * reference resolved to a label, for the review page. It reads with the
 * caller's own rights, so the owner, the teacher and whoever the portfolio is
 * shared with see it, and nobody else does.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\PortfolioReviewServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the review of a portfolio.
 *
 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
 */
class PortfolioReviewController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request     The request.
	 * @param IUserSession                    $userSession The caller.
	 * @param PortfolioReviewServiceInterface $reader      Reads the portfolio and its entries.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly PortfolioReviewServiceInterface $reader,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * A portfolio with its entries, each reference resolved to a label.
	 *
	 * @param string $portfolioId The portfolio.
	 *
	 * @return JSONResponse 200 with the portfolio, `canGrade` and `entries`; 401 without a user;
	 *                      404 for a portfolio that does not exist or that the caller may not read.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function review(string $portfolioId): JSONResponse {
		if ($this->userSession->isLoggedIn() === false) {
			return new JSONResponse(data: ['error' => 'Sign in to review a portfolio'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$answer = $this->reader->read(portfolioId: $portfolioId);
		if ($answer === null) {
			return new JSONResponse(data: ['error' => 'Portfolio not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $answer);
	}//end review()
}//end class
