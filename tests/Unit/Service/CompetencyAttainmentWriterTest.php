<?php

/**
 * Unit tests for CompetencyAttainmentWriter.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/competency/spec.md#requirement-competencyattainment-is-a-declared-event-driven-per-learner-roll-up-never-a-timedjob
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AttainmentEvidence;
use OCA\Learniq\Service\CompetencyAttainmentWriter;
use OCA\Learniq\Service\CompetencyLevelResolver;
use OCA\Learniq\Service\ObjectRowReader;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The upsert of one learner's attainment row.
 */
#[CoversClass(\OCA\Learniq\Service\CompetencyAttainmentWriter::class)]
#[UsesClass(\OCA\Learniq\Service\AttainmentEvidence::class)]
class CompetencyAttainmentWriterTest extends TestCase {

	/**
	 * The rows saved, as handed to OpenRegister.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The writer over a competency and an existing attainment row.
	 *
	 * @param array<string, mixed>|null $competency The competency, or null when it does not exist.
	 * @param array<string, mixed>|null $existing   The existing attainment row, or null.
	 *
	 * @return CompetencyAttainmentWriter
	 */
	private function writer(?array $competency, ?array $existing=null): CompetencyAttainmentWriter {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn($existing === null ? [] : [$existing]);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				self::assertSame('competency-attainment', $options->target->schema);
				$this->saved[] = $object;
				return OrEntityFactory::make($object, 'competency-attainment');
			}
		);
		$reader = $this->createMock(ObjectRowReader::class);
		$reader->method('load')->willReturn($competency);
		$reader->method('toArray')->willReturnArgument(0);
		$levels = $this->createMock(CompetencyLevelResolver::class);
		$levels->expects(self::never())->method('resolveLevelByPercent');

		return new CompetencyAttainmentWriter($objects, $reader, $levels, $this->createMock(LoggerInterface::class));
	}//end writer()

	/**
	 * Without a learner, a competency id or a stored competency nothing is written.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutALearnerOrCompetency(): void {
		$evidence = new AttainmentEvidence(append: ['gradeEntryIds' => 'ge-1']);

		$this->writer(competency: ['frameworkId' => 'fw-1'])->upsertAttainment('', 'c-1', 't-1', $evidence);
		$this->writer(competency: ['frameworkId' => 'fw-1'])->upsertAttainment('milan', '', 't-1', $evidence);
		$this->writer(competency: null)->upsertAttainment('milan', 'c-gone', 't-1', $evidence);

		self::assertSame([], $this->saved);
	}//end testNothingIsWrittenWithoutALearnerOrCompetency()

	/**
	 * A malformed evidence field is reset to a list, blank ids are skipped,
	 * the level is kept without a percentage, and blank identity values keep the stored ones.
	 *
	 * @return void
	 */
	public function testAnExistingRowIsRepairedAndKeepsWhatItKnows(): void {
		$existing = [
			'learnerId' => 'milan',
			'competencyId' => 'c-1',
			'frameworkId' => 'fw-stored',
			'tenant_id' => 't-stored',
			'gradeEntryIds' => 'broken',
			'submissionIds' => ['sub-1'],
			'proficiencyLevelId' => 'lvl-2',
		];

		$this->writer(competency: ['frameworkId' => ''], existing: $existing)->upsertAttainment(
			'milan',
			'c-1',
			'',
			new AttainmentEvidence(append: ['gradeEntryIds' => 'ge-1', 'submissionIds' => '', 'assessmentResultIds' => null])
		);

		self::assertCount(1, $this->saved);
		$row = $this->saved[0];
		self::assertSame(['ge-1'], $row['gradeEntryIds']);
		self::assertSame(['sub-1'], $row['submissionIds']);
		self::assertArrayNotHasKey('assessmentResultIds', $row);
		self::assertSame('lvl-2', $row['proficiencyLevelId']);
		self::assertSame('fw-stored', $row['frameworkId']);
		self::assertSame('t-stored', $row['tenant_id']);
	}//end testAnExistingRowIsRepairedAndKeepsWhatItKnows()
}//end class
