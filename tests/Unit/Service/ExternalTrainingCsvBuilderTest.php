<?php

/**
 * Learniq ExternalTrainingCsvBuilder: the evidence CSV of verified external training.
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
 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CsvCellSanitizer;
use OCA\Learniq\Service\ExternalTrainingCsvBuilder;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Only records inside the date window are exported, their cells are sanitised and the header always leads.
 */
#[CoversClass(ExternalTrainingCsvBuilder::class)]
#[UsesClass(CsvCellSanitizer::class)]
class ExternalTrainingCsvBuilderTest extends TestCase {

	private const HEADER = 'learner_id,title,provider,kind,regulation_slug,completed_at,valid_until,verified_by,verified_at,credential_id,evidence_files';

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The subject.
	 *
	 * @var ExternalTrainingCsvBuilder
	 */
	private ExternalTrainingCsvBuilder $builder;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->builder       = new ExternalTrainingCsvBuilder(objectService: $this->objectService, sanitizer: new CsvCellSanitizer());
	}//end setUp()

	/**
	 * Parse CSV text into rows.
	 *
	 * @param string $csv The CSV.
	 *
	 * @return array<int,array<int,string|null>>
	 */
	private function parse(string $csv): array {
		return array_map(
			static fn (string $line): array => str_getcsv($line, ',', '"', ''),
			array_values(array_filter(explode("\n", $csv), static fn (string $line): bool => $line !== ''))
		);
	}//end parse()

	/**
	 * No records gives the header only, and the query is scoped to regulation, tenant and verified state.
	 *
	 * @return void
	 */
	public function testNoRecordsGivesTheHeaderOnly(): void {
		$this->objectService->expects($this->once())->method('findAll')->with(
			$this->callback(
				static fn (array $query): bool => $query['filters']['regulationSlug'] === 'bio'
					&& $query['filters']['tenant_id'] === 't1'
					&& $query['filters']['lifecycle'] === 'verified'
					&& $query['sort'] === ['completedAt' => 'ASC']
			)
		)->willReturn([]);

		$csv = $this->builder->build(regulationSlug: 'bio', dateFrom: '2026-01-01', dateTo: '2026-12-31', tenantId: 't1');

		$this->assertSame(self::HEADER . "\n", $csv);
	}//end testNoRecordsGivesTheHeaderOnly()

	/**
	 * Records outside the window are dropped, the upper bound counts the whole last day.
	 *
	 * @return void
	 */
	public function testOnlyRecordsInTheWindowAreExported(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				['learnerId' => 'before', 'completedAt' => '2025-12-31T23:59:59Z'],
				['learnerId' => 'first', 'completedAt' => '2026-01-01'],
				['learnerId' => 'last', 'completedAt' => '2026-06-30T23:59:59Z'],
				['learnerId' => 'after', 'completedAt' => '2026-07-01T00:00:00Z'],
			]
		);

		$rows = $this->parse($this->builder->build(regulationSlug: 'bio', dateFrom: '2026-01-01', dateTo: '2026-06-30', tenantId: 't1'));

		$this->assertSame(self::HEADER, implode(',', $rows[0]));
		$this->assertSame(['first', 'last'], array_column(array_slice($rows, 1), 0));
	}//end testOnlyRecordsInTheWindowAreExported()

	/**
	 * A record without a completion date is kept rather than silently dropped.
	 *
	 * @return void
	 */
	public function testRecordWithoutCompletionDateIsKept(): void {
		$this->objectService->method('findAll')->willReturn([['learnerId' => 'undated']]);

		$rows = $this->parse($this->builder->build(regulationSlug: 'bio', dateFrom: '2026-01-01', dateTo: '2026-06-30', tenantId: 't1'));

		$this->assertCount(2, $rows);
		$this->assertSame('undated', $rows[1][0]);
	}//end testRecordWithoutCompletionDateIsKept()

	/**
	 * Every column is filled from its field, formula starters get a leading tab, and file names are joined.
	 *
	 * @return void
	 */
	public function testCellsAreFilledSanitisedAndFilesJoined(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				[
					'learnerId'      => 'l1',
					'title'          => '=SUM(A1)',
					'provider'       => 'Acme',
					'kind'           => 'course',
					'regulationSlug' => 'bio',
					'completedAt'    => '2026-03-01T10:00:00Z',
					'validUntil'     => '2027-03-01',
					'verifiedBy'     => 'hr',
					'verifiedAt'     => '2026-03-02T09:00:00Z',
					'credentialId'   => 'c-9',
					'@self'          => ['files' => ['a.pdf', ['name' => 'b.pdf'], ['title' => 'c.pdf'], ['id' => 'f-4']]],
				],
			]
		);

		$rows = $this->parse($this->builder->build(regulationSlug: 'bio', dateFrom: '2026-01-01', dateTo: '2026-12-31', tenantId: 't1'));

		$this->assertSame(
			['l1', "\t=SUM(A1)", 'Acme', 'course', 'bio', '2026-03-01T10:00:00Z', '2027-03-01', 'hr', '2026-03-02T09:00:00Z', 'c-9', 'a.pdf; b.pdf; c.pdf; f-4'],
			$rows[1]
		);
	}//end testCellsAreFilledSanitisedAndFilesJoined()

	/**
	 * Entities are read through jsonSerialize, and files may sit at the top level of the record.
	 *
	 * @return void
	 */
	public function testEntityRowsAndTopLevelFiles(): void {
		$entity = new class () {
			/**
			 * The rendered record.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['learnerId' => 'e1', 'completedAt' => '2026-02-01T00:00:00Z', 'files' => ['x.pdf']];
			}//end jsonSerialize()
		};
		$this->objectService->method('findAll')->willReturn([$entity]);

		$rows = $this->parse($this->builder->build(regulationSlug: 'bio', dateFrom: '2026-01-01', dateTo: '2026-12-31', tenantId: 't1'));

		$this->assertSame('e1', $rows[1][0]);
		$this->assertSame('x.pdf', $rows[1][10]);
	}//end testEntityRowsAndTopLevelFiles()

	/**
	 * When every record is outside the window the result still starts with the header.
	 *
	 * @return void
	 */
	public function testAllRecordsFilteredStillStartsWithTheHeader(): void {
		$this->objectService->method('findAll')->willReturn([['learnerId' => 'old', 'completedAt' => '2020-01-01T00:00:00Z']]);

		$rows = $this->parse($this->builder->build(regulationSlug: 'bio', dateFrom: '2026-01-01', dateTo: '2026-12-31', tenantId: 't1'));

		$this->assertCount(1, $rows);
		$this->assertSame(self::HEADER, implode(',', $rows[0]));
	}//end testAllRecordsFilteredStillStartsWithTheHeader()
}//end class
