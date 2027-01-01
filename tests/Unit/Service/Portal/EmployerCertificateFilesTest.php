<?php

/**
 * The PDFs of a company's valid certificates: which rows go in, what each file
 * is called in the ZIP and how the missing PDFs are counted.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Kernel\Contracts\CertificatePdfFileInterface;
use OCA\Learniq\Service\Portal\EmployerCertificateFiles;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the certificate selection and the ZIP entry names.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-downloads-every-valid-certificate-at-once
 */
#[CoversClass(EmployerCertificateFiles::class)]
#[UsesClass(SerialisedRow::class)]
class EmployerCertificateFilesTest extends TestCase {

	private const COMPANY = 'org-1';

	private const TODAY = '2026-11-25';

	/**
	 * A certificate row that goes in, with the given changes.
	 *
	 * @param array<string, mixed> $changes What differs from a valid row.
	 *
	 * @return array<string, mixed>
	 */
	private static function certificate(array $changes = []): array {
		return $changes + [
			'id'              => 'c1',
			'organisationRef' => self::COMPANY,
			'lifecycle'       => 'issued',
			'kind'            => 'certificate',
			'expiryStatus'    => 'valid',
			'expiresAt'       => '2027-01-01',
			'learnerName'     => 'Eva Jansen',
			'courseName'      => 'First aid',
			'pdfRenderStatus' => 'rendered',
			'pdfDocumentRef'  => 'doc-1',
		];
	}//end certificate()

	/**
	 * Only the company's own, issued, unexpired certificates go in.
	 *
	 * @return void
	 */
	public function testOnlyTheCompanysIssuedUnexpiredCertificatesGoIn(): void {
		$rows = [
			self::certificate(changes: ['id' => 'ok']),
			self::certificate(changes: ['id' => 'other-company', 'organisationRef' => 'org-2']),
			self::certificate(changes: ['id' => 'revoked', 'lifecycle' => 'revoked']),
			self::certificate(changes: ['id' => 'diploma', 'kind' => 'diploma']),
			self::certificate(changes: ['id' => 'flagged', 'expiryStatus' => 'expired']),
			self::certificate(changes: ['id' => 'lapsed', 'expiresAt' => '2026-11-24T10:00:00Z']),
			self::certificate(changes: ['id' => 'last-day', 'expiresAt' => '2026-11-25T23:59:00Z']),
			self::certificate(changes: ['id' => 'no-expiry', 'expiresAt' => '']),
		];

		$valid = EmployerCertificateFiles::validCertificates(rows: $rows, organisationRef: self::COMPANY, today: self::TODAY);

		$this->assertSame(expected: ['ok', 'last-day', 'no-expiry'], actual: array_column(array: $valid, column_key: 'id'));
	}//end testOnlyTheCompanysIssuedUnexpiredCertificatesGoIn()

	/**
	 * Without a company nothing goes in, and objects that serialise are read.
	 *
	 * @return void
	 */
	public function testNoCompanyMeansNoCertificatesAndObjectRowsAreRead(): void {
		$none = EmployerCertificateFiles::validCertificates(rows: [self::certificate()], organisationRef: '', today: self::TODAY);
		$this->assertSame(expected: [], actual: $none);

		$object = new class (self::certificate(changes: ['id' => 'obj'])) implements \JsonSerializable {

			/**
			 * @param array<string, mixed> $row The row.
			 */
			public function __construct(private readonly array $row) {
			}//end __construct()

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}//end jsonSerialize()
		};
		$valid  = EmployerCertificateFiles::validCertificates(rows: [$object, 'not a row'], organisationRef: self::COMPANY, today: self::TODAY);

