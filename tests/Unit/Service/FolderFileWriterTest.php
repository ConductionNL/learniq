<?php

/**
 * Learniq FolderFileWriter tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\FolderFileWriter;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Writing a file over what is already at its path.
 */
#[CoversClass(\OCA\Learniq\Service\FolderFileWriter::class)]
class FolderFileWriterTest extends TestCase {

	/**
	 * An existing file is overwritten in place; no new file is made.
	 *
	 * @return void
	 */
	public function testAnExistingFileIsOverwritten(): void {
		$file = $this->createMock(File::class);
		$file->expects($this->once())->method('putContent')->with('nieuw');
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->with('Cursus/les.html')->willReturn(true);
		$folder->method('get')->with('Cursus/les.html')->willReturn($file);
		$folder->expects($this->never())->method('newFile');

		(new FolderFileWriter(userFolder: $folder))->put(path: 'Cursus/les.html', content: 'nieuw');
	}//end testAnExistingFileIsOverwritten()

	/**
	 * A folder in the file's place is left alone.
	 *
	 * @return void
	 */
	public function testAFolderInItsPlaceIsLeftAlone(): void {
		$inPlace = $this->createMock(Folder::class);
		$inPlace->expects($this->never())->method('newFile');
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(true);
		$folder->expects($this->once())->method('get')->with('Cursus')->willReturn($inPlace);
		$folder->expects($this->never())->method('newFile');

		(new FolderFileWriter(userFolder: $folder))->put(path: 'Cursus', content: 'x');
	}//end testAFolderInItsPlaceIsLeftAlone()
}//end class
