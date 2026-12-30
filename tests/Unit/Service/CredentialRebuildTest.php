<?php

/**
 * Learniq CredentialRebuild: the transition data a reissue writes for one credential.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/certification/spec.md#requirement-staff-reissue-every-certificate-of-a-course-in-one-action
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Kernel\Contracts\CertificatePdfDelegationServiceInterface;
use OCA\Learniq\Service\CredentialRebuild;
use OCA\Learniq\Service\CredentialReissueRun;
use OCA\Learniq\Service\CredentialSigningService;
use OCA\Learniq\Service\EuropassIssuer;
use OCA\Learniq\Service\ReissueDecision;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A reissue signs again under the current School name, keeps its history, and prints the PDF when the course has a template.
 */
#[CoversClass(CredentialRebuild::class)]
class CredentialRebuildTest extends TestCase {

	/**
	 * OpenRegister object access.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The Open Badges signer.
	 *
	 * @var CredentialSigningService&MockObject
	 */
	private CredentialSigningService&MockObject $signer;

	/**
	 * The Europass issuer.
	 *
	 * @var EuropassIssuer&MockObject
	 */
	private EuropassIssuer&MockObject $europass;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The certificate printer.
	 *
	 * @var CertificatePdfDelegationServiceInterface&MockObject
	 */
	private CertificatePdfDelegationServiceInterface&MockObject $pdf;