		$this->assertSame(expected: ['obj'], actual: array_column(array: $valid, column_key: 'id'));
	}//end testNoCompanyMeansNoCertificatesAndObjectRowsAreRead()

	/**
	 * A name is holder and certificate, safe for a ZIP, and unique.
	 *
	 * @return void
	 */
	public function testEntryNamesAreSafeAndUnique(): void {
		$eva  = self::certificate();
		$base = 'Eva Jansen - First aid.pdf';

		$this->assertSame(expected: $base, actual: EmployerCertificateFiles::entryName(certificate: $eva, taken: []));
		$this->assertSame(
			expected: 'Eva Jansen - First aid (2).pdf',
			actual: EmployerCertificateFiles::entryName(certificate: $eva, taken: [$base])
		);
		$this->assertSame(
			expected: 'Eva Jansen - First aid (3).pdf',
			actual: EmployerCertificateFiles::entryName(certificate: $eva, taken: [$base, 'Eva Jansen - First aid (2).pdf'])
		);

		$unsafe = self::certificate(changes: ['learnerName' => 'Eva/ Jansen', 'courseName' => 'BHV: EHBO?']);
		$this->assertSame(expected: 'Eva- Jansen - BHV- EHBO-.pdf', actual: EmployerCertificateFiles::entryName(certificate: $unsafe, taken: []));

		$blank = self::certificate(changes: ['courseName' => '  ']);
		$this->assertSame(expected: 'Eva Jansen.pdf', actual: EmployerCertificateFiles::entryName(certificate: $blank, taken: []));

		$nameless = ['id' => 'c9', 'learnerName' => '', 'courseName' => ''];
		$this->assertSame(expected: 'Certificate c9.pdf', actual: EmployerCertificateFiles::entryName(certificate: $nameless, taken: []));
	}//end testEntryNamesAreSafeAndUnique()

	/**
	 * The files are named, and a valid certificate without a rendered PDF is counted as missing.
	 *
	 * @return void
	 */
	public function testForCompanyNamesTheFilesAndCountsTheMissingPdfs(): void {
		$rows    = [
			self::certificate(changes: ['id' => 'a', 'pdfDocumentRef' => 'doc-a']),
			self::certificate(changes: ['id' => 'b', 'pdfDocumentRef' => 'doc-b']),
			self::certificate(changes: ['id' => 'pending', 'pdfRenderStatus' => 'pending']),
			self::certificate(changes: ['id' => 'no-ref', 'pdfDocumentRef' => ' ']),
			self::certificate(changes: ['id' => 'unreadable', 'pdfDocumentRef' => 'doc-gone']),
			self::certificate(changes: ['id' => 'expired', 'expiryStatus' => 'expired']),
		];
		$filters = [];
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method(constraint: 'findAll')->willReturnCallback(
			callback: function (mixed ...$arguments) use ($rows, &$filters): array {
				$config  = ($arguments['config'] ?? $arguments[0] ?? []);
				$filters = ($config['filters'] ?? []);
				return $rows;
			}
		);
		$pdfs = $this->createStub(type: CertificatePdfFileInterface::class);
		$pdfs->method(constraint: 'read')->willReturnCallback(
			callback: static function (string $documentRef): ?string {
				if ($documentRef === 'doc-gone') {
					return null;
				}

				return 'pdf:'.$documentRef;
			}
		);

		$result = (new EmployerCertificateFiles(
			objectService: $objects,
			pdfs: $pdfs,
			logger: $this->createStub(type: LoggerInterface::class)
		))->forCompany(organisationRef: self::COMPANY, today: self::TODAY);

		$this->assertSame(
			expected: ['Eva Jansen - First aid.pdf' => 'pdf:doc-a', 'Eva Jansen - First aid (2).pdf' => 'pdf:doc-b'],
			actual: $result['files']
		);
		$this->assertSame(expected: 3, actual: $result['missing']);
		$this->assertSame(
			expected: [
				'register'        => 'learniq',
				'schema'          => 'credential',
				'lifecycle'       => 'issued',
				'kind'            => 'certificate',
				'organisationRef' => self::COMPANY,
			],
			actual: $filters
		);
	}//end testForCompanyNamesTheFilesAndCountsTheMissingPdfs()

	/**
	 * A store that fails is logged and answers an empty ZIP; a missing company reads nothing.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsLoggedAndAnEmptyCompanyReadsNothing(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->expects(matcher: $this->once())->method(constraint: 'findAll')->willThrowException(exception: new RuntimeException('store down'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects(matcher: $this->once())->method(constraint: 'warning')->with(
			$this->stringContains(string: 'could not be read'),
			['reason' => 'store down']
		);
		$files  = new EmployerCertificateFiles(
			objectService: $objects,
			pdfs: $this->createStub(type: CertificatePdfFileInterface::class),
			logger: $logger
		);
		$empty  = ['files' => [], 'missing' => 0];

		$this->assertSame(expected: $empty, actual: $files->forCompany(organisationRef: self::COMPANY, today: self::TODAY));
		$this->assertSame(expected: $empty, actual: $files->forCompany(organisationRef: '', today: self::TODAY));
	}//end testAFailingStoreIsLoggedAndAnEmptyCompanyReadsNothing()
}//end class
