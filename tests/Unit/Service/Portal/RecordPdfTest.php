<?php

/**
 * Tests for RecordPdf.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PdfTarget;
use OCA\Learniq\Service\Portal\RecordPdf;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * One document is rendered by filinq and kept on its learniq record.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\RecordPdf::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\PdfTarget::class)]
#[UsesClass(\OCA\Learniq\Support\FleetAppId::class)]
class RecordPdfTest extends TestCase {

	/**
	 * A minimal PDF body.
	 */
	private const PDF = "%PDF-1.7\n%fake";

	/**
	 * The object store double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The file store double.
	 *
	 * @var FileService&MockObject
	 */
	private FileService&MockObject $files;

	/**
	 * The HTTP client double.
	 *
	 * @var IClient&MockObject
	 */
	private IClient&MockObject $client;

	/**
	 * The logger.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logger;

	/**
	 * The renderer over doubles, with the given render credential.
	 *
	 * @param string $token The configured render credential.
	 *
	 * @return RecordPdf
	 */
	private function recordPdf(string $token='secret'): RecordPdf {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->files   = $this->createMock(originalClassName: FileService::class);
		$this->client  = $this->createMock(originalClassName: IClient::class);
		$this->logger  = new CapturingLogger();

		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->method('newClient')->willReturn($this->client);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://school.example'.$url);

		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'filinq');

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ([$app, $key]) {
				['learniq', 'docudesk_api_token'] => $token,
				default => $default,
			}
		);

		return new RecordPdf(
			objectService: $this->objects,
			fileService: $this->files,
			clientService: $clients,
			urlGenerator: $urls,
			appManager: $apps,
			appConfig: $config,
			logger: $this->logger
		);
	}//end recordPdf()

	/**
	 * A response whose body is the given text.
	 *
	 * @param string $body The body.
	 *
	 * @return IResponse
	 */
	private function response(string $body): IResponse {
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getBody')->willReturn($body);
		return $response;
	}//end response()

	/**
	 * The proof of enrolment of one enrolment.
	 *
	 * @return PdfTarget
	 */
	private static function target(): PdfTarget {
		return new PdfTarget(templateSlug: 'proof-of-enrolment', schema: 'enrolment', recordId: 'enr-1', fileName: 'Bewijs.pdf');
	}//end target()

	/**
	 * target() names the template, the record and the file.
	 *
	 * @return void
	 */
	public function testTargetCarriesTheTemplateRecordAndFile(): void {
		$target = $this->recordPdf()->target(templateSlug: 'tpl', schema: 'enrolment', recordId: 'enr-9', fileName: 'x.pdf');

		self::assertSame(expected: 'tpl', actual: $target->templateSlug);
		self::assertSame(expected: 'enrolment', actual: $target->schema);
		self::assertSame(expected: 'enr-9', actual: $target->recordId);
		self::assertSame(expected: 'x.pdf', actual: $target->fileName);
	}//end testTargetCarriesTheTemplateRecordAndFile()

	/**
	 * The document is rendered by filinq with the credential and kept on the record, under its name and template tag.
	 *
	 * @return void
	 */
	public function testMakeRendersAndKeepsTheDocumentOnItsRecord(): void {
		$pdf    = $this->recordPdf();
		$record = new ObjectEntity();

		$this->client->expects(self::once())->method('post')
			->with(
				'https://school.example/index.php/apps/filinq/api/v1/documents/render',
				[
					'json' => ['templateSlug' => 'proof-of-enrolment', 'output' => 'pdf', 'data' => ['name' => 'Vera']],
					'timeout' => 60,
					'headers' => ['Authorization' => 'Bearer secret', 'Accept' => 'application/pdf, application/json'],
				]
			)
			->willReturn($this->response(body: self::PDF));

		$this->objects->expects(self::once())->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true) use ($record): ObjectEntity {
				self::assertSame(expected: 'enr-1', actual: $id);
				self::assertSame(expected: 'learniq', actual: $options?->register);
				self::assertSame(expected: 'enrolment', actual: $options?->schema);
				self::assertFalse(condition: $_rbac);
				self::assertFalse(condition: $_multitenancy);
				return $record;
			}
		);

		$saved = [];
		$this->files->expects(self::once())->method('saveFile')->willReturnCallback(
			function (ObjectEntity $objectEntity, mixed $upload=null) use (&$saved): File {
				$saved = ['entity' => $objectEntity, 'upload' => $upload];
				return $this->createMock(originalClassName: File::class);
			}
		);

		self::assertTrue(condition: $pdf->make(target: self::target(), data: ['name' => 'Vera']));
		self::assertSame(expected: $record, actual: $saved['entity']);
		self::assertInstanceOf(expected: FileUpload::class, actual: $saved['upload']);
		self::assertSame(expected: 'Bewijs.pdf', actual: $saved['upload']->fileName);
		self::assertSame(expected: self::PDF, actual: $saved['upload']->content);
		self::assertFalse(condition: $saved['upload']->share);
		self::assertSame(expected: ['proof-of-enrolment'], actual: $saved['upload']->tags);
		self::assertSame(expected: [], actual: $this->logger->records);
	}//end testMakeRendersAndKeepsTheDocumentOnItsRecord()

	/**
	 * Without a render credential nothing is rendered and the missing credential is logged.
	 *
	 * @return void
	 */
	public function testWithoutACredentialNothingIsRendered(): void {
		$pdf = $this->recordPdf(token: '');
		$this->client->expects(self::never())->method('post');
		$this->objects->expects(self::never())->method('find');

		self::assertFalse(condition: $pdf->make(target: self::target(), data: []));
		self::assertCount(expectedCount: 1, haystack: $this->logger->records);
		self::assertSame(expected: 'warning', actual: $this->logger->records[0]['level']);
		self::assertStringContainsString(needle: 'no render credential', haystack: $this->logger->records[0]['message']);
		self::assertSame(expected: ['template' => 'proof-of-enrolment'], actual: $this->logger->records[0]['context']);
	}//end testWithoutACredentialNothingIsRendered()

	/**
	 * A render that throws is logged with its reason and nothing is kept.
	 *
	 * @return void
	 */
	public function testAFailedRenderKeepsNothing(): void {
		$pdf = $this->recordPdf();
		$this->client->method('post')->willThrowException(new RuntimeException('filinq down'));
		$this->objects->expects(self::never())->method('find');

		self::assertFalse(condition: $pdf->make(target: self::target(), data: []));
		self::assertSame(expected: 'Learniq: a document could not be rendered', actual: $this->logger->records[0]['message']);
		self::assertSame(
			expected: ['template' => 'proof-of-enrolment', 'reason' => 'filinq down'],
			actual: $this->logger->records[0]['context']
		);
	}//end testAFailedRenderKeepsNothing()

	/**
	 * A render that answers no PDF keeps nothing.
	 *
	 * @return void
	 */
	public function testARenderWithoutAPdfKeepsNothing(): void {
		$pdf = $this->recordPdf();
		$this->client->method('post')->willReturn($this->response(body: '{"error":"no template"}'));
		$this->objects->expects(self::never())->method('find');
		$this->files->expects(self::never())->method('saveFile');

		self::assertFalse(condition: $pdf->make(target: self::target(), data: []));
	}//end testARenderWithoutAPdfKeepsNothing()

	/**
	 * A record that cannot be found keeps nothing.
	 *
	 * @return void
	 */
	public function testAMissingRecordKeepsNothing(): void {
		$pdf = $this->recordPdf();
		$this->client->method('post')->willReturn($this->response(body: self::PDF));
		$this->objects->method('find')->willReturn(null);
		$this->files->expects(self::never())->method('saveFile');

		self::assertFalse(condition: $pdf->make(target: self::target(), data: []));
		self::assertSame(expected: [], actual: $this->logger->records);
	}//end testAMissingRecordKeepsNothing()

	/**
	 * A file store that refuses the PDF is logged with its reason and reported as not kept.
	 *
	 * @return void
	 */
	public function testARefusedSaveIsNotKept(): void {
		$pdf = $this->recordPdf();
		$this->client->method('post')->willReturn($this->response(body: self::PDF));
		$this->objects->method('find')->willReturn(new ObjectEntity());
		$this->files->method('saveFile')->willThrowException(new RuntimeException('disk full'));

		self::assertFalse(condition: $pdf->make(target: self::target(), data: []));
		self::assertSame(expected: 'Learniq: a rendered document could not be kept', actual: $this->logger->records[0]['message']);
		self::assertSame(
			expected: ['template' => 'proof-of-enrolment', 'reason' => 'disk full'],
			actual: $this->logger->records[0]['context']
		);
	}//end testARefusedSaveIsNotKept()

	/**
	 * The PDF is the body itself, or JSON's base64 `content` when it decodes to a PDF.
	 *
	 * @return void
	 */
	public function testPdfFromReadsTheBodyOrTheJsonContent(): void {
		self::assertSame(expected: self::PDF, actual: RecordPdf::pdfFrom(body: self::PDF));
		self::assertSame(
			expected: self::PDF,
			actual: RecordPdf::pdfFrom(body: (string)json_encode(['content' => base64_encode(self::PDF)]))
		);
	}//end testPdfFromReadsTheBodyOrTheJsonContent()

	/**
	 * An answer without a PDF in it is none.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function bodiesWithoutAPdf(): array {
		return [
			'not json' => ['<html>error</html>'],
			'json without content' => ['{"status":"ok"}'],
			'content not a string' => ['{"content":42}'],
			'json scalar' => ['"text"'],
			'empty content' => ['{"content":""}'],
			'invalid base64' => ['{"content":"***"}'],
			'decodes to no pdf' => [(string)json_encode(['content' => base64_encode('plain text')])],
		];
	}//end bodiesWithoutAPdf()

	/**
	 * An answer without a PDF in it reads as null.
	 *
	 * @param string $body The answer's body.
	 *
	 * @return void
	 */
	#[DataProvider('bodiesWithoutAPdf')]
	public function testPdfFromFindsNoPdf(string $body): void {
		self::assertNull(actual: RecordPdf::pdfFrom(body: $body));
	}//end testPdfFromFindsNoPdf()
}//end class
