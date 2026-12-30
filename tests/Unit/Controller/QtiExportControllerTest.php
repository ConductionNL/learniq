<?php

/**
 * Learniq QTI export controller test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/specs/assessment/spec.md#scenario-a-coordinator-exports-an-item-bank-as-qti
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\QtiExportController;
use OCA\Learniq\Kernel\Contracts\QtiExportServiceInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the export endpoint answers: a ZIP download for a bank that exists, a refusal otherwise.
 */
#[CoversClass(QtiExportController::class)]
class QtiExportControllerTest extends TestCase {

	/**
	 * A controller whose service is the given one and whose caller is signed in or not.
	 *
	 * @param QtiExportServiceInterface $service  The export service.
	 * @param boolean                   $signedIn Whether a user is signed in.
	 *
	 * @return QtiExportController
	 */
	private function controller(QtiExportServiceInterface $service, bool $signedIn = true): QtiExportController {
		$session = $this->createStub(type: IUserSession::class);
		$user    = null;
		if ($signedIn === true) {
			$user = $this->createStub(type: IUser::class);
		}

		$session->method(constraint: 'getUser')->willReturn(value: $user);

		return new QtiExportController(
			request: $this->createStub(type: IRequest::class),
			qtiExportService: $service,
			userSession: $session,
			actionAuth: $this->createStub(type: ActionAuthService::class)
		);
	}//end controller()

	/**
	 * A bank with items downloads as a ZIP package of the service's bytes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-coordinator-exports-an-item-bank-as-qti
	 */
	public function testAnItemBankDownloadsAsAZipPackage(): void {
		$service = $this->createMock(type: QtiExportServiceInterface::class);
		$service->expects(matcher: $this->once())->method(constraint: 'export')->with(itemBankId: 'bank-1')->willReturn(value: 'ZIPBYTES');

		$response = $this->controller(service: $service)->export(itemBankId: 'bank-1');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: 'ZIPBYTES', actual: $response->render());
	}//end testAnItemBankDownloadsAsAZipPackage()

	/**
	 * No download starts for a caller who is not signed in, without an id, or for a bank that is not there.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-coordinator-exports-an-item-bank-as-qti
	 */
	public function testNoDownloadStartsWithoutAUserAnIdOrABank(): void {
		$never = $this->createMock(type: QtiExportServiceInterface::class);
		$never->expects(matcher: $this->never())->method(constraint: 'export');

		$anonymous = $this->controller(service: $never, signedIn: false)->export(itemBankId: 'bank-1');
		$this->assertInstanceOf(expected: JSONResponse::class, actual: $anonymous);
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $anonymous->getStatus());

		$noId = $this->controller(service: $never)->export(itemBankId: '');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $noId->getStatus());

		$missing = $this->createStub(type: QtiExportServiceInterface::class);
		$missing->method(constraint: 'export')->willThrowException(exception: new DoesNotExistException(msg: 'gone'));
		$notFound = $this->controller(service: $missing)->export(itemBankId: 'bank-9');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $notFound->getStatus());
	}//end testNoDownloadStartsWithoutAUserAnIdOrABank()
}//end class
