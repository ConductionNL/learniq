<?php

/**
 * Tests for AbsenceReportRule: which attendance flags the school must still report.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\AbsenceReportRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AbsenceReportRule.
 */
#[CoversClass(AbsenceReportRule::class)]
class AbsenceReportRuleTest extends TestCase {

	/**
	 * Flags and whether the school still has to report them.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function flags(): array {
		return [
			'sixteen hours open'                       => [['lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 16], true],
			'more than sixteen hours in handling'      => [['lifecycle' => 'in-handling', 'flagKind' => 'signal-verzuim', 'metricValue' => '20.5'], true],
			'kind defaults to the sixteen hour kind'   => [['lifecycle' => 'open', 'metricValue' => 17], true],
			'an early warning under the statutory'     => [['lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 12], false],
			'just under sixteen hours'                 => [['lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 15.9], false],
			'no hours recorded'                        => [['lifecycle' => 'open', 'flagKind' => 'signal-verzuim'], false],
			'hours that are not a number'              => [['lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 'many'], false],
			'long relative absence whatever the hours' => [['lifecycle' => 'open', 'flagKind' => 'langdurig-relatief-verzuim', 'metricValue' => 2], true],
			'a pupil at home with no hours'            => [['lifecycle' => 'in-handling', 'flagKind' => 'thuiszitter'], true],
			'a course attendance requirement'          => [['lifecycle' => 'open', 'flagKind' => 'course-attendance', 'metricValue' => 99], false],
			'already reported to the authority'        => [['lifecycle' => 'reported', 'flagKind' => 'thuiszitter'], false],
			'resolved'                                 => [['lifecycle' => 'resolved', 'flagKind' => 'signal-verzuim', 'metricValue' => 40], false],
			'no lifecycle'                             => [['flagKind' => 'thuiszitter'], false],
		];
	}//end flags()

	/**
	 * A flag is reported only while it is open or in handling, and by its kind.
	 *
	 * @param array<string, mixed> $flag     The attendance flag.
	 * @param bool                 $expected Whether it is to be reported.
	 *
	 * @return void
	 */
	#[DataProvider('flags')]
	public function testToReportFollowsLifecycleKindAndHours(array $flag, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new AbsenceReportRule())->toReport($flag));
	}//end testToReportFollowsLifecycleKindAndHours()

	/**
	 * The statutory limit is sixteen lesson hours.
	 *
	 * @return void
	 */
	public function testTheStatutoryLimitIsSixteenHours(): void {
		$this->assertSame(expected: 16, actual: AbsenceReportRule::STATUTORY_HOURS);
	}//end testTheStatutoryLimitIsSixteenHours()
}//end class
