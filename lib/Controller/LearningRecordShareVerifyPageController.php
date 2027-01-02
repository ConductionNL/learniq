<?php

/**
 * Learniq Learning Record Share Verify Page Controller
 *
 * The public page a person sees when they open a shared learning record's
 * verification link in a browser. The page reads nothing itself: it asks
 * GET /api/learning-record-shares/{id}/verify, so the lookup, the rate limit
 * and the guess throttle stay in one place.
 *
 * Legitimate PHP per ADR-031: a public page outside the app shell, so it loads
 * without a session, as CredentialVerifyPageController does for a certificate.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;

/**
 * Renders the public page of a shared learning record's verification link.
 *
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-a-public-verification-page-resolves-an-active-unexpired-share-and-denies-otherwise
 */
class LearningRecordShareVerifyPageController extends Controller {

	/**
	 * The template under templates/.
	 *
	 * @var string
	 */
	public const TEMPLATE = 'index';

	/**
	 * Constructor.
	 *
	 * @param IRequest      $request      The HTTP request.
	 * @param IInitialState $initialState Hands the share id to the page script.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IInitialState $initialState,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The public page for one share's verification link.
	 *
	 * Hands the page script the id and nothing from the share: an unknown id gets the
	 * same page, which then shows why the share cannot be verified.
	 *
	 * @param string $shareId LearningRecordShare UUID.
	 *
	 * @return TemplateResponse The app's template in Nextcloud's public layout.
	 *
	 * @spec openspec/specs/portable-learning-record/spec.md#requirement-a-public-verification-page-resolves-an-active-unexpired-share-and-denies-otherwise
	 */
	#[PublicPage]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[NoCSRFRequired]
	public function open(string $shareId): TemplateResponse {
		$this->initialState->provideInitialState(key: 'share-verify-id', data: $shareId);

		return new TemplateResponse(
			appName: AppIdentity::APP_ID,
			templateName: self::TEMPLATE,
			params: [],
			renderAs: TemplateResponse::RENDER_AS_PUBLIC,
		);
	}//end open()
}//end class
