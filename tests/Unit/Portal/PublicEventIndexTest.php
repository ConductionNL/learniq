<?php

/**
 * The calendar items of the public index.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-school-offers-its-portal-an-index-of-its-public-courses-programmes-and-school-days
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PublicEventIndex;
use OCA\Learniq\Portal\PublicIndexReads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Portal\PublicEventIndex::class)]
class PublicEventIndexTest extends TestCase {

	/**
	 * An index over the given school events, with words returned as written.
	 *
	 * @param array<int, array<string, mixed>> $events The school-event rows.
	 *
	 * @return PublicEventIndex
	 */
	private function indexOver(array $events): PublicEventIndex {
		$reads = $this->createMock(originalClassName: PublicIndexReads::class);
		$reads->method('rows')->willReturnCallback(
			static fn (string $schema): array => match ($schema) {
				'school-event' => $events,
				default => [],
			}
		);
		$reads->method('idOf')->willReturnCallback(static fn (array $row): string => (string)$row['id']);
		$reads->method('word')->willReturnCallback(static fn (string $text): string => $text);

		return new PublicEventIndex($reads);
	}//end indexOver()

	/**
	 * Only titled, whole-school days that are not over make it into the index.
	 *
	 * @return void
	 */
	public function testOnlyPublicTitledDaysToComeAreListed(): void {
		$index = $this->indexOver(
			[
				['id' => 'ok', 'audience' => 'school', 'title' => 'Open day', 'startsAt' => '2026-12-10T09:00:00'],
				['id' => 'staff', 'audience' => 'staff', 'title' => 'Staff day', 'startsAt' => '2026-12-10T09:00:00'],
				['id' => 'untitled', 'audience' => 'school', 'title' => '  ', 'startsAt' => '2026-12-10T09:00:00'],
				['id' => 'no-start', 'audience' => 'school', 'title' => 'No start'],
				['id' => 'over', 'audience' => 'school', 'title' => 'Over', 'startsAt' => '2026-12-01T09:00:00'],
				['id' => 'today', 'audience' => 'school', 'title' => 'Today', 'startsAt' => '2026-12-05T09:00:00'],
			]
		);

		$ids = array_column($index->items('', '2026-12-05'), 'id');

		$this->assertSame(['event:ok', 'event:today'], $ids);
	}//end testOnlyPublicTitledDaysToComeAreListed()

	/**
	 * A multi-day event still running today is listed; its end date is shown when it differs from its start.
	 *
	 * @return void
	 */
	public function testARunningEventIsListedWithItsEndDate(): void {
		$index = $this->indexOver(
			[
				['id' => 'camp', 'audience' => 'school', 'title' => ' Camp ', 'startsAt' => '2026-12-01T09:00:00', 'endsAt' => '2026-12-07T16:00:00'],
				['id' => 'oneday', 'audience' => 'school', 'title' => 'One day', 'startsAt' => '2026-12-06T09:00:00', 'endsAt' => '2026-12-06T16:00:00'],
			]
		);

		$items = $index->items('', '2026-12-05');

		$this->assertCount(2, $items);
		$this->assertSame('Camp', $items[0]['title']);
		$this->assertSame('2026-12-01', $items[0]['date']);
		$this->assertSame('2026-12-07', $items[0]['endDate']);
		$this->assertSame('event', $items[0]['type']);
		$this->assertSame('Calendar', $items[0]['kind']);
		$this->assertArrayNotHasKey('endDate', $items[1], 'A one-day event has no end date.');
	}//end testARunningEventIsListedWithItsEndDate()

	/**
	 * The summary is the trimmed description and is left out when empty.
	 *
	 * @return void
	 */
	public function testTheSummaryIsTheTrimmedDescription(): void {
		$index = $this->indexOver(
			[
				['id' => 'a', 'audience' => 'school', 'title' => 'A', 'startsAt' => '2026-12-10', 'description' => '  Bring lunch  '],
				['id' => 'b', 'audience' => 'school', 'title' => 'B', 'startsAt' => '2026-12-10', 'description' => '   '],
			]
		);

		$items = $index->items('', '2026-12-05');

		$this->assertSame('Bring lunch', $items[0]['summary']);
		$this->assertArrayNotHasKey('summary', $items[1]);
	}//end testTheSummaryIsTheTrimmedDescription()

	/**
	 * Each kind of day maps to its calendar category.
	 *
	 * @return void
	 */
	public function testAKindMapsToACategory(): void {
		$this->assertSame('holiday', PublicEventIndex::categoryOf('holiday'));
		$this->assertSame('day-off', PublicEventIndex::categoryOf('study-day'));
		$this->assertSame('day-off', PublicEventIndex::categoryOf('day-off'));
		$this->assertSame('parent-evening', PublicEventIndex::categoryOf('parent-evening'));
		$this->assertSame('activity', PublicEventIndex::categoryOf('excursion'));
		$this->assertSame('activity', PublicEventIndex::categoryOf(''));
	}//end testAKindMapsToACategory()

	/**
	 * The item carries the category and its label in the portal's words.
	 *
	 * @return void
	 */
	public function testTheItemCarriesTheCategoryLabel(): void {
		$index = $this->indexOver(
			[
				['id' => 'h', 'audience' => 'school', 'title' => 'H', 'startsAt' => '2026-12-10', 'kind' => 'holiday'],
				['id' => 'd', 'audience' => 'school', 'title' => 'D', 'startsAt' => '2026-12-10', 'kind' => 'study-day'],
				['id' => 'p', 'audience' => 'school', 'title' => 'P', 'startsAt' => '2026-12-10', 'kind' => 'parent-evening'],
				['id' => 'x', 'audience' => 'school', 'title' => 'X', 'startsAt' => '2026-12-10'],
			]
		);

		$items = $index->items('', '2026-12-05');

		$this->assertSame(['holiday', 'day-off', 'parent-evening', 'activity'], array_column($items, 'category'));
		$this->assertSame(
			['Holiday', 'Study day or day off', 'Parent evening', 'School activity'],
			array_column($items, 'categoryLabel')
		);
	}//end testTheItemCarriesTheCategoryLabel()
}//end class
