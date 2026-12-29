<?php

/**
 * PublicEventIndex: which school events the public index lists and how each item reads.
 *
 * @category Tests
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PublicEventIndex;
use OCA\Learniq\Portal\PublicIndexReads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicEventIndex::class)]
final class PublicEventIndexTest extends TestCase {

	private function index(array $rows): PublicEventIndex {
		$reads = $this->createMock(PublicIndexReads::class);
		$reads->method('rows')->willReturn($rows);
		$reads->method('idOf')->willReturnCallback(static fn (array $row): string => (string)$row['id']);
		$reads->method('word')->willReturnCallback(static fn (string $text): string => '<'.$text.'>');

		return new PublicEventIndex(reads: $reads);
	}//end index()

	private function event(array $extra = []): array {
		return array_merge(
			['id' => 'e1', 'audience' => 'school', 'title' => ' Open day ', 'startsAt' => '2026-10-05T09:00:00+00:00', 'kind' => 'activity'],
			$extra
		);
	}//end event()

	public function testAPublicEventToComeBecomesAnItemWithItsCategory(): void {
		$items = $this->index([$this->event(['description' => ' Come and see '])])->items(namespace: 'school', today: '2026-10-01');

		$this->assertSame(
			[
				[
					'id' => 'event:e1',
					'type' => 'event',
					'kind' => '<Calendar>',
					'title' => 'Open day',
					'date' => '2026-10-05',
					'category' => 'activity',
					'categoryLabel' => '<School activity>',
					'summary' => 'Come and see',
				],
			],
			$items
		);
	}//end testAPublicEventToComeBecomesAnItemWithItsCategory()

	public function testAMultiDayEventNamesItsEndDate(): void {
		$items = $this->index([$this->event(['kind' => 'holiday', 'endsAt' => '2026-10-09T17:00:00+00:00'])])
			->items(namespace: 'school', today: '2026-10-01');

		$this->assertSame('2026-10-09', $items[0]['endDate']);
		$this->assertSame('<Holiday>', $items[0]['categoryLabel']);
		$this->assertArrayNotHasKey('summary', $items[0]);

		$sameDay = $this->index([$this->event(['endsAt' => '2026-10-05T17:00:00+00:00'])])->items(namespace: 'school', today: '2026-10-01');
		$this->assertArrayNotHasKey('endDate', $sameDay[0]);
	}//end testAMultiDayEventNamesItsEndDate()

	public function testOnlyPublicNamedEventsThatHaveNotEndedAreListed(): void {
		$rows = [
			$this->event(['id' => 'internal', 'audience' => 'staff']),
			$this->event(['id' => 'untitled', 'title' => '   ']),
			$this->event(['id' => 'nostart', 'startsAt' => '']),
			$this->event(['id' => 'past', 'startsAt' => '2026-09-01T09:00:00+00:00']),
			$this->event(['id' => 'running', 'startsAt' => '2026-09-30T09:00:00+00:00', 'endsAt' => '2026-10-01T10:00:00+00:00']),
			$this->event(['id' => 'today', 'startsAt' => '2026-10-01T09:00:00+00:00']),
		];

		$ids = array_column($this->index($rows)->items(namespace: 'school', today: '2026-10-01'), 'id');

		$this->assertSame(['event:running', 'event:today'], $ids);
	}//end testOnlyPublicNamedEventsThatHaveNotEndedAreListed()

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function categories(): array {
		return [
			'holiday' => ['holiday', 'holiday'],
			'study day' => ['study-day', 'day-off'],
			'day off' => ['day-off', 'day-off'],
			'parent evening' => ['parent-evening', 'parent-evening'],
			'anything else' => ['excursion', 'activity'],
			'empty' => ['', 'activity'],
		];
	}//end categories()

	#[DataProvider('categories')]
	public function testAKindMapsToOneOfFourCategories(string $kind, string $category): void {
		$this->assertSame($category, PublicEventIndex::categoryOf(kind: $kind));
	}//end testAKindMapsToOneOfFourCategories()
}//end class
