<?php

/**
 * Learniq Today tiles per role test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\FirstTodayProbe;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\FirstTodayRules;
use OCA\Learniq\Service\Today\TodayContext;
use OCA\Learniq\Service\Today\TodayTiles;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which roles have tiles, and what a tile answers when it counts.
 */
#[CoversClass(\OCA\Learniq\Service\Today\TodayTiles::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayCountFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayRules::class)]
class TodayTilesRolesTest extends TestCase {

	/**
	 * The tiles over a reader answering the given rows for every read.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows every read answers.
	 *
	 * @return TodayTiles
	 */
	private function tiles(array $rows=[]): TodayTiles {
		$reader = $this->createMock(FirstTodayReader::class);
		$reader->method('rows')->willReturn($rows);

		return new TodayTiles(reader: $reader, probe: $this->createMock(FirstTodayProbe::class));
	}//end tiles()

	/**
	 * A context for a user at a fixed time.
	 *
	 * @return TodayContext
	 */
	private function context(): TodayContext {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('daan');

		return new TodayContext(
			user: $user,
			now: new DateTimeImmutable('2026-10-05T09:05:00', new DateTimeZone('Europe/Amsterdam'))
		);
	}//end context()

	/**
	 * Every role in the table has tiles; no role, an unknown role and an empty role have none.
	 *
	 * @return void
	 */
	public function testOnlyTheRolesInTheTableHaveTiles(): void {
		$tiles = $this->tiles();

		foreach (array_keys(TodayTiles::TILES) as $role) {
			$this->assertTrue($tiles->hasTiles($role), (string)$role);
		}

		$this->assertFalse($tiles->hasTiles(null));
		$this->assertFalse($tiles->hasTiles(''));
		$this->assertFalse($tiles->hasTiles('janitor'));
	}//end testOnlyTheRolesInTheTableHaveTiles()

	/**
	 * The head's tiles come out in the declared order, one per tile id.
	 *
	 * @return void
	 */
	public function testTheHeadsTilesComeInTheDeclaredOrder(): void {
		$tiles = $this->tiles()->forRole(FirstTodayRules::ROLE_HEAD, $this->context());

		$this->assertSame(TodayTiles::TILES[FirstTodayRules::ROLE_HEAD], array_column($tiles, 'id'));
	}//end testTheHeadsTilesComeInTheDeclaredOrder()

	/**
	 * The leave tile counts the requests waiting for a decision.
	 *
	 * @return void
	 */
	public function testTheLeaveTileCountsTheSubmittedRequests(): void {
		$tiles = $this->tiles([['id' => 'a'], ['id' => 'b'], ['id' => 'c']])->forRole(
			FirstTodayRules::ROLE_HEAD,
			$this->context()
		);

		$leave = array_values(array_filter($tiles, static fn (array $tile): bool => $tile['id'] === TodayTiles::LEAVE_TO_DECIDE));
		$this->assertCount(1, $leave);
		$this->assertSame(3, $leave[0]['count']);
	}//end testTheLeaveTileCountsTheSubmittedRequests()

	/**
	 * A role without tiles answers an empty list.
	 *
	 * @return void
	 */
	public function testARoleWithoutTilesAnswersAnEmptyList(): void {
		$this->assertSame([], $this->tiles()->forRole('janitor', $this->context()));
	}//end testARoleWithoutTilesAnswersAnEmptyList()
}//end class
