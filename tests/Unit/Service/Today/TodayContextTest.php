<?php

/**
 * Unit tests for TodayContext.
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
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The user and the moment Today is asked for.
 */
#[CoversClass(\OCA\Learniq\Service\Today\TodayContext::class)]
class TodayContextTest extends TestCase {

	/**
	 * The user's id, today's date and the zone all come from the user and her moment.
	 *
	 * @return void
	 */
	public function testTheContextReadsTheUserAndHerDay(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('docent-07');
		// 23:30 UTC is already the next day in Amsterdam.
		$now = (new DateTimeImmutable('2026-10-04T23:30:00+00:00'))->setTimezone(new DateTimeZone('Europe/Amsterdam'));

		$context = new TodayContext($user, $now);

		self::assertSame('docent-07', $context->uid());
		self::assertSame('2026-10-05', $context->today());
		self::assertSame('Europe/Amsterdam', $context->zone()->getName());
		self::assertSame($user, $context->user);
	}//end testTheContextReadsTheUserAndHerDay()
}//end class
