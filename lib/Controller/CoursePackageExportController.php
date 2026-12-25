<?php

/**
 * Learniq Course Package Export Controller
 *
 * Thin HTTP endpoint that streams a Course export (Common Cartridge 1.3 or
 * scholiq-native JSON). Mirrors `AuditPackExportController`'s in-memory-ZIP
 * streaming pattern. All heavy lifting is delegated to
 * CoursePackageExportService — this controller is intentionally thin per
 * ADR-022.
 *
 * Legitimate PHP per ADR-031 §"Document/ZIP generation": streaming a
 * ZIP/JSON download cannot be expressed declaratively.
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
 * @spec openspec/specs/course-management/spec.md#requirement-export-a-full-course-as-common-cartridge-and-scholiq-native-json-with-resolved-file-attachments
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\CoursePackageExportServiceInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Handles Course export as Common Cartridge or scholiq-native JSON.
 *
 * Single endpoint: GET /api/course-management/course-package-export?courseId=...&format=...
 */
class CoursePackageExportController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param CoursePackageExportServiceInterface $exportService Course-package export service.
	 * @param IUserSession $userSession Nextcloud user session.
	 * @param ActionAuthService $actionAuth ADR-023 action authorization service.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly CoursePackageExportServiceInterface $exportService,
		private readonly IUserSession $userSession,
		private readonly ActionAuthService $actionAuth,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Export a Course as Common Cartridge or scholiq-native JSON.
	 *
	 * @param string $courseId UUID of the Course to export.
	 * @param string $format `common-cartridge` or `scholiq-json`.
	 *
	 * @return DataDownloadResponse|JSONResponse The download, or a JSON error.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-export-a-full-course-as-common-cartridge-and-scholiq-native-json-with-resolved-file-attachments
	 */
	#[NoAdminRequired]
	public function export(string $courseId = '', string $format = ''): DataDownloadResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$this->actionAuth->requireAction(user: $user, action: 'course-package.export');

		$refusal = self::requestRefusal(courseId: $courseId, format: $format);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$download = $this->buildDownload(format: $format, courseId: $courseId, exportingUser: $user->getUID());
		} catch (\RuntimeException $e) {
			return new JSONResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		} catch (\Throwable $e) {
			return new JSONResponse(
				data: ['error' => 'Export failed: ' . $e->getMessage()],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try

		return new DataDownloadResponse(
			data: $download['content'],
			filename: $download['filename'],
			contentType: $download['contentType']
		);
	}//end export()

	/**
	 * Why the request is refused before any read: no course, or an unknown format.
	 *
	 * @param string $courseId The course to export.
	 * @param string $format   The requested format.
	 *
	 * @return JSONResponse|null 400, or null when the request may proceed.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-export-a-full-course-as-common-cartridge-and-scholiq-native-json-with-resolved-file-attachments
	 */
	private static function requestRefusal(string $courseId, string $format): ?JSONResponse {
		if ($courseId === '') {
			return new JSONResponse(data: ['error' => 'courseId is required'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if (in_array($format, ['common-cartridge', 'scholiq-json'], strict: true) === false) {
			return new JSONResponse(
				data: ['error' => "format must be 'common-cartridge' or 'scholiq-json'"],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end requestRefusal()

	/**
	 * Build the download payload for the requested export format.
	 *
	 * @param string $format `common-cartridge` or `scholiq-json` (already validated).
	 * @param string $courseId UUID of the Course to export.
	 * @param string $exportingUser NC user id of the caller.
	 *
	 * @return array{content: string, filename: string, contentType: string} The download payload.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-export-a-full-course-as-common-cartridge-and-scholiq-native-json-with-resolved-file-attachments
	 */
	private function buildDownload(string $format, string $courseId, string $exportingUser): array {
		if ($format === 'common-cartridge') {
			return [
				'content' => $this->exportService->exportCommonCartridge(courseId: $courseId, exportingUser: $exportingUser),
				'filename' => 'course-' . $courseId . '_common-cartridge.zip',
				'contentType' => 'application/zip',
			];
		}

		return [
			'content' => $this->exportService->exportScholiqJson(courseId: $courseId, exportingUser: $exportingUser),
			'filename' => 'course-' . $courseId . '_scholiq.json',
			'contentType' => 'application/json',
		];
	}//end buildDownload()
}//end class
