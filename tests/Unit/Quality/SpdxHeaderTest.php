<?php

/**
 * Every PHP file under lib/ names its licence with an SPDX identifier.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/platform-properties/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Quality;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The SPDX gate of the unit suite: a lib/ file without the identifier fails it.
 */
class SpdxHeaderTest extends TestCase {

	/**
	 * Whether a PHP source names the EUPL-1.2 with an SPDX identifier in its header.
	 *
	 * @param string $source The file's contents.
	 *
	 * @return bool
	 */
	private static function hasSpdx(string $source): bool {
		$header = substr($source, 0, (int)(strpos($source, "\nnamespace ") ?: strlen($source)));

		return preg_match('/SPDX-License-Identifier:\s*EUPL-1\.2\b/', $header) === 1;
	}//end hasSpdx()

	/**
	 * The gate refuses a file without the identifier, accepts one with it,
	 * and every file under lib/ passes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-properties/spec.md#scenario-a-php-file-without-a-licence-header
	 */
	public function testAPhpFileWithoutALicenceHeaderFailsTheGate(): void {
		self::assertFalse(self::hasSpdx("<?php\n\ndeclare(strict_types=1);\n\nnamespace OCA\\Learniq\\Service;\n\nclass NoHeader {}\n"));
		self::assertFalse(self::hasSpdx("<?php\n\nnamespace OCA\\Learniq\\Service;\n\n// SPDX-License-Identifier: EUPL-1.2 in the body is not a header.\n"));
		self::assertTrue(self::hasSpdx("<?php\n\n/**\n * SPDX-License-Identifier: EUPL-1.2\n */\n\nnamespace OCA\\Learniq\\Service;\n"));

		$root = dirname(__DIR__, 3) . '/lib';
		$missing = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && self::hasSpdx((string)file_get_contents($file->getPathname())) === false) {
				$missing[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		self::assertSame([], $missing, 'lib/ files without an SPDX identifier in their header');
	}//end testAPhpFileWithoutALicenceHeaderFailsTheGate()
}//end class
