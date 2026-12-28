<?php

/**
 * Tests for SharedPortfolioScope: which portfolio a share covers as a whole.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/eportfolio/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SharedPortfolioScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SharedPortfolioScope.
 */
#[CoversClass(\OCA\Learniq\Service\SharedPortfolioScope::class)]
class SharedPortfolioScopeTest extends TestCase {

	/**
	 * A share that names entries covers no whole portfolio.
	 *
	 * @return void
	 */
	public function testShareWithEntriesCoversNoWholePortfolio(): void {
		$scope = new SharedPortfolioScope();

		$this->assertNull($scope->wholePortfolioOf(['portfolioId' => 'p-1', 'entryIds' => ['e-1']]));
	}//end testShareWithEntriesCoversNoWholePortfolio()

	/**
	 * A share without entries covers the portfolio it names, trimmed.
	 *
	 * @return void
	 */
	public function testShareWithoutEntriesCoversTheTrimmedPortfolio(): void {
		$scope = new SharedPortfolioScope();

		$this->assertSame('p-1', $scope->wholePortfolioOf(['portfolioId' => '  p-1 ']));
		$this->assertSame('p-1', $scope->wholePortfolioOf(['portfolioId' => 'p-1', 'entryIds' => []]));
		$this->assertSame('p-1', $scope->wholePortfolioOf(['portfolioId' => 'p-1', 'entryIds' => 'x']));
	}//end testShareWithoutEntriesCoversTheTrimmedPortfolio()

	/**
	 * A missing, blank or non-string portfolio id yields null.
	 *
	 * @return void
	 */
	public function testMissingBlankOrNonStringPortfolioIdYieldsNull(): void {
		$scope = new SharedPortfolioScope();

		$this->assertNull($scope->wholePortfolioOf([]));
		$this->assertNull($scope->wholePortfolioOf(['portfolioId' => '   ']));
		$this->assertNull($scope->wholePortfolioOf(['portfolioId' => 42]));
	}//end testMissingBlankOrNonStringPortfolioIdYieldsNull()
}//end class
