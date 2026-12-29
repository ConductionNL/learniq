<?php

/**
 * The zip-slip check and directory removal behind archive extraction.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-course-lesson-material-hierarchy
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExtractionTarget;
use PHPUnit\Framework\TestCase;

/**
 * ExtractionTarget keeps entries inside the target directory and cleans up after itself.
 */
class ExtractionTargetTest extends TestCase {

	/**
	 * A fresh working directory for each test.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * Create the working directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$base = realpath(sys_get_temp_dir());
		$this->root = $base . '/learniq-extraction-' . bin2hex(random_bytes(6));
		mkdir($this->root, 0700, true);
	}//end setUp()

	/**
	 * Remove whatever a test left behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new ExtractionTarget())->removeDirectory(dir: $this->root);
	}//end tearDown()

	/**
	 * An entry below the target is accepted, and its missing parent is created.
	 *
	 * @return void
	 */
	public function testAnEntryInsideTheTargetIsAcceptedAndItsParentCreated(): void {
		$target = new ExtractionTarget();
		$dest   = $this->root . '/module/lesson/page.html';

		$this->assertTrue($target->parentInside(destPath: $dest, targetDirReal: $this->root));
		$this->assertDirectoryExists($this->root . '/module/lesson');
	}//end testAnEntryInsideTheTargetIsAcceptedAndItsParentCreated()

	/**
	 * An entry that climbs out of the target is refused (zip-slip).
	 *
	 * @return void
	 */
	public function testAnEntryEscapingTheTargetIsRefused(): void {
		$inner = $this->root . '/inner';
		mkdir($inner, 0700, true);
		$target = new ExtractionTarget();

		$this->assertFalse($target->parentInside(destPath: $inner . '/../outside/evil.txt', targetDirReal: $inner));
	}//end testAnEntryEscapingTheTargetIsRefused()

	/**
	 * A directory tree is removed with everything below it.
	 *
	 * @return void
	 */
	public function testRemoveDirectoryDeletesTheWholeTree(): void {
		mkdir($this->root . '/a/b', 0700, true);
		file_put_contents($this->root . '/a/b/file.txt', 'x');
		file_put_contents($this->root . '/a/top.txt', 'y');

		(new ExtractionTarget())->removeDirectory(dir: $this->root . '/a');

		$this->assertDirectoryDoesNotExist($this->root . '/a');
		$this->assertDirectoryExists($this->root);
	}//end testRemoveDirectoryDeletesTheWholeTree()

	/**
	 * A missing directory is left alone without an error.
	 *
	 * @return void
	 */
	public function testRemoveDirectoryIgnoresAMissingDirectory(): void {
		(new ExtractionTarget())->removeDirectory(dir: $this->root . '/nope');

		$this->assertDirectoryDoesNotExist($this->root . '/nope');
	}//end testRemoveDirectoryIgnoresAMissingDirectory()
}//end class
