<?php

/**
 * Learniq Store Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The course store: find courses other schools share, install a copy, and
 * publish a course that passed the sharing gate.
 *
 *   - GET  /api/store/items                  search, through OpenRegister's store plane
 *   - POST /api/store/items/{slug}/install   resolve through the plane, import as a copy (course-store.install)
 *   - POST /api/store/publish                gate, record, publish through the plane
 *
 * ADR-080: discovery is OpenRegister's. This controller injects the engine's
 * GenericStoreService with learniq's CourseStoreDescriptor, so the SSRF guard,
 * the redirect refusal and the registry token stay in the engine. Install and
 * publish stay here (ADR-080 Decision 3): a course import remaps every
 * reference to new ids, and a publish runs learniq's sharing gate before it
 * hands the object to the plane's publish() (store-publish-through-plane). Because
 * learniq ships this class, OpenRegister's Bootstrap::aliasStoreController()
 * leaves learniq's store routes to it, the same seam openbuild uses.
 *
 * Free sharing only: no price, payment or order is involved anywhere here.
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
 * @spec openspec/specs/course-management/spec.md#requirement-the-store-page-lists-shared-courses-through-the-store-plane
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\CourseStoreDescriptorInterface;
use OCA\Learniq\Kernel\Contracts\CourseStoreInstallerInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublicationInterface;
use OCA\Learniq\Kernel\Contracts\StoreActionsInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Course store search, install and publish.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) One collaborator per store operation (plane, descriptor,
 *   installer, publication); grouping them would hide which path each action takes.
 */
