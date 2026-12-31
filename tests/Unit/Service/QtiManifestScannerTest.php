<?php

/**
 * Learniq QtiManifestScanner tests.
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

use OCA\Learniq\Service\QtiManifestScanner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Package type detection and item path collection, including the path traversal guard.
 */
#[CoversClass(QtiManifestScanner::class)]
class QtiManifestScannerTest extends TestCase {

	private string $dir;

	private QtiManifestScanner $scanner;

	protected function setUp(): void {
		$this->scanner = new QtiManifestScanner();
		$this->dir = sys_get_temp_dir() . '/qti-scan-' . bin2hex(random_bytes(6));
		mkdir($this->dir, 0777, true);
	}

	protected function tearDown(): void {
		foreach (glob($this->dir . '/{,*/}*', GLOB_BRACE) ?: [] as $path) {
			if (is_file($path) === true) {
				unlink($path);
			}
		}

		foreach (glob($this->dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
			rmdir($sub);
		}

		rmdir($this->dir);
	}

	private function write(string $name, string $content): string {
		$path = $this->dir . '/' . $name;
		if (is_dir(dirname($path)) === false) {
			mkdir(dirname($path), 0777, true);
		}

		file_put_contents($path, $content);

		return $path;
	}

	private function manifest(string $resources, string $schema = 'imsqti_v2p1'): string {
		return '<?xml version="1.0"?><manifest xmlns="http://www.imsglobal.org/xsd/imscp_v1p1">'
			. '<metadata><schema>' . $schema . '</schema></metadata><resources>' . $resources . '</resources></manifest>';
	}

	public function testDetectsUnknownWithoutManifest(): void {
		$this->assertSame('unknown', $this->scanner->detectPackageType($this->dir));
	}

	public function testDetectsUnknownForUnrecognisedManifest(): void {
		$this->write('imsmanifest.xml', '<manifest>nothing</manifest>');
		$this->assertSame('unknown', $this->scanner->detectPackageType($this->dir));
	}

	public function testDetectsQti3Qti2AndCommonCartridge(): void {
		$this->write('imsmanifest.xml', '<m>imsqtiasi_v3p0</m>');
		$this->assertSame('qti3', $this->scanner->detectPackageType($this->dir));

		$this->write('imsmanifest.xml', '<m>imsqti_v2p1</m>');
		$this->assertSame('qti2', $this->scanner->detectPackageType($this->dir));

		$this->write('imsmanifest.xml', '<m>imscc_xmlv1p1</m>');
		$this->assertSame('cc', $this->scanner->detectPackageType($this->dir));

		$this->write('imsmanifest.xml', '<m>http://www.imsglobal.org/xsd/imsqtiasi_v3p0</m>');
		$this->assertSame('qti3', $this->scanner->detectPackageType($this->dir));
	}

	public function testCollectsDeclaredItemPathsOnly(): void {
		$item = $this->write('items/q1.xml', '<assessmentItem/>');
		$this->write('other.xml', '<x/>');
		$this->write('imsmanifest.xml', $this->manifest(
			'<resource type="imsqti_item_xmlv2p1" href="items/q1.xml"/>'
			. '<resource type="webcontent" href="other.xml"/>'
		));

		$paths = $this->scanner->collectItemPaths($this->dir, 'qti2');

		$this->assertSame([realpath($item)], $paths);
	}

	public function testHrefFallsBackToFirstFileChild(): void {
		$item = $this->write('q2.xml', '<assessmentItem/>');
		$this->write('imsmanifest.xml', $this->manifest(
			'<resource type="imsqti_test_xmlv2p1"><file href="q2.xml"/></resource>'
		));

		$this->assertSame([realpath($item)], $this->scanner->collectItemPaths($this->dir, 'qti2'));
	}

	public function testCommonCartridgeAcceptsAnyQtiResourceType(): void {
		$item = $this->write('cc.xml', '<item/>');
		$this->write('imsmanifest.xml', $this->manifest(
			'<resource type="associatedcontent/imscc_xmlv1p1/imsqti_xmlv1p2" href="cc.xml"/>'
		));

		$this->assertSame([realpath($item)], $this->scanner->collectItemPaths($this->dir, 'cc'));
		$this->assertSame([], $this->scanner->collectItemPaths($this->dir, 'qti2'));
	}

	public function testRejectsHrefEscapingTheExtractionDirectory(): void {
		$outside = sys_get_temp_dir() . '/qti-outside-' . bin2hex(random_bytes(4)) . '.xml';
		file_put_contents($outside, '<assessmentItem/>');
		$this->write('imsmanifest.xml', $this->manifest(
			'<resource type="imsqti_item_xmlv2p1" href="../' . basename($outside) . '"/>'
		));

		$paths = $this->scanner->collectItemPaths($this->dir, 'qti2');
		unlink($outside);

		$this->assertSame([], $paths);
	}

	public function testSkipsMissingFilesAndEmptyHrefs(): void {
		$this->write('imsmanifest.xml', $this->manifest(
			'<resource type="imsqti_item_xmlv2p1" href="gone.xml"/><resource type="imsqti_item_xmlv2p1"/>'
		));

		$this->assertSame([], $this->scanner->collectItemPaths($this->dir, 'qti2'));
	}

	public function testFallsBackToScanningRootXmlForAssessmentItems(): void {
		$item = $this->write('item.xml', '<assessmentItem/>');
		$this->write('plain.xml', '<other/>');
		$this->write('imsmanifest.xml', $this->manifest(''));

		$this->assertSame([$item], $this->scanner->collectItemPaths($this->dir, 'qti2'));
	}

	public function testInvalidManifestYieldsNoPaths(): void {
		$this->write('imsmanifest.xml', '<not-closed');
		$previous = libxml_use_internal_errors(true);
		$paths = $this->scanner->collectItemPaths($this->dir, 'qti2');
		libxml_use_internal_errors($previous);

		$this->assertSame([], $paths);
	}

	public function testWithoutManifestNestedXmlIsGlobbed(): void {
		$nested = $this->write('sub/a.xml', '<x/>');

		$this->assertSame([$nested], $this->scanner->collectItemPaths($this->dir, 'unknown'));
	}
}
