<?php

/**
 * Milan's placement in the vocational college example set reads as the
 * placement page promises: the agreements name his work days and the crebo,
 * and his work processes list B1-K1-W1 with its hours and his estimate in
 * words.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-placement-page-shows-the-agreements-and-the-work-processes
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalValueLabels;
use PHPUnit\Framework\TestCase;

/**
 * The example data behind the scenario "Milan's placement".
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-placement-page-shows-the-agreements-and-the-work-processes
 */
final class MilanPlacementExampleTest extends TestCase {

	/**
	 * Milan de Groot's learner reference in the mbo example set.
	 *
	 * @var string
	 */
	private const MILAN = 'ee03000c-0000-4000-8000-000000000251';

	/**
	 * The agreements name his work days and the crebo, and his work processes
	 * on that placement list B1-K1-W1 "Bereidt het werk voor", 14 hours, "Goed".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-milan-s-placement
	 */
	public function testMilansPlacementNamesItsAgreementsAndWorkProcesses(): void {
		$objects    = self::objects();
		$placements = array_values(
			array_filter(
				$objects['bpv-placement'] ?? [],
				static fn (array $row): bool => ($row['learnerRef'] ?? '') === self::MILAN && ($row['trainingCompanyName'] ?? '') === 'Bakker Techniek BV'
			)
		);
		self::assertCount(expectedCount: 1, haystack: $placements, message: "Milan's placement at Bakker Techniek BV");
		$placement = $placements[0];
		self::assertSame(expected: 'Maandag tot en met woensdag, 08.00 tot 16.30 uur', actual: $placement['workdaysLabel']);
		self::assertSame(expected: '25743', actual: $placement['crebo']);

		$processes = array_values(
			array_filter(
				$objects['werkproces-progress'] ?? [],
				static fn (array $row): bool => ($row['learnerRef'] ?? '') === self::MILAN && ($row['bpvPlacementId'] ?? '') === $placement['uuid']
			)
		);
		$byCode = array_column($processes, null, 'werkprocesCode');
		self::assertArrayHasKey(key: 'B1-K1-W1', array: $byCode);
		$first = $byCode['B1-K1-W1'];
		self::assertSame(expected: ['Bereidt het werk voor', 14], actual: [$first['werkprocesLabel'], $first['hoursSpent']]);

		// His estimate reads in words, and in Dutch as "Goed"; the headings read "Afspraken" and "Werkprocessen".
		$word = PortalValueLabels::SELF_ASSESSMENT[$first['selfAssessment']];
		$dutch = self::dutch();
		self::assertSame(expected: 'Goed', actual: $dutch[$word]);
		self::assertSame(expected: ['Afspraken', 'Werkprocessen'], actual: [$dutch['Agreements'], $dutch['Work processes']]);
	}//end testMilansPlacementNamesItsAgreementsAndWorkProcesses()

	/**
	 * The example set's objects, by schema slug.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function objects(): array {
		$set   = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/profiles/mbo.json'), true);
		$found = [];
		self::collect(node: $set, found: $found);

		return $found;
	}//end objects()

	/**
	 * Collect every object that names its schema in `@self`.
	 *
	 * @param mixed                                     $node  A node of the set.
	 * @param array<string, list<array<string, mixed>>> $found The objects so far.
	 *
	 * @return void
	 */
	private static function collect(mixed $node, array &$found): void {
		if (is_array($node) === false) {
			return;
		}

		if (isset($node['@self']['schema']) === true && is_string($node['@self']['schema']) === true) {
			$found[$node['@self']['schema']][] = $node;
		}

		foreach ($node as $child) {
			self::collect(node: $child, found: $found);
		}
	}//end collect()

	/**
	 * The Dutch catalogue.
	 *
	 * @return array<string, string>
	 */
	private static function dutch(): array {
		$catalogue = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true);

		return $catalogue['translations'];
	}//end dutch()
}//end class
