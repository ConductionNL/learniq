<?php

/**
 * Tests for the enrolment forecast matrix.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Learniq\Service\EnrolmentForecastCellEdit;
use OCA\Learniq\Service\EnrolmentForecastCsv;
use OCA\Learniq\Service\EnrolmentForecastMatrix;
use OCA\Learniq\Service\EnrolmentForecastPartRead;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The rates and intake of a scenario as a data-matrix answer, and one cell edit.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
#[CoversClass(EnrolmentForecastMatrix::class)]
#[CoversClass(EnrolmentForecastCsv::class)]
#[UsesClass(EnrolmentForecastCellEdit::class)]
#[UsesClass(EnrolmentForecastPartRead::class)]
class EnrolmentForecastMatrixTest extends TestCase {

	private const SCENARIO = [
		'id' => 's-1',
		'name' => 'Basis',
		'rates' => [
			['programmeId' => 'p-havo', 'programmeYear' => 1, 'upRate' => 0.9, 'repeatRate' => 0.08, 'leaveRate' => 0.02],
			['programmeId' => 'p-vwo', 'programmeYear' => 2, 'upRate' => 0.85, 'repeatRate' => 0.1],
		],
		'intake' => [
			['programmeId' => 'p-havo', 'expected' => 120],
		],
	];

	private const NAMES = ['p-havo' => 'havo', 'p-vwo' => 'vwo'];

	/**
	 * The service with a translator that marks what it translated.
	 *
	 * @return EnrolmentForecastMatrix
	 */
	private function service(): EnrolmentForecastMatrix {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

		return new EnrolmentForecastMatrix($l10n);
	}

	/**
	 * The rates come out as one row per entry, labelled with the programme and year.
	 *
	 * @return void
	 */
	public function testTheRatesBecomeOneRowPerEntryWithTheirCells(): void {
		$matrix = $this->service()->matrix(scenario: self::SCENARIO, read: new EnrolmentForecastPartRead(part: 'rates', programmeNames: self::NAMES));

		$this->assertSame([['id' => 's-1:0', 'label' => 'havo 1'], ['id' => 's-1:1', 'label' => 'vwo 2']], $matrix['rows']);
		$this->assertSame([['key' => 'upRate', 'label' => 'nl:Moves up'], ['key' => 'repeatRate', 'label' => 'nl:Repeats'], ['key' => 'leaveRate', 'label' => 'nl:Leaves']], $matrix['columns']);
		$this->assertSame(['upRate' => 0.9, 'repeatRate' => 0.08, 'leaveRate' => 0.02], $matrix['cells']['s-1:0']);
		$this->assertNull($matrix['cells']['s-1:1']['leaveRate'], 'a missing rate is an empty cell');
	}

	/**
	 * The intake row carries no programme year, and an unknown programme shows its id.
	 *
	 * @return void
	 */
	public function testTheIntakeIsLabelledByProgrammeAndFallsBackToTheId(): void {
		$service = $this->service();

		$matrix = $service->matrix(scenario: self::SCENARIO, read: new EnrolmentForecastPartRead(part: 'intake', programmeNames: self::NAMES));
		$this->assertSame([['id' => 's-1:0', 'label' => 'havo']], $matrix['rows']);
		$this->assertSame(['s-1:0' => ['expected' => 120]], $matrix['cells']);

		$unnamed = $service->matrix(scenario: self::SCENARIO, read: new EnrolmentForecastPartRead(part: 'intake', programmeNames: []));
		$this->assertSame('p-havo', $unnamed['rows'][0]['label']);
	}

	/**
	 * A scenario without entries gives an empty matrix with its columns.
	 *
	 * @return void
	 */
	public function testAnEmptyScenarioGivesAnEmptyMatrix(): void {
		$matrix = $this->service()->matrix(scenario: [], read: new EnrolmentForecastPartRead(part: 'intake', programmeNames: []));

		$this->assertSame(['rows' => [], 'columns' => [['key' => 'expected', 'label' => 'nl:Expected learners']], 'cells' => []], $matrix);
	}

	/**
	 * An edit writes only the one cell and keeps the rest of the scenario.
	 *
	 * @return void
	 */
	public function testAnEditWritesOneCellAndKeepsTheRest(): void {
		$service = $this->service();

		$rates = $service->withCell(scenario: self::SCENARIO, edit: new EnrolmentForecastCellEdit(part: 'rates', row: '1', column: 'leaveRate', value: '0.05'));
		$this->assertSame(0.05, $rates['rates'][1]['leaveRate']);
		$this->assertSame(self::SCENARIO['rates'][0], $rates['rates'][0]);
		$this->assertSame(self::SCENARIO['intake'], $rates['intake']);
		$this->assertSame('Basis', $rates['name']);

		$intake = $service->withCell(scenario: self::SCENARIO, edit: new EnrolmentForecastCellEdit(part: 'intake', row: '0', column: 'expected', value: '140'));
		$this->assertSame(140, $intake['intake'][0]['expected']);
	}

	/**
	 * Invalid edits are refused with a reason.
	 *
	 * @return void
	 */
	public function testInvalidEditsAreRefused(): void {
		$service = $this->service();
		$cases   = [
			['rates', '0', 'upRate', '1.5', 'A rate is a share from 0 to 1.'],
			['rates', '0', 'upRate', 'abc', 'A number is required.'],
			['intake', '0', 'expected', '12.5', 'An intake is a whole number of learners, 0 or more.'],
			['intake', '0', 'expected', '-1', 'An intake is a whole number of learners, 0 or more.'],
			['intake', '0', 'expected', '1e30', 'An intake is a whole number of learners, 0 or more.'],
			['rates', '7', 'upRate', '0.5', 'Unknown row: 7'],
			['rates', 'x', 'upRate', '0.5', 'Unknown row: x'],
			['rates', '0', 'expected', '5', 'Unknown column: expected'],
			['years', '0', 'upRate', '0.5', 'Unknown part: years'],
		];
		foreach ($cases as [$part, $row, $column, $value, $message]) {
			try {
				$service->withCell(scenario: self::SCENARIO, edit: new EnrolmentForecastCellEdit(part: $part, row: $row, column: $column, value: $value));
				$this->fail('No refusal for '.$part.'/'.$row.'/'.$column.'='.$value);
			} catch (InvalidArgumentException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}

	/**
	 * The stored forecast reads as per-year and per-subject matrices.
	 *
	 * @return void
	 */
	public function testTheStoredForecastReadsAsMatrices(): void {
		$scenario = ['result' => [
			'programmeYears' => [['programmeId' => 'p-havo', 'programmeName' => 'havo', 'programmeYear' => 2, 'learners' => 118, 'groupsNeeded' => 4]],
			'subjects' => [
				['programmeId' => 'p-havo', 'programmeName' => 'havo', 'programmeYear' => 2, 'courseId' => 'c-du', 'courseName' => 'Duits', 'learners' => 40, 'groupsNeeded' => 2, 'isEstimated' => true],
				['programmeId' => 'p-havo', 'programmeName' => 'havo', 'programmeYear' => 2, 'courseId' => 'c-fa', 'courseName' => 'Frans', 'learners' => 30, 'groupsNeeded' => 1, 'isEstimated' => false],
			],
		]];
		$service = $this->service();

		$years = $service->result(scenario: $scenario, part: 'years');
		$this->assertSame([['id' => 'p-havo-2', 'label' => 'havo 2']], $years['rows']);
		$this->assertSame(['learners' => 118, 'groupsNeeded' => 4], $years['cells']['p-havo-2']);
		$this->assertSame(['learners', 'groupsNeeded'], array_column($years['columns'], 'key'));

		$subjects = $service->result(scenario: $scenario, part: 'subjects');
		$this->assertSame('havo 2, Duits', $subjects['rows'][0]['label']);
		$this->assertSame('nl:estimated', $subjects['cells']['p-havo-2-c-du']['estimate']);
		$this->assertSame('', $subjects['cells']['p-havo-2-c-fa']['estimate']);
		$this->assertSame(['learners', 'estimate', 'groupsNeeded'], array_column($subjects['columns'], 'key'));
	}

	/**
	 * A scenario that was never computed gives an empty result; an unknown part is refused.
	 *
	 * @return void
	 */
	public function testAnUncomputedScenarioGivesAnEmptyResult(): void {
		$service = $this->service();

		$empty = $service->result(scenario: [], part: 'years');
		$this->assertSame([], $empty['rows']);
		$this->assertSame([], $empty['cells']);
		$this->assertCount(2, $empty['columns']);

		$this->expectException(InvalidArgumentException::class);
		$service->result(scenario: [], part: 'rates');
	}

	/**
	 * The CSV holds a header, one line per programme year and one per subject.
	 *
	 * @return void
	 */
	public function testTheForecastExportsAsCsv(): void {
		$scenario = ['name' => 'Basis "krimp"', 'result' => [
			'programmeYears' => [['programmeName' => 'havo', 'programmeYear' => 2, 'learners' => 118, 'groupsNeeded' => 4]],
			'subjects' => [['programmeName' => 'havo', 'programmeYear' => 2, 'courseName' => 'Duits', 'learners' => 40, 'groupsNeeded' => 2, 'isEstimated' => true]],
		]];

		$this->assertSame(
			implode("\n", [
				'"scenario","programme","year","subject","learners","estimated","groups"',
				'"Basis ""krimp""","havo","2","","118","","4"',
				'"Basis ""krimp""","havo","2","Duits","40","yes","2"',
			]),
			$this->service()->csv(scenario: $scenario)
		);
	}

	/**
	 * A name that a spreadsheet would read as a formula is written as text.
	 *
	 * @return void
	 */
	public function testACsvCellThatLooksLikeAFormulaIsNeutralised(): void {
		$scenario = ['name' => '=1+1', 'result' => [
			'programmeYears' => [['programmeName' => '@SUM(A1)', 'programmeYear' => 2, 'learners' => 1, 'groupsNeeded' => 1]],
			'subjects' => [],
		]];

		$lines = explode("\n", $this->service()->csv(scenario: $scenario));

		$this->assertSame('"\'=1+1","\'@SUM(A1)","2","","1","","1"', $lines[1]);
	}
}
