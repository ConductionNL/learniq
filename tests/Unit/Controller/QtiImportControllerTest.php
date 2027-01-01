<?php

/**
 * Tests for QtiImportController.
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

use OCA\Learniq\Controller\QtiImportController;
use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\QtiImportServiceInterface;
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
 * Tests for QtiImportController.
 */
#[CoversClass(\OCA\Learniq\Controller\QtiImportController::class)]
class QtiImportControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private IUserSession&MockObject $session;

	private ActionAuthService&MockObject $auth;

	private QtiImportServiceInterface&MockObject $service;

	private CallerTenantResolverInterface&MockObject $tenants;

	private QtiImportController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->auth = $this->createMock(ActionAuthService::class);
		$this->service = $this->createMock(QtiImportServiceInterface::class);
		$this->tenants = $this->createMock(CallerTenantResolverInterface::class);
		$this->controller = new QtiImportController(
			$this->request,
			$this->service,
			new CallerActions($this->session, $this->auth),
			$this->tenants,
		);
	}//end setUp()

	/**
	 * A caller without a session is refused with 401 before anything is imported.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsUnauthorised(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects(self::never())->method('import');

		$response = $this->controller->import(itemBankId: 'bank-1');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testAnonymousCallerIsUnauthorised()

	/**
	 * The qti.import action is checked for the signed-in caller.
	 *
	 * @return void
	 */
	public function testActionIsCheckedForTheCaller(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->auth->expects(self::once())->method('requireAction')->with($user, 'qti.import');

		$this->controller->import(itemBankId: '');
	}//end testActionIsCheckedForTheCaller()

	/**
	 * A missing itemBankId is a 400 and nothing is imported.
	 *
	 * @return void
	 */
	public function testMissingItemBankIdIsBadRequest(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->service->expects(self::never())->method('import');

		$response = $this->controller->import(itemBankId: '');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'itemBankId is required'], $response->getData());
	}//end testMissingItemBankIdIsBadRequest()

	/**
	 * A request without a file is a 400 and nothing is imported.
	 *
	 * @return void
	 */
	public function testMissingUploadIsBadRequest(): void {
		$this->signedIn();
		$this->request->method('getUploadedFile')->with('file')->willReturn(null);
		$this->service->expects(self::never())->method('import');

		$response = $this->controller->import(itemBankId: 'bank-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testMissingUploadIsBadRequest()

	/**
	 * A valid upload is imported for the caller's tenant and the created ids are returned.
	 *
	 * @return void
	 */
	public function testImportReturnsTheCreatedItems(): void {
		$path = $this->packageFile();
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => $path, 'error' => UPLOAD_ERR_OK]);
		$this->service->expects(self::once())
			->method('import')
			->with($path, 'bank-1', 'tenant-7')
			->willReturn(['item-a', 'item-b']);

		$response = $this->controller->import(itemBankId: 'bank-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['itemCount' => 2, 'itemIds' => ['item-a', 'item-b']], $response->getData());
		unlink($path);
	}//end testImportReturnsTheCreatedItems()

	/**
	 * A package the importer refuses is a 422 carrying its message.
	 *
	 * @return void
	 */
	public function testRefusedPackageIsUnprocessable(): void {
		$path = $this->packageFile();
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => $path, 'error' => UPLOAD_ERR_OK]);
		$this->service->method('import')->willThrowException(new \RuntimeException('Not a QTI package'));

		$response = $this->controller->import(itemBankId: 'bank-1');

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertSame(['error' => 'Not a QTI package'], $response->getData());
		unlink($path);
	}//end testRefusedPackageIsUnprocessable()

	/**
	 * Any other failure is a 500 that names the failure.
	 *
	 * @return void
	 */
	public function testUnexpectedFailureIsServerError(): void {
		$path = $this->packageFile();
		$this->signedIn();
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => $path, 'error' => UPLOAD_ERR_OK]);
		$this->service->method('import')->willThrowException(new \LogicException('disk gone'));

		$response = $this->controller->import(itemBankId: 'bank-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Import failed: disk gone'], $response->getData());
		unlink($path);
	}//end testUnexpectedFailureIsServerError()

	/**
	 * Sign a user in and resolve their tenant.
	 *
	 * @return void
	 */
	private function signedIn(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->tenants->method('resolve')->with($user)->willReturn('tenant-7');
	}//end signedIn()

	/**
	 * A temporary file standing in for the uploaded package.
	 *
	 * @return string
	 */
	private function packageFile(): string {
		$path = tempnam(sys_get_temp_dir(), 'qti');
		self::assertIsString($path);

		return $path;
	}//end packageFile()
}//end class
