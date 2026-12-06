<?php

/**
 * Unit tests for CertificatePdfFile.
 *
 * @category  Tests
 * @package   OCA\Learniq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/learniq
 *
 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-only-the-holder-and-the-certificates-managers-download-the-pdf
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CertificatePdfFile;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A file id that names a PDF reads as its bytes; anything else reads as null.
 */
#[CoversClass(CertificatePdfFile::class)]
class CertificatePdfFileTest extends TestCase {

	/**
	 * The ids asked of the file tree.
	 *
	 * @var array<int, int>
	 */
	private array $asked = [];

	/**
	 * The ids asked of the storage user's folder.
	 *
	 * @var array<int, int>
	 */
	private array $askedOfStorageUser = [];

	/**
	 * The accounts whose folder was opened.
	 *
	 * @var array<int, string>
	 */
	private array $folders = [];

	/**
	 * The reader over a file tree holding a PDF (4711), a text file (4712), a folder (4713) and an unreadable PDF (4714).
	 *
	 * @param string $storageUser filinq's storage user, '' when none is configured.
	 *
	 * @return CertificatePdfFile
	 */
	private function reader(string $storageUser = ''): CertificatePdfFile {
		$pdf = $this->createMock(originalClassName: File::class);
		$pdf->method('getMimetype')->willReturn('application/pdf');
		$pdf->method('getContent')->willReturn('%PDF-1.7');
		$text = $this->createMock(originalClassName: File::class);
		$text->method('getMimetype')->willReturn('text/plain');
		$text->expects($this->never())->method('getContent');
		$locked = $this->createMock(originalClassName: File::class);
		$locked->method('getMimetype')->willReturn('application/pdf');
		$locked->method('getContent')->willThrowException(new NotPermittedException('locked'));
		$nodes = [4711 => $pdf, 4712 => $text, 4713 => $this->createMock(originalClassName: Folder::class), 4714 => $locked];

		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			function (int $id) use ($nodes) {
				$this->asked[] = $id;
				return $nodes[$id] ?? null;
			}
		);

		$storageFolder = $this->createMock(originalClassName: Folder::class);
		$storageFolder->method('getFirstNodeById')->willReturnCallback(
			function (int $id) use ($pdf) {
				$this->askedOfStorageUser[] = $id;
				return [4800 => $pdf][$id] ?? null;
			}
		);
		$root->method('getUserFolder')->willReturnCallback(
			function (string $user) use ($storageFolder) {
				$this->folders[] = $user;
				return $storageFolder;
			}
		);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($storageUser): string {
				if ($app === 'filinq' && $key === 'report_render_storage_user') {
					return $storageUser;
				}

				return $default;
			}
		);

		return new CertificatePdfFile(rootFolder: $root, logger: new NullLogger(), appConfig: $config);
	}//end reader()

	/**
	 * The PDF's bytes, by its file id.
	 *
	 * @return void
	 */
	public function testAFileIdOfAPdfReadsAsItsBytes(): void {
		self::assertSame(expected: '%PDF-1.7', actual: $this->reader()->read(documentRef: ' 4711 '));
		self::assertSame(expected: [4711], actual: $this->asked);
	}//end testAFileIdOfAPdfReadsAsItsBytes()

	/**
	 * Another media type, a folder, a missing id and an unreadable file read as null.
	 *
	 * @return void
	 */
	public function testAnythingButAReadablePdfReadsAsNull(): void {
		$reader = $this->reader();

		self::assertNull(actual: $reader->read(documentRef: '4712'));
		self::assertNull(actual: $reader->read(documentRef: '4713'));
		self::assertNull(actual: $reader->read(documentRef: '404'));
		self::assertNull(actual: $reader->read(documentRef: '4714'));
		self::assertSame(expected: [4712, 4713, 404, 4714], actual: $this->asked);
	}//end testAnythingButAReadablePdfReadsAsNull()

	/**
	 * A reference that is not a file id is never looked up.
	 *
	 * @return void
	 */
	public function testAReferenceThatIsNoFileIdIsNotLookedUp(): void {
		$reader = $this->reader();

		foreach (['', 'doc-42', '0', '-3', '12abc', '../4711'] as $ref) {
			self::assertNull(actual: $reader->read(documentRef: $ref), message: $ref);
		}

		self::assertSame(expected: [], actual: $this->asked);
	}//end testAReferenceThatIsNoFileIdIsNotLookedUp()

	/**
	 * With filinq's storage user configured, the PDF is found in that account's
	 * files, which are not mounted for the holder who downloads it.
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-5.1
	 *
	 * @return void
	 */
	public function testThePdfIsReadFromFilinqsStorageUser(): void {
		$reader = $this->reader(storageUser: 'admin');

		self::assertSame(expected: '%PDF-1.7', actual: $reader->read(documentRef: '4800'));
		self::assertSame(expected: ['admin'], actual: $this->folders);
		self::assertSame(expected: [], actual: $this->asked);

		// Not in that account's files: the whole tree is the fallback.
		self::assertSame(expected: '%PDF-1.7', actual: $reader->read(documentRef: '4711'));
		self::assertSame(expected: [4800, 4711], actual: $this->askedOfStorageUser);
		self::assertSame(expected: [4711], actual: $this->asked);
	}//end testThePdfIsReadFromFilinqsStorageUser()
}//end class
