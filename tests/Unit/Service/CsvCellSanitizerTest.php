<?php

/**
 * Learniq CsvCellSanitizer: formula-leading cells are neutralised.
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CsvCellSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every formula trigger gets a leading tab; other cells pass unchanged.
 */
#[CoversClass(\OCA\Learniq\Service\CsvCellSanitizer::class)]
class CsvCellSanitizerTest extends TestCase {

	/**
	 * A cell starting with =, +, -, @, tab or carriage return is prefixed with a tab.
	 *
	 * @return void
	 */
	public function testFormulaTriggersArePrefixed(): void {
		$sanitizer = new CsvCellSanitizer();

		foreach (['=SUM(A1)', '+31 6', '-1', '@cmd', "\tx", "\rx"] as $cell) {
			self::assertSame("\t" . $cell, $sanitizer->sanitize($cell), json_encode($cell));
		}
	}//end testFormulaTriggersArePrefixed()

	/**
	 * Plain and empty cells pass unchanged.
	 *
	 * @return void
	 */
	public function testPlainCellsPassUnchanged(): void {
		$sanitizer = new CsvCellSanitizer();

		self::assertSame('', $sanitizer->sanitize(''));
		self::assertSame('Anna 7,5', $sanitizer->sanitize('Anna 7,5'));
		self::assertSame(' =x', $sanitizer->sanitize(' =x'));
	}//end testPlainCellsPassUnchanged()
}//end class
