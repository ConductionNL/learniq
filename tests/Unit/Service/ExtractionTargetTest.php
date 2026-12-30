<?php

/**
 * Learniq ExtractionTarget unit tests.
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
 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-course-lesson-material-hierarchy
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExtractionTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An archive entry stays inside the extraction directory, and a working directory goes away whole.
 */
#[CoversClass(ExtractionTarget::class)]
class ExtractionTargetTest extends TestCase {

	/**
	 * A scratch directory holding the target and a sibling.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Resolved extraction directory.
	 *
	 * @var string
	 */
	private string $target;

	/**
	 * Make `pack` and the sibling `pack-evil`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->base = (sys_get_temp_dir() . '/learniq-extraction-' . bin2hex(string: random_bytes(length: 6)));
		mkdir(directory: ($this->base . '/pack'), permissions: 0700, recursive: true);
		mkdir(directory: ($this->base . '/pack-evil'), permissions: 0700, recursive: true);
		$this->target = (string)realpath(($this->base . '/pack'));
	}//end setUp()

	/**
	 * Remove the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new ExtractionTarget())->removeDirectory(dir: $this->base);
	}//end tearDown()

	/**
	 * An entry in a nested directory is inside, and its parent is created.
	 *
	 * @return void
	 */
	public function testANestedEntryIsInsideAndItsParentIsCreated(): void {
		$inside = (new ExtractionTarget())->parentInside(destPath: ($this->target . '/a/b/x.txt'), targetDirReal: $this->target);

		$this->assertTrue(condition: $inside);
		$this->assertDirectoryExists(directory: ($this->target . '/a/b'));
	}//end testANestedEntryIsInsideAndItsParentIsCreated()

	/**
	 * An entry directly in the target directory is inside.
	 *
	 * @return void
	 */
	public function testAnEntryInTheTargetItselfIsInside(): void {
		$inside = (new ExtractionTarget())->parentInside(destPath: ($this->target . '/x.txt'), targetDirReal: $this->target);

		$this->assertTrue(condition: $inside);
	}//end testAnEntryInTheTargetItselfIsInside()

	/**
	 * An entry that climbs out is refused, also into a sibling whose name starts with the target's.
	 *
	 * @return void
	 */
	public function testAnEntryThatClimbsOutIsRefused(): void {
		$target = new ExtractionTarget();

		$this->assertFalse(condition: $target->parentInside(destPath: ($this->target . '/../x.txt'), targetDirReal: $this->target));
		$this->assertFalse(
			condition: $target->parentInside(destPath: ($this->target . '/../pack-evil/x.txt'), targetDirReal: $this->target),
			message: 'a sibling directory that shares the target name as a prefix is outside'
		);
	}//end testAnEntryThatClimbsOutIsRefused()

	/**
	 * A directory tree is removed with its files; a missing directory is left alone.
	 *
	 * @return void
	 */
	public function testARemovedDirectoryTakesItsContentsAndAMissingOneIsIgnored(): void {
		$dir = ($this->base . '/work');
		mkdir(directory: ($dir . '/deep/er'), permissions: 0700, recursive: true);
		file_put_contents(filename: ($dir . '/deep/er/f.txt'), data: 'x');
		file_put_contents(filename: ($dir . '/top.txt'), data: 'y');
		$target = new ExtractionTarget();

		$target->removeDirectory(dir: $dir);
		$target->removeDirectory(dir: $dir);

		$this->assertDirectoryDoesNotExist(directory: $dir);
	}//end testARemovedDirectoryTakesItsContentsAndAMissingOneIsIgnored()
}//end class
