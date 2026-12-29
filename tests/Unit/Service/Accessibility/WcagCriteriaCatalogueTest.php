<?php

/**
 * Unit tests for WcagCriteriaCatalogue
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Accessibility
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Accessibility;

use OCA\Learniq\Service\Accessibility\WcagCriteriaCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The WCAG 2.1 A and AA criteria the accessibility statement is checked against.
 */
#[CoversClass(WcagCriteriaCatalogue::class)]
class WcagCriteriaCatalogueTest extends TestCase {

	/**
	 * Every criterion carries a dotted number, a level A or AA and a title.
	 *
	 * @return void
	 */
	public function testAllReturnsWellFormedCriteria(): void {
		$criteria = (new WcagCriteriaCatalogue())->all();

		self::assertNotEmpty($criteria);
		$numbers = [];
		foreach ($criteria as $criterion) {
			self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $criterion['criterion']);
			self::assertContains($criterion['level'], ['A', 'AA']);
			self::assertNotSame('', $criterion['title']);
			$numbers[] = $criterion['criterion'];
		}

		self::assertSame(array_unique($numbers), $numbers, 'a criterion is listed once');
		self::assertContains('1.1.1', $numbers);
		self::assertContains('4.1.2', $numbers);
	}//end testAllReturnsWellFormedCriteria()

	/**
	 * A second read returns the same list.
	 *
	 * @return void
	 */
	public function testAllIsStableAcrossCalls(): void {
		$catalogue = new WcagCriteriaCatalogue();

		self::assertSame($catalogue->all(), $catalogue->all());
	}//end testAllIsStableAcrossCalls()

	/**
	 * References the number is read from, and those it is not.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function references(): array {
		return [
			'bare number' => ['1.4.3', '1.4.3'],
			'number with title' => ['2.4.7 Focus Visible', '2.4.7'],
			'leading whitespace' => ['  3.3.2 Labels or Instructions', '3.3.2'],
			'two-part number' => ['1.4', null],
			'not a number' => ['Focus Visible', null],
			'number not at the start' => ['see 1.4.3', null],
			'not a string' => [143, null],
			'null' => [null, null],
		];
	}//end references()

	/**
	 * The criterion number is read from the start of a reference.
	 *
	 * @param mixed       $reference The reference.
	 * @param string|null $expected  The number.
	 *
	 * @return void
	 */
	#[DataProvider('references')]
	public function testNumberOf(mixed $reference, ?string $expected): void {
		self::assertSame($expected, (new WcagCriteriaCatalogue())->numberOf(reference: $reference));
	}//end testNumberOf()
}//end class
