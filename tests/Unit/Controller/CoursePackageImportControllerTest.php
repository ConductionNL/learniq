<?php

/**
 * Tests for CoursePackageImportController.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CoursePackageImportController;
use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\CoursePackageImportServiceInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCA\Learniq\Service\CallerActions;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CoursePackageImportController.
 */
#[CoversClass(\OCA\Learniq\Controller\CoursePackageImportController::class)]
class CoursePackageImportControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private IUserSession&MockObject $session;

	private ActionAuthService&MockObject $auth;

	private CoursePackageImportServiceInterface&MockObject $service;

	private CallerTenantResolverInterface&MockObject $tenants;

	private CoursePackageImportController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->auth = $this->createMock(ActionAuthService::class);
		$this->service = $this->createMock(CoursePackageImportServiceInterface::class);
		$this->tenants = $this->createMock(CallerTenantResolverInterface::class);
		$this->controller = new CoursePackageImportController(
			$this->request,
			$this->service,
			new CallerActions($this->session, $this->auth),
			$this->tenants,
		);
	}//end setUp()

	/**
	 * Without a session the caller is refused with 401 and nothing is imported.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsUnauthorised(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects(self::never())->method('import');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller->import()->getStatus());
	}//end testAnonymousCallerIsUnauthorised()

	/**
	 * The course-package.import action is checked for the signed-in caller.
	 *
	 * @return void
	 */
	public function testActionIsCheckedForTheCaller(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->auth->expects(self::once())->method('requireAction')->with($user, 'course-package.import');

		$this->controller->import();
	}//end testActionIsCheckedForTheCaller()

	/**
	 * A request without a file is a 400 and nothing is imported.
	 *
	 * @return void
	 */
	public function testMissingUploadIsBadRequest(): void {
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(null);
		$this->service->expects(self::never())->method('import');

		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller->import()->getStatus());
	}//end testMissingUploadIsBadRequest()

	/**
	 * An upload PHP reported an error for is a 400 naming the code.
	 *
	 * @return void
	 */
	public function testUploadErrorIsBadRequest(): void {
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/x', 'error' => UPLOAD_ERR_PARTIAL]);

		$response = $this->controller->import();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'File upload error code ' . UPLOAD_ERR_PARTIAL], $response->getData());
	}//end testUploadErrorIsBadRequest()

	/**
	 * A valid upload is imported with its file name, the user and the caller's tenant; the report is returned.
	 *
	 * @return void
	 */
	public function testImportReturnsTheReport(): void {
		$path = $this->packageFile();
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => $path, 'name' => 'course.imscc', 'error' => UPLOAD_ERR_OK]);
		$this->service->expects(self::once())
			->method('import')
			->with($path, 'course.imscc', 'teacher', 'tenant-7')
			->willReturn(['courses' => 1, 'lessons' => 4]);

		$response = $this->controller->import();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['courses' => 1, 'lessons' => 4], $response->getData());
		unlink($path);
	}//end testImportReturnsTheReport()

	/**
	 * An upload without a file name is imported as "package".
	 *
	 * @return void
	 */
	public function testMissingFileNameDefaultsToPackage(): void {
		$path = $this->packageFile();
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => $path, 'error' => UPLOAD_ERR_OK]);
		$this->service->expects(self::once())
			->method('import')
			->with($path, 'package', 'teacher', 'tenant-7')
			->willReturn([]);

		self::assertSame(Http::STATUS_OK, $this->controller->import()->getStatus());
		unlink($path);
	}//end testMissingFileNameDefaultsToPackage()

	/**
	 * A failing import is a 500 that names the failure.
	 *
	 * @return void
	 */
	public function testFailingImportIsServerError(): void {
		$path = $this->packageFile();
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => $path, 'name' => 'c.zip', 'error' => UPLOAD_ERR_OK]);
		$this->service->method('import')->willThrowException(new \RuntimeException('corrupt zip'));

		$response = $this->controller->import();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Import failed: corrupt zip'], $response->getData());
		unlink($path);
	}//end testFailingImportIsServerError()

	/**
	 * Sign the teacher in and resolve their tenant.
	 *
	 * @return void
	 */
	private function signedIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('teacher');
		$this->session->method('getUser')->willReturn($user);
		$this->tenants->method('resolve')->with($user)->willReturn('tenant-7');
	}//end signedIn()

	/**
	 * A temporary file standing in for the uploaded package.
	 *
	 * @return string
	 */
	private function packageFile(): string {
		$path = tempnam(sys_get_temp_dir(), 'cp');
		self::assertIsString($path);

		return $path;
	}//end packageFile()
}//end class
