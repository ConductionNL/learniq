<?php

/**
 * Learniq WCAG criteria catalogue tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Accessibility
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/accessibility-evidence/spec.md#requirement-per-criterion-conformance-record
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Accessibility;

use OCA\Learniq\Service\Accessibility\WcagCriteriaCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The fifty WCAG 2.1 A and AA criteria, and the criterion number of a free-text reference.
 */
#[CoversClass(\OCA\Learniq\Service\Accessibility\WcagCriteriaCatalogue::class)]
class WcagCriteriaCatalogueTest extends TestCase {

	/**
	 * The catalogue holds the fifty A and AA criteria, each with a number, level and title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accessibility-evidence/spec.md#requirement-per-criterion-conformance-record
	 */
	public function testItHoldsTheFiftyAAndAaCriteria(): void {
		$criteria = (new WcagCriteriaCatalogue())->all();

		$this->assertCount(50, $criteria);
		$this->assertSame(['criterion' => '1.1.1', 'level' => 'A', 'title' => 'Non-text Content'], $criteria[0]);
		$this->assertSame(['criterion' => '4.1.3', 'level' => 'AA', 'title' => 'Status Messages'], $criteria[49]);

		$numbers = array_column($criteria, 'criterion');
		$this->assertSame(count($numbers), count(array_unique($numbers)), 'no criterion is listed twice');
		foreach ($criteria as $row) {
			$this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $row['criterion']);
			$this->assertContains($row['level'], ['A', 'AA'], $row['criterion']);
			$this->assertNotSame('', $row['title'], $row['criterion']);
		}
	}//end testItHoldsTheFiftyAAndAaCriteria()

	/**
	 * The criteria come in criterion order.
	 *
	 * @return void
	 */
	public function testTheCriteriaAreInCriterionOrder(): void {
		$numbers = array_column((new WcagCriteriaCatalogue())->all(), 'criterion');
		$sorted  = $numbers;
		usort($sorted, 'version_compare');

		$this->assertSame($sorted, $numbers);
	}//end testTheCriteriaAreInCriterionOrder()

	/**
	 * A second read answers the same list.
	 *
	 * @return void
	 */
	public function testASecondReadAnswersTheSameList(): void {
		$catalogue = new WcagCriteriaCatalogue();

		$this->assertSame($catalogue->all(), $catalogue->all());
	}//end testASecondReadAnswersTheSameList()

	/**
	 * References and the criterion number each starts with.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function references(): array {
		return [
			'number and title'      => ['2.1.1 Keyboard', '2.1.1'],
			'number only'           => ['1.4.3', '1.4.3'],
			'leading spaces'        => ['  4.1.2 Name, Role, Value', '4.1.2'],
			'two-digit part'        => ['1.4.10 Reflow', '1.4.10'],
			'title before number'   => ['Keyboard 2.1.1', null],
			'two parts only'        => ['2.1 Keyboard Accessible', null],
			'title only'            => ['Focus Visible', null],
			'empty text'            => ['', null],
			'not a string'          => [211, null],
			'null'                  => [null, null],
		];
	}//end references()

	/**
	 * A free-text reference is compared on the criterion number it starts with.
	 *
	 * @param mixed       $reference The stored reference.
	 * @param string|null $expected  The number read from it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accessibility-evidence/spec.md#requirement-per-criterion-conformance-record
	 */
	#[DataProvider('references')]
	public function testNumberOfReadsTheLeadingCriterionNumber(mixed $reference, ?string $expected): void {
		$this->assertSame($expected, (new WcagCriteriaCatalogue())->numberOf($reference));
	}//end testNumberOfReadsTheLeadingCriterionNumber()
}//end class
