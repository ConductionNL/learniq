<?php

/**
 * The item bank page offers the QTI export the assessment spec describes.
 *
 * The action is manifest configuration: a header action on ItemBankDetail
 * that navigates to the export route with the bank's id, and that route must
 * be a GET route of the app.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/assessment/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * The "Export QTI package" action of the item bank page and the route behind it.
 */
class ItemBankQtiExportActionTest extends TestCase {

	/**
	 * The header actions of the item bank detail page.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function headerActions(): array {
		$json  = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.d/learning.json'), true);
		$pages = array_filter((array)$json['pages'], static fn (array $page): bool => ($page['config']['schema'] ?? '') === 'item-bank' && ($page['type'] ?? '') === 'detail');

		$this->assertCount(1, $pages, 'the item bank detail page must be declared once');

		return (array)array_values($pages)[0]['config']['headerActions'];

	}//end headerActions()

	/**
	 * The page offers one export action that navigates to the export route with the bank's id.
	 *
	 * @return void
	 * @spec   openspec/specs/assessment/spec.md#scenario-a-coordinator-exports-an-item-bank-as-qti
	 */
	public function testTheItemBankPageOffersTheQtiExport(): void {
		$actions = array_values(array_filter($this->headerActions(), static fn (array $action): bool => ($action['label'] ?? '') === 'Export QTI package'));

		$this->assertCount(1, $actions);
		$this->assertSame('navigate', $actions[0]['type']);
		$this->assertSame('/apps/learniq/api/assessment/qti-export?itemBankId=@objectId', $actions[0]['target']);

	}//end testTheItemBankPageOffersTheQtiExport()

	/**
	 * The action's target is a GET route of the app, answered by the export controller.
	 *
	 * @return void
	 * @spec   openspec/specs/assessment/spec.md#scenario-a-coordinator-exports-an-item-bank-as-qti
	 */
	public function testTheExportRouteIsAGetRouteOfTheExportController(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';

		$matches = array_values(array_filter((array)$routes['routes'], static fn (array $route): bool => ($route['url'] ?? '') === '/api/assessment/qti-export'));

		$this->assertCount(1, $matches);
		$this->assertSame('GET', $matches[0]['verb']);
		$this->assertSame('qtiExport#export', $matches[0]['name']);

	}//end testTheExportRouteIsAGetRouteOfTheExportController()
}//end class
