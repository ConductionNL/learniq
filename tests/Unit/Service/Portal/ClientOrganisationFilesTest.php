<?php

/**
 * Unit tests for ClientOrganisationFiles, which keeps a file on a company's row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\ClientOrganisationFiles;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for ClientOrganisationFiles.
 */
#[CoversClass(ClientOrganisationFiles::class)]
class ClientOrganisationFilesTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The file service.
	 *
	 * @var FileService&MockObject
	 */
	private FileService&MockObject $fileService;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh mocks for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(originalClassName: ObjectService::class);
		$this->fileService = $this->createMock(originalClassName: FileService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The files service under test.
	 *
	 * @return ClientOrganisationFiles
	 */
	private function files(): ClientOrganisationFiles {
		return new ClientOrganisationFiles(
			objectService: $this->objectService,
			fileService: $this->fileService,
			logger: $this->logger
		);
	}//end files()

	/**
	 * The company is looked up as a client-organisation in the learniq register, without RBAC,
	 * and the file lands on it under its name, unshared, with its tag.
	 *
	 * @return void
	 */
	public function testKeepSavesTheFileOnTheCompanyRow(): void {
		$company = new ObjectEntity();
		$this->objectService->expects($this->once())->method('find')->with(
			'org-1',
			$this->callback(callback: static fn (ObjectFindOptions $o): bool => $o->register === 'learniq' && $o->schema === 'client-organisation'),
			false,
			false
		)->willReturn($company);
		$this->fileService->expects($this->once())->method('saveFile')->with(
			$this->identicalTo(value: $company),
			$this->callback(callback: static fn (FileUpload $u): bool => $u->fileName === 'certificates.zip'
				&& $u->content === 'bytes'
				&& $u->share === false
				&& $u->tags === ['certificates'])
		)->willReturn($this->createMock(originalClassName: File::class));
		$this->logger->expects($this->never())->method('warning');

		$status = $this->files()->keep(organisationRef: 'org-1', fileName: 'certificates.zip', content: 'bytes', tag: 'certificates');

		$this->assertSame(expected: 201, actual: $status);
	}//end testKeepSavesTheFileOnTheCompanyRow()

	/**
	 * An unknown company gives 404 and no file is written.
	 *
	 * @return void
	 */
	public function testKeepIsNotFoundForAnUnknownCompany(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->fileService->expects($this->never())->method('saveFile');

		$this->assertSame(expected: 404, actual: $this->files()->keep(organisationRef: 'org-9', fileName: 'a.zip', content: 'x', tag: 't'));
	}//end testKeepIsNotFoundForAnUnknownCompany()

	/**
	 * A failing save gives 502 and logs the reason.
	 *
	 * @return void
	 */
	public function testKeepIsBadGatewayWhenTheSaveFails(): void {
		$this->objectService->method('find')->willReturn(new ObjectEntity());
		$this->fileService->method('saveFile')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			['reason' => 'disk full']
		);

		$this->assertSame(expected: 502, actual: $this->files()->keep(organisationRef: 'org-1', fileName: 'a.zip', content: 'x', tag: 't'));
	}//end testKeepIsBadGatewayWhenTheSaveFails()

	/**
	 * A failing lookup gives 502 too, and nothing is written.
	 *
	 * @return void
	 */
	public function testKeepIsBadGatewayWhenTheLookupFails(): void {
		$this->objectService->method('find')->willThrowException(new RuntimeException('database gone'));
		$this->fileService->expects($this->never())->method('saveFile');

		$this->assertSame(expected: 502, actual: $this->files()->keep(organisationRef: 'org-1', fileName: 'a.zip', content: 'x', tag: 't'));
	}//end testKeepIsBadGatewayWhenTheLookupFails()
}//end class
