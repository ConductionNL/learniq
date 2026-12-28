<?php

/**
 * Tests for HourWeekCopies: the readable label of a week of hours.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\HourWeekCopies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\HourWeekCopies::class)]
class HourWeekCopiesTest extends TestCase {

	/**
	 * A week that is not written as an ISO week, or a week number past 53,
	 * has no label; a week across two months names both.
	 *
	 * @return void
	 */
	public function testOnlyAnIsoWeekHasALabel(): void {
		$copies = new HourWeekCopies(rows: static fn (string $schema, mixed $id): ?array => null, names: static fn (?array $profile): ?string => null);

		self::assertNull($copies->label(isoWeek: 41));
		self::assertNull($copies->label(isoWeek: '2026-41'));
		self::assertNull($copies->label(isoWeek: '2026-W54'));
		self::assertSame('28 september tot en met 2 oktober', $copies->label(isoWeek: '2026-W40'));
	}//end testOnlyAnIsoWeekHasALabel()
}//end class
