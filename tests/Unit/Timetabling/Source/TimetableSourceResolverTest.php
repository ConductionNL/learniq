<?php

/**
 * Learniq TimetableSourceResolver unit tests.
 *
 * The resolver picks the timetable source: the local one when the admin chose
 * it, Planninq when it is available, else the local one.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling\Source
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
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Timetabling\Source;

use OCA\Learniq\Timetabling\Source\LocalSessionTimetableSource;
use OCA\Learniq\Timetabling\Source\PlanninqTimetableSource;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Which timetable source answers, by the admin's choice and by availability.
 *
 * @covers \OCA\Learniq\Timetabling\Source\TimetableSourceResolver
 */
final class TimetableSourceResolverTest extends TestCase {

	/**
	 * Build a resolver with the configured choice and Planninq's availability.
	 *
	 * @param string $configured The `timetable_source` app setting.
	 * @param bool   $available  Whether Planninq can answer.
	 *
	 * @return array{0: TimetableSourceResolver, 1: LocalSessionTimetableSource&MockObject, 2: PlanninqTimetableSource&MockObject} Resolver and sources.
	 */
	private function resolver(string $configured, bool $available): array {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default) use ($configured): string {
				if ($app === 'learniq' && $key === 'timetable_source') {
					return $configured;
				}

				return $default;
			}
		);

		$local = $this->createMock(LocalSessionTimetableSource::class);
		$local->method('name')->willReturn(LocalSessionTimetableSource::NAME);
		$planninq = $this->createMock(PlanninqTimetableSource::class);
		$planninq->method('name')->willReturn(PlanninqTimetableSource::NAME);
		$planninq->method('isAvailable')->willReturn($available);

		return [new TimetableSourceResolver($config, $local, $planninq), $local, $planninq];
	}//end resolver()

	/**
	 * The admin's choice of the local source wins even when Planninq is there.
	 *
	 * @return void
	 */
	public function testTheLocalChoiceWinsOverAvailablePlanninq(): void {
		[$resolver, $local] = $this->resolver(configured: 'learniq', available: true);

		$this->assertSame($local, $resolver->current());
		$this->assertFalse($resolver->usesPlanninq());
	}//end testTheLocalChoiceWinsOverAvailablePlanninq()

	/**
	 * On automatic, Planninq answers when it is available.
	 *
	 * @return void
	 */
	public function testAutoUsesPlanninqWhenAvailable(): void {
		[$resolver, , $planninq] = $this->resolver(configured: 'auto', available: true);

		$this->assertSame($planninq, $resolver->current());
		$this->assertTrue($resolver->usesPlanninq());
	}//end testAutoUsesPlanninqWhenAvailable()

	/**
	 * On automatic without Planninq the local source answers.
	 *
	 * @return void
	 */
	public function testAutoFallsBackToLocalWhenPlanninqIsAbsent(): void {
		[$resolver, $local] = $this->resolver(configured: 'auto', available: false);

		$this->assertSame($local, $resolver->current());
		$this->assertFalse($resolver->usesPlanninq());
	}//end testAutoFallsBackToLocalWhenPlanninqIsAbsent()

	/**
	 * An unknown setting behaves as automatic, and the Planninq source is always reachable.
	 *
	 * @return void
	 */
	public function testAnUnknownSettingBehavesAsAutoAndPlanninqIsExposed(): void {
		[$resolver, , $planninq] = $this->resolver(configured: 'something-else', available: true);

		$this->assertSame($planninq, $resolver->current());
		$this->assertSame($planninq, $resolver->planninq());
	}//end testAnUnknownSettingBehavesAsAutoAndPlanninqIsExposed()
}//end class
