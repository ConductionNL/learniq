<?php

/**
 * The year of its programme a promoted cohort is in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-cohort-knows-which-year-of-its-programme-it-is-in
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\NextProgrammeYear;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\NextProgrammeYear::class)]
class NextProgrammeYearTest extends TestCase {

	/**
	 * A cohort that stays in its programme moves up one year.
	 *
	 * @param array<string,mixed> $from    The from-year cohort.
	 * @param array<string,mixed> $mapping The promote mapping.
	 * @param int|null            $expect  The expected year.
	 *
	 * @return void
	 */
	#[DataProvider('mappings')]
	public function testTheYearOfTheToYearCohort(array $from, array $mapping, ?int $expect): void {
		$this->assertSame(expected: $expect, actual: (new NextProgrammeYear())->forMapping(fromCohort: $from, mapping: $mapping));
	}

	/**
	 * The cohorts and mappings, with the year each gives.
	 *
	 * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>, 2: int|null}>
	 */
	public static function mappings(): array {
		return [
			'no target programme stays'      => [['programmeYear' => 2, 'programmeId' => 'p1'], [], 3],
			'empty target stays'             => [['programmeYear' => 2, 'programmeId' => 'p1'], ['toProgrammeId' => ''], 3],
			'same programme stays'           => [['programmeYear' => 1, 'programmeId' => 'p1'], ['toProgrammeId' => 'p1'], 2],
			'year as digit string'           => [['programmeYear' => '3', 'programmeId' => 'p1'], [], 4],
			'another programme gets none'    => [['programmeYear' => 2, 'programmeId' => 'p1'], ['toProgrammeId' => 'p2'], null],
			'unknown source programme moves' => [['programmeYear' => 2], ['toProgrammeId' => 'p2'], null],
			'no year known'                  => [['programmeId' => 'p1'], [], null],
			'year not a number'              => [['programmeYear' => 'two', 'programmeId' => 'p1'], [], null],
			'negative year string'           => [['programmeYear' => '-1', 'programmeId' => 'p1'], [], null],
			'decimal year'                   => [['programmeYear' => 2.5, 'programmeId' => 'p1'], [], null],
		];
	}
}
