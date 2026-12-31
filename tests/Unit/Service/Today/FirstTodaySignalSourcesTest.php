<?php

/**
 * FirstTodaySignalSources unit tests: the five lists a mentor's class signals are read from.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\FirstTodaySignalSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each list is read for the pupils named, and for nobody when none are named.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */
#[CoversClass(FirstTodaySignalSources::class)]
class FirstTodaySignalSourcesTest extends TestCase {

	private FirstTodayReader&MockObject $reader;

	private FirstTodaySignalSources $sources;

	protected function setUp(): void {
		$this->reader  = $this->createMock(FirstTodayReader::class);
		$this->sources = new FirstTodaySignalSources($this->reader);
	}//end setUp()

	public function testNoPupilsReadsNothingAndGivesFiveEmptyLists(): void {
		$this->reader->expects($this->never())->method('rows');

		$this->assertSame(
			['flags' => [], 'finalGrades' => [], 'reports' => [], 'notes' => [], 'supportRequests' => []],
			$this->sources->signalSources([])
		);
	}//end testNoPupilsReadsNothingAndGivesFiveEmptyLists()

	public function testEachListIsReadFromItsSchemaForTheNamedPupils(): void {
		$calls = [];
		$this->reader->method('rows')->willReturnCallback(
			function (string $schema, array $filters = []) use (&$calls): array {
				$calls[$schema] = $filters;
				return [['schema' => $schema]];
			}
		);

		$result = $this->sources->signalSources(['p1', 'p2']);

		$this->assertSame(
			['attendance-flag', 'final-grade', 'excuse-request', 'dossier-note', 'support-request'],
			array_keys($calls)
		);
		$this->assertSame(['learnerId' => ['p1', 'p2']], $calls['attendance-flag']);
		$this->assertSame(['learnerId' => ['p1', 'p2'], 'current' => true], $calls['final-grade'], 'only the current final grade');
		$this->assertSame(
			['flags', 'finalGrades', 'reports', 'notes', 'supportRequests'],
			array_keys($result)
		);
		$this->assertSame([['schema' => 'excuse-request']], $result['reports']);
	}//end testEachListIsReadFromItsSchemaForTheNamedPupils()
}//end class
