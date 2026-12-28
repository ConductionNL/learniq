<?php

/**
 * Tests for PaperQuery: the schema and filters a portal paper is read with.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PaperQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PaperQuery.
 */
#[CoversClass(\OCA\Learniq\Portal\PaperQuery::class)]
class PaperQueryTest extends TestCase {

	/**
	 * A query with every filter filled in is complete.
	 *
	 * @return void
	 */
	public function testCompleteWhenNoFilterIsEmpty(): void {
		$query = new PaperQuery(schema: 'paper', filters: ['learnerRef' => 'l-1', 'year' => '2026']);

		self::assertTrue($query->isComplete());
	}//end testCompleteWhenNoFilterIsEmpty()

	/**
	 * One empty filter value makes the query incomplete.
	 *
	 * @return void
	 */
	public function testIncompleteWhenAFilterIsEmpty(): void {
		$query = new PaperQuery(schema: 'paper', filters: ['learnerRef' => 'l-1', 'year' => '']);

		self::assertFalse($query->isComplete());
	}//end testIncompleteWhenAFilterIsEmpty()

	/**
	 * A row matches when every filtered field holds the filter's value, in order.
	 *
	 * @return void
	 */
	public function testMatchesRowWithEqualValues(): void {
		$query = new PaperQuery(schema: 'paper', filters: ['learnerRef' => 'l-1', 'year' => '2026']);

		self::assertTrue($query->matches(['learnerRef' => 'l-1', 'year' => '2026', 'extra' => 'x']));
	}//end testMatchesRowWithEqualValues()

	/**
	 * A differing value, or a missing field, does not match.
	 *
	 * @return void
	 */
	public function testDoesNotMatchADifferingOrMissingField(): void {
		$query = new PaperQuery(schema: 'paper', filters: ['learnerRef' => 'l-1', 'year' => '2026']);

		self::assertFalse($query->matches(['learnerRef' => 'l-2', 'year' => '2026']));
		self::assertFalse($query->matches(['learnerRef' => 'l-1']));
		self::assertFalse($query->matches([]));
	}//end testDoesNotMatchADifferingOrMissingField()

	/**
	 * Matching is strict: a number is not the string the filter holds.
	 *
	 * @return void
	 */
	public function testMatchingIsStrictAboutTypes(): void {
		$query = new PaperQuery(schema: 'paper', filters: ['year' => '2026']);

		self::assertFalse($query->matches(['year' => 2026]));
	}//end testMatchingIsStrictAboutTypes()
}//end class
