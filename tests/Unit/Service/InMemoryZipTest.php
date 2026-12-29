<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\InMemoryZip;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * InMemoryZip packs named file contents into a ZIP archive and returns its bytes.
 */
#[CoversClass(\OCA\Learniq\Service\InMemoryZip::class)]
class InMemoryZipTest extends TestCase {

	/**
	 * Read an archive back from its bytes.
	 *
	 * @param string $bytes The archive bytes.
	 *
	 * @return array<string, string> Archive-relative path to content.
	 */
	private function unpack(string $bytes): array {
		$path = tempnam(sys_get_temp_dir(), 'imzt');
		file_put_contents($path, $bytes);

		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));

		$out = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name       = (string)$zip->getNameIndex($i);
			$out[$name] = (string)$zip->getFromIndex($i);
		}

		$zip->close();
		unlink($path);

		return $out;
	}

	/**
	 * Every file given comes back out of the archive with its content.
	 *
	 * @return void
	 */
	public function testTheArchiveHoldsEveryFileWithItsContent(): void {
		$files = [
			'imsmanifest.xml'   => '<manifest/>',
			'content/page1.html' => '<p>Hello</p>',
			'content/empty.txt'  => '',
		];

		$bytes = (new InMemoryZip('imzt'))->build($files);

		$this->assertSame($files, $this->unpack($bytes));
	}

	/**
	 * The bytes are a ZIP archive: they start with the local file header signature.
	 *
	 * @return void
	 */
	public function testTheBytesAreAZipArchive(): void {
		$bytes = (new InMemoryZip('imzt'))->build(['a.txt' => 'a']);

		$this->assertSame("PK\x03\x04", substr($bytes, 0, 4));
	}

	/**
	 * Building twice leaves no temporary file behind and does not mix the archives.
	 *
	 * @return void
	 */
	public function testTwoBuildsStayApartAndLeaveNoTemporaryFile(): void {
		$prefix = 'imzleak' . bin2hex(random_bytes(3));
		$zip    = new InMemoryZip($prefix);

		$first  = $zip->build(['one.txt' => '1']);
		$second = $zip->build(['two.txt' => '2']);

		$this->assertSame(['one.txt' => '1'], $this->unpack($first));
		$this->assertSame(['two.txt' => '2'], $this->unpack($second));
		$this->assertSame([], glob(sys_get_temp_dir() . '/' . $prefix . '*'));
	}
}
