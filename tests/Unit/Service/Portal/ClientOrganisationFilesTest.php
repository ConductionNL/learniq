<?php

/**
 * ClientOrganisationFiles unit tests: a file is kept on a client company.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\ClientOrganisationFiles;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The answer is the status the portal reports: created, not found or bad gateway.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
 */
#[CoversClass(ClientOrganisationFiles::class)]
class ClientOrganisationFilesTest extends TestCase {

	private ObjectService&MockObject $objects;

	private FileService&MockObject $files;

	private LoggerInterface&MockObject $logger;

	private ClientOrganisationFiles $service;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->files   = $this->createMock(FileService::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->service = new ClientOrganisationFiles($this->objects, $this->files, $this->logger);
	}//end setUp()

	public function testFileIsKeptOnTheCompanyAndAnswersCreated(): void {
		$company = OrEntityFactory::make(['name' => 'Acme'], 'client-organisation', 'learniq', 'org-1');
		$this->objects->expects($this->once())->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options) use ($company) {
				$this->assertSame('org-1', $id);
				$this->assertSame('learniq', $options->register);
				$this->assertSame('client-organisation', $options->schema);
				return $company;
			}
		);
		$this->files->expects($this->once())->method('saveFile')->willReturnCallback(
			function ($objectEntity, FileUpload $upload) use ($company) {
				$this->assertSame($company, $objectEntity);
				$this->assertSame('contract.pdf', $upload->fileName);
				$this->assertSame('bytes', $upload->content);
				$this->assertFalse($upload->share);
				$this->assertSame(['signed'], $upload->tags);
				return $this->createMock(File::class);
			}
		);

		$this->assertSame(Http::STATUS_CREATED, $this->service->keep('org-1', 'contract.pdf', 'bytes', 'signed'));
	}//end testFileIsKeptOnTheCompanyAndAnswersCreated()

	public function testUnknownCompanyAnswersNotFoundAndSavesNothing(): void {
		$this->objects->method('find')->willReturn(null);
		$this->files->expects($this->never())->method('saveFile');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->service->keep('gone', 'a.pdf', 'x', 't'));
	}//end testUnknownCompanyAnswersNotFoundAndSavesNothing()

	public function testFailureIsLoggedAndAnswersBadGateway(): void {
		$this->objects->method('find')->willReturn(OrEntityFactory::make([], 'client-organisation'));
		$this->files->method('saveFile')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->anything(), ['reason' => 'disk full']);

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $this->service->keep('org-1', 'a.pdf', 'x', 't'));
	}//end testFailureIsLoggedAndAnswersBadGateway()
}//end class
