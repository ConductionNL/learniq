<?php

/**
 * The guardian's absence reports read newest first (portal-contribution spec).
 *
 * The absence page lists every report of every child on one page, and the
 * order is declared on the block: the report's first day, latest first. These
 * tests read the page the contribution declares, so a block that loses its
 * sort, sorts the other way or sorts on another date fails them.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-absence-page-shows-the-form-and-only-the-latest-reports
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentSitePages;
use PHPUnit\Framework\TestCase;

/**
 * The order of the guardian's absence reports.
 */
class GuardianAbsenceListOrderTest extends TestCase {

	/**
	 * The block that lists the reports.
	 *
	 * @return array<string, mixed>
	 */
	private function reportsBlock(): array {
		$blocks = (new ParentSitePages())->absencePage()['blocks'];
		$found  = array_values(
			array_filter(
				$blocks,
				static fn (array $block): bool => ($block['collection'] ?? '') === 'parentExcuseRequests'
			)
		);

		self::assertCount(1, $found, 'the page lists the reports once');

		return $found[0];

	}//end reportsBlock()

	/**
	 * The reports are sorted on their first day, latest first, so 5 October comes before 2 October.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-four-absences
	 */
	public function testTheReportsAreSortedOnTheirFirstDayLatestFirst(): void {
		$block = $this->reportsBlock();

		self::assertSame(['field' => 'dateFrom', 'direction' => 'desc'], $block['sort']);
		self::assertSame('dateFrom', $block['dateField'], 'the date tile shows the day the list sorts on');
		self::assertSame('rows', $block['display']);

	}//end testTheReportsAreSortedOnTheirFirstDayLatestFirst()

	/**
	 * One page serves every child, so the list is not scoped to one record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-four-absences
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-only-the-latest-three
	 */
	public function testOnePageListsTheReportsOfEveryChild(): void {
		$page = (new ParentSitePages())->absencePage();

		self::assertArrayNotHasKey('perRecord', $page);
		self::assertArrayNotHasKey('limit', $this->reportsBlock(), 'no cut-off: the page shows every report');

	}//end testOnePageListsTheReportsOfEveryChild()

}//end class
