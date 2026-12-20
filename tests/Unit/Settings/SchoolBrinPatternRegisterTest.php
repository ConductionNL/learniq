<?php

/**
 * Register test for the School.brin pattern.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 * @spec openspec/specs/school-structure/spec.md#scenario-an-out-of-pattern-brin-is-rejected
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the BRIN pattern OpenRegister validates a School write against.
 */
class SchoolBrinPatternRegisterTest extends TestCase {

	/**
	 * The pattern the register declares on School.brin, as a PCRE.
	 *
	 * @return string
	 */
	private function pattern(): string {
		$file = (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json');
		$config = json_decode(json: $file, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		$declared = $config['components']['schemas']['School']['properties']['brin']['pattern'];

		return '/' . $declared . '/';
	}//end pattern()

	/**
	 * Two digits plus two alphanumerics pass.
	 *
	 * @return void
	 */
	public function testAWellFormedBrinPasses(): void {
		self::assertSame(expected: 1, actual: preg_match(pattern: $this->pattern(), subject: '02VG'));
		self::assertSame(expected: 1, actual: preg_match(pattern: $this->pattern(), subject: '18a7'));
	}//end testAWellFormedBrinPasses()

	/**
	 * Anything outside the pattern is refused by the declared constraint.
	 *
	 * @return void
	 */
	public function testAnOutOfPatternBrinIsRejected(): void {
		foreach (['VG02', '2VG', '02VGX', '02 V', '02V-', ''] as $value) {
			self::assertSame(expected: 0, actual: preg_match(pattern: $this->pattern(), subject: $value), message: $value);
		}
	}//end testAnOutOfPatternBrinIsRejected()
}//end class
