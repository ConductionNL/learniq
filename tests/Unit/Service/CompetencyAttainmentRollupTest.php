<?php

/**
 * Learniq CompetencyAttainmentRollup: the inputs that resolve or roll up nothing.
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
 * @spec openspec/specs/bpv/spec.md#requirement-werkprocesassessment-aligns-to-the-kwalificatiedossier-and-emits-a-gradeentry
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CompetencyAttainmentRollup;
use OCA\Learniq\Service\CompetencyAttainmentWriter;
use OCA\Learniq\Service\CompetencyLevelResolver;
use OCA\Learniq\Service\GradeEvidenceRollup;
use OCA\Learniq\Service\ObjectRowReader;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Werkproces resolution and confirmation edge cases.
 */
#[CoversClass(\OCA\Learniq\Service\CompetencyAttainmentRollup::class)]
class CompetencyAttainmentRollupTest extends TestCase {

	/**
	 * Every findAll() config.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $reads = [];

	/**
	 * The ObjectService double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The attainment writer double.
	 *
	 * @var CompetencyAttainmentWriter&MockObject
	 */
	private CompetencyAttainmentWriter&MockObject $writer;

	/**
	 * The roll-up over a register holding these frameworks and competencies, and these placements.
	 *
	 * @param list<array<string, mixed>>          $frameworks   CompetencyFramework rows.
	 * @param list<array<string, mixed>>          $competencies Competency rows (any framework).
	 * @param array<string, array<string, mixed>> $placements   BpvPlacement rows by id.
	 *
	 * @return CompetencyAttainmentRollup
	 */
	private function rollup(array $frameworks=[], array $competencies=[], array $placements=[]): CompetencyAttainmentRollup {
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config) use ($frameworks, $competencies): array {
				$this->reads[] = $config;
				return $config['filters']['schema'] === 'competency-framework' ? $frameworks : $competencies;
			}
		);
		$reader = $this->createMock(ObjectRowReader::class);
		$reader->method('toArray')->willReturnCallback(static fn (mixed $row): array => (array)$row);
		$reader->method('load')->willReturnCallback(static fn (string $schema, string $id): ?array => $placements[$id] ?? null);
		$this->writer = $this->createMock(CompetencyAttainmentWriter::class);

		return new CompetencyAttainmentRollup(
			$this->objects,
			new CapturingLogger(),
			$reader,
			$this->writer,
			$this->createMock(CompetencyLevelResolver::class),
			$this->createMock(GradeEvidenceRollup::class)
		);
	}//end rollup()

	/**
	 * An assessment that already has its competency, or names no werkproces, reads and writes nothing.
	 *
	 * @return void
	 */
	public function testAResolvedOrCodelessAssessmentIsLeftAlone(): void {
		$rollup = $this->rollup();
		$this->objects->expects(self::never())->method('saveObject');

		$rollup->run(CompetencyAttainmentRollup::WERKPROCES_CREATED, ['id' => 'wa-1', 'competencyId' => 'c-1', 'werkprocesCode' => 'B1-K1-W1']);
		$rollup->run(CompetencyAttainmentRollup::WERKPROCES_CREATED, ['id' => 'wa-1']);

		self::assertSame([], $this->reads);
	}//end testAResolvedOrCodelessAssessmentIsLeftAlone()

	/**
	 * A framework without an id is not searched, and a match without an id resolves nothing.
	 *
	 * @return void
	 */
	public function testIdlessFrameworksAndCompetenciesResolveNothing(): void {
		$rollup = $this->rollup(
			frameworks: [['sourceRef' => '25180'], ['id' => 'fw-1', 'sourceRef' => '25180']],
			competencies: [['code' => 'B1-K1-W1']]
		);
		$this->objects->expects(self::never())->method('saveObject');

		$rollup->run(CompetencyAttainmentRollup::WERKPROCES_CREATED, ['id' => 'wa-1', 'werkprocesCode' => 'B1-K1-W1', 'kwalificatiedossierCode' => '25180']);

		$competencyReads = array_values(array_filter($this->reads, static fn (array $c): bool => $c['filters']['schema'] === 'competency'));
		self::assertSame(['fw-1'], array_map(static fn (array $c): string => $c['filters']['frameworkId'], $competencyReads));
		self::assertArrayNotHasKey('tenant_id', $competencyReads[0]['filters']);
	}//end testIdlessFrameworksAndCompetenciesResolveNothing()

	/**
	 * A confirmation without a competency, whose placement is unknown, or whose placement names no learner, writes no attainment.
	 *
	 * @return void
	 */
	public function testAConfirmationWithoutCompetencyOrPlacementWritesNothing(): void {
		$rollup = $this->rollup(placements: ['bpv-1' => ['learnerId' => 'pupil-1'], 'bpv-2' => ['tenant_id' => 't-1']]);
		$this->writer->expects(self::never())->method('upsertAttainment');

		$rollup->run(CompetencyAttainmentRollup::WERKPROCES_CONFIRMED, ['id' => 'wa-1', 'bpvPlacementId' => 'bpv-1']);
		$rollup->run(CompetencyAttainmentRollup::WERKPROCES_CONFIRMED, ['id' => 'wa-1', 'competencyId' => 'c-1', 'bpvPlacementId' => 'bpv-gone']);
		$rollup->run(CompetencyAttainmentRollup::WERKPROCES_CONFIRMED, ['id' => 'wa-1', 'competencyId' => 'c-1', 'bpvPlacementId' => 'bpv-2']);
	}//end testAConfirmationWithoutCompetencyOrPlacementWritesNothing()
}//end class
