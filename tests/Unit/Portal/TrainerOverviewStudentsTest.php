<?php

/**
 * A workplace trainer's overview shows her students as cards, each with the
 * period of its placement, and no progress figure.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\TrainerSitePages;
use PHPUnit\Framework\TestCase;

/**
 * The scenario "Karin sees her two students", on the trainer contribution and the mbo example set.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
 */
final class TrainerOverviewStudentsTest extends TestCase {

	/**
	 * The overview is her home page and lists her students as cards, titled by
	 * name, with each placement's period looked up on her own placements.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-karin-sees-her-two-students
	 */
	public function testTheOverviewShowsHerStudentsAsCardsWithTheirPeriods(): void {
		$contribution = (new TrainerSitePages())->contribution();
		$collections  = array_column($contribution['collections'], null, 'id');
		$overview     = $contribution['pages'][0];
		self::assertSame(expected: ['poOverview', true], actual: [$overview['id'], $overview['home']]);

		$cards = array_values(
			array_filter(
				$overview['blocks'],
				static fn (array $block): bool => ($block['collection'] ?? '') === 'poLearners'
			)
		);
		self::assertCount(expectedCount: 1, haystack: $cards);
		$card = $cards[0];
		self::assertSame(expected: ['collection', 'cards'], actual: [$card['type'], $card['display']]);
		foreach ($card['titleFields'] as $field) {
			self::assertContains(needle: $field, haystack: $collections['poLearners']['fields'], message: $field);
		}

		$lookups = array_column($card['lookups'], null, 'as');
		self::assertSame(expected: ['periodFrom', 'periodTo'], actual: array_keys($lookups));
		foreach ($lookups as $as => $lookup) {
			self::assertSame(expected: ['poBpvPlacements', 'learnerRef', $as], actual: [$lookup['collection'], $lookup['matchField'], $lookup['valueField']]);
			self::assertContains(needle: $lookup['valueField'], haystack: $collections['poBpvPlacements']['fields']);
		}

		self::assertContains(needle: 'learnerRef', haystack: $collections['poBpvPlacements']['fields']);
		// Her own placements only, and no progress figure: no hours field exists to draw one from.
		self::assertSame(expected: 'practicalTrainerId', actual: $collections['poBpvPlacements']['scopeField']);
		self::assertArrayNotHasKey(key: 'progress', array: $card);
	}//end testTheOverviewShowsHerStudentsAsCardsWithTheirPeriods()

	/**
	 * In the mbo example set the trainer at Bakker Techniek BV has two active
	 * placements, Milan's and Aylin's, each with a period: the two cards.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-karin-sees-her-two-students
	 */
	public function testTheExampleTrainerHasTwoStudentsWithTheirPeriods(): void {
		$objects  = self::objects();
		$trainers = array_values(
			array_filter(
				$objects['praktijkopleider'] ?? [],
				static fn (array $row): bool => ($row['givenName'] ?? '') === 'Petra' && ($row['familyName'] ?? '') === 'Bakker'
			)
		);
		self::assertCount(expectedCount: 1, haystack: $trainers);

		$placements = array_values(
			array_filter(
				$objects['bpv-placement'] ?? [],
				static fn (array $row): bool => ($row['practicalTrainerId'] ?? '') === $trainers[0]['uuid'] && ($row['lifecycle'] ?? '') === 'active'
			)
		);
		$learners = array_column($objects['learner-profile'] ?? [], null, 'uuid');
		$students = [];
		foreach ($placements as $placement) {
			$learner    = $learners[$placement['learnerRef']];
			$students[] = [$learner['givenName'], $placement['periodFrom'], $placement['periodTo']];
		}

		sort($students);
		self::assertSame(
			expected: [['Aylin', '2026-08-24', '2027-07-02'], ['Milan', '2026-08-31', '2027-01-29']],
			actual: $students
		);
	}//end testTheExampleTrainerHasTwoStudentsWithTheirPeriods()

	/**
	 * The mbo example set's objects, by schema slug.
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
}//end class