	/**
	 * The subject.
	 *
	 * @var CredentialRebuild
	 */
	private CredentialRebuild $rebuild;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectService::class);
		$this->signer   = $this->createMock(CredentialSigningService::class);
		$this->europass = $this->createMock(EuropassIssuer::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->pdf      = $this->createMock(CertificatePdfDelegationServiceInterface::class);
		$this->rebuild  = new CredentialRebuild($this->objects, $this->signer, $this->europass, $this->logger, $this->pdf);

		$this->europass->method('withEuropass')->willReturnArgument(0);
	}//end setUp()

	/**
	 * A run started by one user for one reason.
	 *
	 * @return CredentialReissueRun
	 */
	private function reissueRun(): CredentialReissueRun {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('staff');

		return new CredentialReissueRun(runId: 'run-1', decision: new ReissueDecision(actor: $actor, reason: 'Name fixed'));
	}//end reissueRun()

	/**
	 * What the signer hands back.
	 *
	 * @param array<string,mixed> $extra Fields to add.
	 *
	 * @return array<string,mixed>
	 */
	private function signed(array $extra = []): array {
		return ($extra + ['openbadges3Payload' => '{ob3}', 'signature' => 'sig', 'issuerDid' => 'did:x', 'verificationUrl' => 'https://v/new']);
	}//end signed()

	/**
	 * The fresh payloads and history are written, the tenant's School name is the issuer and old signed fields are not signed again.
	 *
	 * @return void
	 */
	public function testSignedDataCarriesFreshPayloadsHistoryAndTheSchoolName(): void {
		$this->objects->method('findAll')->willReturn([['name' => 'School Noord']]);
		$this->signer->expects($this->once())->method('sign')->with(
			$this->callback(
				static fn (array $credential): bool => $credential['issuedBy'] === 'School Noord'
					&& array_key_exists('signature', $credential) === false
					&& array_key_exists('openbadges3Payload', $credential) === false
					&& array_key_exists('edciPayload', $credential) === false
					&& $credential['tenant_id'] === 't1'
			)
		)->willReturn($this->signed(['edciPayload' => '{edci}']));

		$data = $this->rebuild->signedData(
			credential: ['tenant_id' => 't1', 'issuedBy' => 'Old name', 'signature' => 'old', 'reissueCount' => 2, 'verificationUrl' => 'https://v/old'],
			run: $this->reissueRun(),
			course: []
		);

		$this->assertSame('{ob3}', $data['openbadges3Payload']);
		$this->assertSame('sig', $data['signature']);
		$this->assertSame('did:x', $data['issuerDid']);
		$this->assertSame('https://v/new', $data['verificationUrl']);
		$this->assertSame('School Noord', $data['issuedBy']);
		$this->assertSame('{edci}', $data['edciPayload']);
		$this->assertSame(3, $data['reissueCount']);
		$this->assertSame('staff', $data['reissuedBy']);
		$this->assertSame('run-1', $data['reissueRunId']);
		$this->assertSame('Name fixed', $data['reissueReason']);
		$this->assertArrayNotHasKey('pdfDocumentRef', $data);
	}//end testSignedDataCarriesFreshPayloadsHistoryAndTheSchoolName()

	/**
	 * Without a School row the stored issuer stays and the stored verification URL is the fallback.
	 *
	 * @return void
	 */
	public function testStoredIssuerAndVerificationUrlAreTheFallbacks(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->signer->method('sign')->willReturn(['openbadges3Payload' => 'p', 'signature' => 's', 'issuerDid' => 'd']);

		$data = $this->rebuild->signedData(
			credential: ['issuedBy' => 'Stored', 'verificationUrl' => 'https://v/stored', 'edciPayload' => '{old}'],
			run: $this->reissueRun(),
			course: []
		);

		$this->assertSame('Stored', $data['issuedBy']);
		$this->assertSame('https://v/stored', $data['verificationUrl']);
		$this->assertSame('{old}', $data['edciPayload']);
		$this->assertSame(1, $data['reissueCount']);
	}//end testStoredIssuerAndVerificationUrlAreTheFallbacks()

	/**
	 * A credential the signer refuses throws.
	 *
	 * @return void
	 */
	public function testAnUnsignableCredentialThrows(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->signer->method('sign')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->rebuild->signedData(credential: [], run: $this->reissueRun(), course: []);
	}//end testAnUnsignableCredentialThrows()

	/**
	 * A wallet holding the old version gets its offer cleared and a dated note; other states are left alone.
	 *
	 * @return void
	 */
	public function testAWalletHoldingTheOldVersionIsToldToFetchTheNewOne(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->signer->method('sign')->willReturn($this->signed());

		$offered = $this->rebuild->signedData(credential: ['walletOfferStatus' => 'offered'], run: $this->reissueRun(), course: []);
		$none    = $this->rebuild->signedData(credential: ['walletOfferStatus' => 'declined'], run: $this->reissueRun(), course: []);

		$this->assertNull($offered['walletOfferStatus']);
		$this->assertSame(
			'The wallet holds the version from before the reissue of ' . substr($offered['reissuedAt'], 0, 10) . '. Offer the new version again.',
			$offered['walletOfferNote']
		);
		$this->assertArrayNotHasKey('walletOfferStatus', $none);
		$this->assertArrayNotHasKey('walletOfferNote', $none);
	}//end testAWalletHoldingTheOldVersionIsToldToFetchTheNewOne()

	/**
	 * A course with a template replaces the PDF fields with the render; a failed render clears the document ref.
	 *
	 * @return void
	 */
	public function testACourseTemplateRendersThePdfAgain(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->signer->method('sign')->willReturn($this->signed());
		$this->pdf->expects($this->exactly(2))->method('render')->willReturnOnConsecutiveCalls(
			['pdfDocumentRef' => 'doc-9', 'pdfRenderStatus' => 'rendered', 'pdfRenderError' => null],
			['pdfDocumentRef' => 'doc-old', 'pdfRenderStatus' => 'failed', 'pdfRenderError' => 'no template']
		);

		$course = ['certificateTemplateSlug' => 'diploma'];
		$ok     = $this->rebuild->signedData(credential: ['pdfDocumentRef' => 'doc-old'], run: $this->reissueRun(), course: $course);
		$failed = $this->rebuild->signedData(credential: ['pdfDocumentRef' => 'doc-old'], run: $this->reissueRun(), course: $course);

		$this->assertSame('doc-9', $ok['pdfDocumentRef']);
		$this->assertSame('rendered', $ok['pdfRenderStatus']);
		$this->assertNull($failed['pdfDocumentRef']);
		$this->assertSame('failed', $failed['pdfRenderStatus']);
		$this->assertSame('no template', $failed['pdfRenderError']);
	}//end testACourseTemplateRendersThePdfAgain()

	/**
	 * A course whose template slug is blank leaves the PDF alone.
	 *
	 * @return void
	 */
	public function testABlankTemplateSlugSkipsTheRender(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->signer->method('sign')->willReturn($this->signed());
		$this->pdf->expects($this->never())->method('render');

		$data = $this->rebuild->signedData(credential: [], run: $this->reissueRun(), course: ['certificateTemplateSlug' => '  ']);

		$this->assertArrayNotHasKey('pdfRenderStatus', $data);
	}//end testABlankTemplateSlugSkipsTheRender()

	/**
	 * A course that cannot be read gives an empty array and a warning; a missing one gives an empty array; a found one is its data.
	 *
	 * @return void
	 */
	public function testCourseReadsAreSoft(): void {
		$found = $this->createMock(ObjectEntity::class);
		$found->method('jsonSerialize')->willReturn(['title' => 'Safety']);
		$this->objects->method('find')->willReturnOnConsecutiveCalls($found, null, $this->throwException(new RuntimeException('db down')));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not be read'), ['id' => 'c3', 'msg' => 'db down']);

		$this->assertSame(['title' => 'Safety'], $this->rebuild->course(courseId: 'c1'));
		$this->assertSame([], $this->rebuild->course(courseId: 'c2'));
		$this->assertSame([], $this->rebuild->course(courseId: 'c3'));
	}//end testCourseReadsAreSoft()
}//end class
