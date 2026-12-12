<?php

/**
 * Tests for ScormPackageFiles: one file of a SCORM lesson's unpacked package
 * is read from the importer's Files, only inside the package folder.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\ScormPackageFiles;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/course-management/spec.md#scenario-a-single-sco-scorm-12-package
 */
class ScormPackageFilesTest extends TestCase {

	/**
	 * A scorm12 lesson of course c-1 launching index.html.
	 *
	 * @return array<string, mixed>
	 */
	private static function lesson(): array {
		return ['courseId' => 'c-1', 'contentType' => 'scorm12', 'contentRef' => '/Learniq/default/c-1/scorm/index.html'];
	}//end lesson()

	/**
	 * The service over an importer 'admin' whose Files answer $files (path => content).
	 *
	 * @param array<string, string> $files     The importer's files.
	 * @param array<int, mixed>     $reports   What the report read returns.
	 * @param array<int, string>    $readPaths Collects the paths asked of the importer's Files.
	 *
	 * @return ScormPackageFiles
	 */
	private function service(array $files, array $reports, array &$readPaths=[]): ScormPackageFiles {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config, bool $_rbac) use ($reports): array {
				$this->assertFalse($_rbac);
				$this->assertSame('c-1', $config['filters']['courseId']);
				$this->assertSame('course-package-import-report', $config['filters']['schema']);
				return $reports;
			}
		);

		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willReturnCallback(
			function (string $path) use ($files, &$readPaths): File {
				$readPaths[] = $path;
				if (isset($files[$path]) === false) {
					throw new NotFoundException($path);
				}

				$file = $this->createMock(File::class);
				$file->method('getContent')->willReturn($files[$path]);
				$file->method('getMimetype')->willReturn('text/html');
				$file->method('getName')->willReturn(basename($path));
				return $file;
			}
		);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturnCallback(
			function (string $uid) use ($folder): Folder {
				$this->assertSame('admin', $uid);
				return $folder;
			}
		);

		return new ScormPackageFiles(objectService: $objects, rootFolder: $root);
	}//end service()

	/**
	 * The launch file and a nested asset are read from the importer's package folder.
	 *
	 * @return void
	 */
	public function testReadsFilesInsideThePackageFolderOfTheImporter(): void {
		$paths   = [];
		$service = $this->service(
			files: ['Learniq/default/c-1/scorm/index.html' => '<html>sco</html>', 'Learniq/default/c-1/scorm/img/a.png' => 'png'],
			reports: [['importedBy' => 'admin', 'courseId' => 'c-1']],
			readPaths: $paths
		);

		$this->assertSame(
			['content' => '<html>sco</html>', 'mimeType' => 'text/html', 'name' => 'index.html'],
			$service->read(lesson: self::lesson(), path: 'index.html')
		);
		$this->assertSame('png', $service->read(lesson: self::lesson(), path: 'img/a.png')['content']);
		$this->assertSame(['Learniq/default/c-1/scorm/index.html', 'Learniq/default/c-1/scorm/img/a.png'], $paths);
	}//end testReadsFilesInsideThePackageFolderOfTheImporter()

	/**
	 * A path that leaves the package folder is never asked of Files.
	 *
	 * @return void
	 */
	public function testRefusesPathsLeavingThePackageFolder(): void {
		$paths   = [];
		$service = $this->service(files: [], reports: [['importedBy' => 'admin']], readPaths: $paths);

		foreach (['../../secret.txt', 'img/../../x', '/etc/passwd', 'C:/x', "a\0b", ''] as $path) {
			$this->assertNull($service->read(lesson: self::lesson(), path: $path), $path);
		}

		$this->assertSame([], $paths);
	}//end testRefusesPathsLeavingThePackageFolder()

	/**
	 * Not a package lesson, a contentRef outside the course's folder, or no
	 * import report: nothing is read.
	 *
	 * @return void
	 */
	public function testReadsNothingForNonPackageLessonsOrWithoutAnImporter(): void {
		$files = ['Learniq/default/c-1/scorm/index.html' => 'x'];

		$service = $this->service(files: $files, reports: [['importedBy' => 'admin']]);
		$this->assertNull($service->read(lesson: ['contentType' => 'text'] + self::lesson(), path: 'index.html'));
		$this->assertNull($service->read(lesson: ['contentRef' => '/Learniq/default/c-2/scorm/index.html'] + self::lesson(), path: 'index.html'));
		$this->assertNull($service->read(lesson: ['contentRef' => '/Documents/index.html'] + self::lesson(), path: 'index.html'));
		$this->assertNull($service->read(lesson: self::lesson(), path: 'missing.html'));

		$this->assertNull($this->service(files: $files, reports: [])->read(lesson: self::lesson(), path: 'index.html'));
	}//end testReadsNothingForNonPackageLessonsOrWithoutAnImporter()

	/**
	 * The package folder and launch file of a contentRef.
	 *
	 * @return void
	 */
	public function testPackageOf(): void {
		$this->assertSame(
			['root' => 'Learniq/t-1/c-9/scorm', 'courseId' => 'c-9', 'launch' => 'sco1/index.html'],
			ScormPackageFiles::packageOf(contentRef: '/Learniq/t-1/c-9/scorm/sco1/index.html')
		);
		$this->assertNull(ScormPackageFiles::packageOf(contentRef: '/Learniq/t-1/c-9/scorm/../x.html'));
		$this->assertNull(ScormPackageFiles::packageOf(contentRef: 'Voorbeeld Contentref 1'));
	}//end testPackageOf()

	/**
	 * A report read as an entity names the importer; a folder at the path is
	 * no file; a report read that fails reads nothing.
	 *
	 * @return void
	 */
	public function testEntityReportsFoldersAndAFailedReportRead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn([\OCA\Learniq\Tests\Support\OrEntityFactory::make(['importedBy' => 'admin', 'courseId' => 'c-1'], 'course-package-import-report')]);
		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willReturnCallback(
			fn (string $path) => $path === 'Learniq/default/c-1/scorm/sub' ? $this->createMock(Folder::class) : $this->fileWith('entity')
		);
		$root = $this->createMock(IRootFolder::class);
		$root->expects(self::exactly(2))->method('getUserFolder')->with('admin')->willReturn($folder);
		$service = new ScormPackageFiles(objectService: $objects, rootFolder: $root);

		$this->assertSame('entity', $service->read(lesson: self::lesson(), path: 'index.html')['content']);
		$this->assertNull($service->read(lesson: self::lesson(), path: 'sub'));

		$failing = $this->createMock(ObjectService::class);
		$failing->method('findAll')->willThrowException(new \RuntimeException('register down'));
		$untouched = $this->createMock(IRootFolder::class);
		$untouched->expects(self::never())->method('getUserFolder');
		$this->assertNull((new ScormPackageFiles(objectService: $failing, rootFolder: $untouched))->read(lesson: self::lesson(), path: 'index.html'));
	}//end testEntityReportsFoldersAndAFailedReportRead()

	/**
	 * A file double with this content.
	 *
	 * @param string $content The content.
	 *
	 * @return File
	 */
	private function fileWith(string $content): File {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn($content);
		$file->method('getMimetype')->willReturn('text/html');
		$file->method('getName')->willReturn('index.html');
		return $file;
	}//end fileWith()
}//end class
