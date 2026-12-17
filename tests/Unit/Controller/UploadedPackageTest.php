<?php

/**
 * The uploaded package is checked before an import and an import failure answers 500.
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
 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-courselessonmaterial-hierarchy
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\UploadedPackage;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * UploadedPackage refuses a missing, failed or vanished upload and passes a good one through.
 */
#[CoversClass(UploadedPackage::class)]
class UploadedPackageTest extends TestCase {

	/**
	 * Run fromRequest with the given `file` field.
	 *
	 * @param mixed $field What the request returns for `file`.
	 *
	 * @return array<string,mixed>|JSONResponse The result.
	 */
	private function fromField(mixed $field): array|JSONResponse {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn($field);

		return (new UploadedPackage())->fromRequest(request: $request);
	}//end fromField()

	/**
	 * No file field gives 400.
	 *
	 * @return void
	 */
	public function testMissingFileIsBadRequest(): void {
		$result = $this->fromField(field: null);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		$this->assertStringContainsString('No file uploaded', $result->getData()['error']);
	}//end testMissingFileIsBadRequest()

	/**
	 * An upload error code gives 400 naming the code.
	 *
	 * @return void
	 */
	public function testUploadErrorIsBadRequestWithCode(): void {
		$result = $this->fromField(field: ['tmp_name' => '/x', 'error' => UPLOAD_ERR_PARTIAL]);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		$this->assertSame('File upload error code ' . UPLOAD_ERR_PARTIAL, $result->getData()['error']);
	}//end testUploadErrorIsBadRequestWithCode()

	/**
	 * A temp file that is gone gives 500.
	 *
	 * @return void
	 */
	public function testVanishedTempFileIsServerError(): void {
		$result = $this->fromField(field: ['tmp_name' => '/nonexistent/learniq-upload', 'error' => UPLOAD_ERR_OK]);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $result->getStatus());
		$this->assertSame('Uploaded file not found on server.', $result->getData()['error']);
	}//end testVanishedTempFileIsServerError()

	/**
	 * A good upload is returned unchanged.
	 *
	 * @return void
	 */
	public function testGoodUploadPassesThrough(): void {
		$field = ['tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'name' => 'c.imscc'];

		$this->assertSame($field, $this->fromField(field: $field));
	}//end testGoodUploadPassesThrough()

	/**
	 * An import failure answers 500 with the message.
	 *
	 * @return void
	 */
	public function testImportFailedIsServerErrorWithMessage(): void {
		$result = (new UploadedPackage())->importFailed(exception: new RuntimeException('bad zip'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $result->getStatus());
		$this->assertSame(['error' => 'Import failed: bad zip'], $result->getData());
	}//end testImportFailedIsServerErrorWithMessage()
}//end class
