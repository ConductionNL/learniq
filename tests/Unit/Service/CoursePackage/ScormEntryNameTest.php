<?php

/**
 * Unit tests for ScormEntryName.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-the-import-report-is-honest-about-what-does-not-play
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\ScormEntryName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A SCORM zip entry stays inside the package root, or the package is refused.
 */
final class ScormEntryNameTest extends TestCase {

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function insideProvider(): array {
		return [
			'a file at the root'  => ['imsmanifest.xml'],
			'a nested file'       => ['content/lesson1/index.html'],
			'dots in a file name' => ['content/a..b.html'],
			'a folder entry'      => ['content/'],
		];
	}//end insideProvider()

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function outsideProvider(): array {
		return [
			'empty'                  => [''],
			'absolute unix path'     => ['/etc/passwd'],
			'drive letter'           => ['C:/Windows/x.dll'],
			'drive letter backslash' => ['C:\\Windows\\x.dll'],
			'parent segment'         => ['../evil.html'],
			'nested parent segment'  => ['content/../../evil.html'],
			'backslash parent'       => ['content\\..\\..\\evil.html'],
			'absolute backslash'     => ['\\share\\x'],
			'null byte'              => ["content/a\0.html"],
		];
	}//end outsideProvider()

	#[DataProvider('insideProvider')]
	public function testAnEntryInsideThePackageRootIsAccepted(string $name): void {
		$this->assertTrue((new ScormEntryName())->staysInside(name: $name));
	}//end testAnEntryInsideThePackageRootIsAccepted()

	#[DataProvider('outsideProvider')]
	public function testAnEntryThatEscapesThePackageRootIsRefused(string $name): void {
		$this->assertFalse((new ScormEntryName())->staysInside(name: $name));
	}//end testAnEntryThatEscapesThePackageRootIsRefused()
}//end class