class StoreController extends Controller implements StoreActionsInterface {

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request      HTTP request.
	 * @param GenericStoreService      $storeService OpenRegister's store plane client.
	 * @param CourseStoreDescriptorInterface    $descriptor   Learniq's store parameters.
	 * @param CourseStoreInstallerInterface     $installer    Imports a shared course as a copy.
	 * @param CourseStorePublicationInterface   $publication  The checks, the sharing gate and the publish.
	 * @param IUserSession             $userSession  Nextcloud user session.
	 * @param ActionAuthService        $actionAuth   ADR-023 action authorization.
	 * @param LoggerInterface          $logger       Server-side diagnostics only.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) See the class note.
	 */
	public function __construct(
		IRequest $request,
		private readonly GenericStoreService $storeService,
		private readonly CourseStoreDescriptorInterface $descriptor,
		private readonly CourseStoreInstallerInterface $installer,
		private readonly CourseStorePublicationInterface $publication,
		private readonly IUserSession $userSession,
		private readonly ActionAuthService $actionAuth,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Search shared courses.
	 *
	 * @return JSONResponse `{outcome, cards, kinds, builtIn}`; 401 without a session.
	 *
	 * @no-admin-idor-exempt Addresses no learniq object: the query goes to an EXTERNAL registry through
	 *   the store plane, so there is nothing of another tenant's to reach by guessing an identifier.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-the-store-page-lists-shared-courses-through-the-store-plane
	 */
	#[NoAdminRequired]
	public function search(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['outcome' => 'unauthenticated', 'cards' => []], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->storeService->search(
				descriptor: $this->descriptor->descriptor(),
				query: $this->stringParam(key: 'q'),
				kind: $this->stringParam(key: 'kind')
			);
		} catch (Throwable $e) {
			$this->logger->error(message: 'Learniq course store: search failed: ' . $e->getMessage());
			$result = ['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'cards' => []];
		}

		return new JSONResponse(
			data: [
				'outcome' => $result['outcome'],
				'cards'   => $result['cards'],
				'kinds'   => [CourseStoreDescriptorInterface::KIND],
				'builtIn' => [],
			]
		);

	}//end search()

	/**
	 * Install a shared course as an independent copy.
	 *
	 * @param string $slug The shared course's slug.
	 *
	 * @return JSONResponse The per-component report; 400 malformed slug; 401 no session; 404 unresolved; 422 import failed.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-installing-a-shared-course-creates-an-independent-copy-that-keeps-the-credit
	 */
	#[NoAdminRequired]
	public function install(string $slug): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['success' => false, 'message' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$this->actionAuth->requireAction(user: $user, action: self::ACTION_INSTALL);

		if ($this->descriptor->isCourseSlug(slug: $slug) === false) {
			return new JSONResponse(data: ['success' => false, 'message' => 'Malformed course slug.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return $this->installCourse(request: new CourseInstallRequest(slug: $slug, userId: $user->getUID()));

	}//end install()

	/**
	 * Resolve a shared course and install it, answering the installer's report.
	 *
	 * @param CourseInstallRequest $request The course's slug and the installing user.
	 *
	 * @return JSONResponse The report; 404 unresolved; 422 import failed; 500 install threw.
	 */
	private function installCourse(CourseInstallRequest $request): JSONResponse {
		$item = $this->resolvedItem(slug: $request->slug);
		if ($item === null) {
			return new JSONResponse(
				data: ['success' => false, 'message' => 'The shared course could not be found.'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		try {
			$report = $this->installer->install(item: $item, userId: $request->userId);
		} catch (Throwable $e) {
			return $this->installFailed(slug: $request->slug, exception: $e);
		}

		return $this->reportResponse(report: $report);
	}//end installCourse()

	/**
	 * The shared course with this slug, or null when it is not found or the
	 * store cannot be read (logged).
	 *
	 * @param string $slug The shared course's slug.
	 *
	 * @return mixed The store item, or null.
	 */
	private function resolvedItem(string $slug): mixed {
		try {
			return $this->storeService->resolve(descriptor: $this->descriptor->descriptor(), slug: $slug);
		} catch (Throwable $e) {
			$this->logger->error(message: 'Learniq course store: resolve failed for ' . $slug . ': ' . $e->getMessage());
			return null;
		}
	}//end resolvedItem()

	/**
	 * Log an install that threw and answer 500.
	 *
	 * @param string    $slug      The shared course's slug.
	 * @param Throwable $exception Why it failed.
	 *
	 * @return JSONResponse
	 */
	private function installFailed(string $slug, Throwable $exception): JSONResponse {
		$this->logger->error(message: 'Learniq course store: install failed for ' . $slug . ': ' . $exception->getMessage());
		return new JSONResponse(
			data: ['success' => false, 'message' => 'The shared course could not be installed.'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end installFailed()

	/**
	 * The installer's report: 200 when it succeeded, 422 otherwise.
	 *
	 * @param array<string,mixed> $report The installer's report.
	 *
	 * @return JSONResponse
	 */
	private function reportResponse(array $report): JSONResponse {
		$status = Http::STATUS_OK;
		if ($report['success'] !== true) {
			$status = Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		return new JSONResponse(data: $report, statusCode: $status);
	}//end reportResponse()

	/**
	 * Publish a course to the course store, behind the sharing gate.
	 *
	 * Reads the confirmations `noPupilData` and `rightsCleared` from the
	 * request body; anything but an explicit true counts as not confirmed.
	 *
	 * @param string $courseId UUID of the course.
	 *
	 * @return JSONResponse `{outcome, slug}`; 403 `forbidden`; 422 with `blockers`; 501 `publish_not_supported`;
	 *                      see CourseStorePublication::PUBLISH_STATUS for the rest.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-publishing-sends-a-gated-package-to-the-registry
	 * @spec openspec/specs/course-management/spec.md#requirement-the-plane-decides-who-may-publish-before-a-package-is-built
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 */
	#[NoAdminRequired]
	public function publish(string $courseId=''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$this->actionAuth->requireAction(user: $user, action: self::ACTION_PUBLISH);

		if ($courseId === '') {
			return new JSONResponse(data: ['error' => 'courseId is required'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$result = $this->publication->publish(
			user: $user,
			courseId: $courseId,
			noPupilData: $this->confirmed(key: 'noPupilData'),
			rightsCleared: $this->confirmed(key: 'rightsCleared')
		);

		$response = new JSONResponse(data: $result['body'], statusCode: $result['status']);
		// Deprecated: the course's declared `publish` action runs the same publication.
		$successor = '/index.php/apps/openregister/api/objects/learniq/course/' . rawurlencode($courseId) . '/actions/publish';
		$response->addHeader('Deprecation', '@1796428800');
		$response->addHeader('Link', '<' . $successor . '>; rel="successor-version"');

		return $response;

	}//end publish()

	/**
	 * A trimmed, non-empty string request parameter, or null.
	 *
	 * @param string $key The parameter.
	 *
	 * @return string|null
	 */
	private function stringParam(string $key): ?string {
		$value = $this->request->getParam($key);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);

	}//end stringParam()

	/**
	 * Whether the request confirms a statement: true, 'true', '1' or 1.
	 *
	 * @param string $key The request parameter.
	 *
	 * @return bool
	 */
	private function confirmed(string $key): bool {
		return filter_var($this->request->getParam($key, false), FILTER_VALIDATE_BOOLEAN) === true;

	}//end confirmed()
}//end class
