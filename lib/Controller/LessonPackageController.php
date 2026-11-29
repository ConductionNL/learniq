<?php

/**
 * Learniq Lesson Package Controller
 *
 * Serves one file of a SCORM lesson's unpacked package to the lesson player's
 * iframe: `GET /api/lessons/{lessonId}/package/{path}`. The lesson is read
 * with the caller's own rights first (a lesson they cannot open answers 404
 * and its existence is not disclosed); the path stays inside the package
 * folder. Relative links inside the SCO (images, scripts, other pages)
 * resolve against the same route.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\CoursePackage\ScormPackageFiles;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * The lesson player's package file route.
 *
 * @spec openspec/specs/course-management/spec.md#scenario-a-single-sco-scorm-12-package
 */
class LessonPackageController extends Controller {

	/**
	 * The content policy of a package file: SCORM content runs its own scripts
	 * and styles (often inline) from this origin, talks to the player's
	 * `window.API` on the parent, and is framed by the lesson player on this
	 * origin only. Nothing is loaded from another host.
	 */
	private const PACKAGE_POLICY = "default-src 'none'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
		. "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; "
		. "connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'";

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request       The request.
	 * @param IUserSession      $userSession   The signed-in caller.
	 * @param ObjectService     $objectService Reads the lesson with the caller's rights.
	 * @param ScormPackageFiles $packageFiles  Reads the package file.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectService $objectService,
		private readonly ScormPackageFiles $packageFiles,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * One file of the lesson's package. NoCSRFRequired: an iframe GET, read-only.
	 *
	 * @param string $lessonId The lesson.
	 * @param string $path     The file's path inside the package folder.
	 *
	 * @return DataDisplayResponse|JSONResponse
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-a-single-sco-scorm-12-package
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function file(string $lessonId, string $path): DataDisplayResponse|JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$lesson = $this->findLesson(lessonId: $lessonId);
		$file   = null;
		if ($lesson !== null) {
			$file = $this->packageFiles->read(lesson: $lesson, path: $path);
		}

		if ($file === null) {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$response = new DataDisplayResponse(data: $file['content'], statusCode: Http::STATUS_OK, headers: ['Content-Type' => $file['mimeType']]);
		// An explicit header: Nextcloud's merged policy (nonce + strict-dynamic)
		// would block the package's own scripts, and Response::getHeaders()
		// lets an explicit header win over the policy object.
		$response->addHeader('Content-Security-Policy', self::PACKAGE_POLICY);
		$response->addHeader('X-Content-Type-Options', 'nosniff');

		return $response;
	}//end file()

	/**
	 * The lesson as the caller may read it, or null.
	 *
	 * @param string $lessonId The lesson.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findLesson(string $lessonId): ?array {
		try {
			$lesson = $this->objectService->find(id: $lessonId, options: new ObjectFindOptions(register: 'learniq', schema: 'lesson'));
		} catch (Throwable $e) {
			return null;
		}

		if ($lesson === null) {
			return null;
		}

		return $lesson->jsonSerialize();
	}//end findLesson()
}//end class
