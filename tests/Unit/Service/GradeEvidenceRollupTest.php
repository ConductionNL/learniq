<?php

/**
 * Learniq GradeEvidenceRollup: the paths that stop before any attainment is written.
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
 * @spec openspec/specs/competency/spec.md#requirement-competencyattainment-is-a-declared-event-driven-per-learner-roll-up-never-a-timedjob
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AttainmentEvidence;
use OCA\Learniq\Service\CompetencyAttainmentWriter;
use OCA\Learniq\Service\GradeEvidenceRollup;
use OCA\Learniq\Service\ObjectRowReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Missing rows, undeclared competencies and uncomputable percentages.
 */
#[CoversClass(\OCA\Learniq\Service\GradeEvidenceRollup::class)]
#[UsesClass(\OCA\Learniq\Service\AttainmentEvidence::class)]
class GradeEvidenceRollupTest extends TestCase {

	/**
	 * Every upsertAttainment() call.
	 *
	 * @var list<array{learnerId: string, competencyId: string, tenantId: string, evidence: AttainmentEvidence}>
	 */
	private array $upserts = [];

	/**
	 * A roll-up over these rows, keyed "schema/id".
	 *
	 * @param array<string, array<string, mixed>> $rows The rows the reader knows.
	 *
	 * @return GradeEvidenceRollup
	 */
	private function rollup(array $rows): GradeEvidenceRollup {
		$reader = $this->createMock(ObjectRowReader::class);
		$reader->method('load')->willReturnCallback(static fn (string $schema, string $id): ?array => $rows[$schema . '/' . $id] ?? null);
		$writer = $this->createMock(CompetencyAttainmentWriter::class);
		$writer->method('upsertAttainment')->willReturnCallback(
			function (string $learnerId, string $competencyId, string $tenantId, AttainmentEvidence $evidence): void {
				$this->upserts[] = ['learnerId' => $learnerId, 'competencyId' => $competencyId, 'tenantId' => $tenantId, 'evidence' => $evidence];
			}
		);

		return new GradeEvidenceRollup($reader, $writer);
	}//end rollup()

	/**
	 * A missing submission, assignment, assessment result or assessment writes nothing.
	 *
	 * @return void
	 */
	public function testAMissingSourceRowWritesNothing(): void {
		$this->rollup([])->rollupPublishedGradeEntry(['sourceKind' => 'assignment-submission', 'submissionId' => 's-1']);
		$this->rollup(['submission/s-1' => ['assignmentId' => 'a-1']])->rollupPublishedGradeEntry(['sourceKind' => 'assignment-submission', 'submissionId' => 's-1']);
		$this->rollup([])->rollupPublishedGradeEntry(['sourceKind' => 'assessment-result', 'assessmentResultId' => 'r-1']);
		$this->rollup(['assessment-result/r-1' => ['assessmentId' => 'e-1']])->rollupPublishedGradeEntry(['sourceKind' => 'assessment-result', 'assessmentResultId' => 'r-1']);

		self::assertSame([], $this->upserts);
	}//end testAMissingSourceRowWritesNothing()

	/**
	 * competencyIds that is not a list evidences nothing.
	 *
	 * @return void
	 */
	public function testNonListCompetencyIdsWriteNothing(): void {
		$rollup = $this->rollup(['submission/s-1' => ['assignmentId' => 'a-1'], 'assignment/a-1' => ['competencyIds' => 'c-1', 'maxPoints' => 10]]);
		$rollup->rollupPublishedGradeEntry(['sourceKind' => 'assignment-submission', 'submissionId' => 's-1', 'value' => 5]);

		self::assertSame([], $this->upserts);
	}//end testNonListCompetencyIdsWriteNothing()

	/**
	 * No value, a zero maximum, or item refs worth nothing leave the percentage null; the evidence is still appended.
	 *
	 * @return void
	 */
	public function testAnUncomputablePercentageIsNull(): void {
		$this->rollup(['submission/s-1' => ['assignmentId' => 'a-1'], 'assignment/a-1' => ['competencyIds' => ['c-1'], 'maxPoints' => 10]])
			->rollupPublishedGradeEntry(['sourceKind' => 'assignment-submission', 'submissionId' => 's-1', 'uuid' => 'g-1', 'learnerId' => 'l-1', 'tenant_id' => 't-1']);
		$this->rollup(['submission/s-1' => ['assignmentId' => 'a-1'], 'assignment/a-1' => ['competencyIds' => ['c-2'], 'maxPoints' => 0]])
			->rollupPublishedGradeEntry(['sourceKind' => 'assignment-submission', 'submissionId' => 's-1', 'id' => 'g-2', 'value' => 3, 'learnerId' => 'l-1']);
		$this->rollup(['assessment-result/r-1' => ['assessmentId' => 'e-1'], 'exam/e-1' => ['competencyIds' => ['c-3'], 'itemRefs' => 'none']])
			->rollupPublishedGradeEntry(['sourceKind' => 'assessment-result', 'assessmentResultId' => 'r-1', 'id' => 'g-3', 'value' => 3, 'learnerId' => 'l-1']);
		$this->rollup(['assessment-result/r-1' => ['assessmentId' => 'e-1'], 'exam/e-1' => ['competencyIds' => ['c-4'], 'itemRefs' => [['points' => 0], ['id' => 'x']]]])
			->rollupPublishedGradeEntry(['sourceKind' => 'assessment-result', 'assessmentResultId' => 'r-1', 'id' => 'g-4', 'value' => 3, 'learnerId' => 'l-1']);

		self::assertSame(['c-1', 'c-2', 'c-3', 'c-4'], array_column($this->upserts, 'competencyId'));
		self::assertSame([null, null, null, null], array_map(static fn (array $u): ?float => $u['evidence']->percent, $this->upserts));
		self::assertSame(['gradeEntryIds' => 'g-1', 'submissionIds' => 's-1'], $this->upserts[0]['evidence']->append);
		self::assertSame('t-1', $this->upserts[0]['tenantId']);
		self::assertSame('', $this->upserts[1]['tenantId']);
		self::assertSame(['gradeEntryIds' => 'g-4', 'assessmentResultIds' => 'r-1'], $this->upserts[3]['evidence']->append);
	}//end testAnUncomputablePercentageIsNull()

	/**
	 * Summed item points give the assessment's percentage.
	 *
	 * @return void
	 */
	public function testItemPointsGiveTheAssessmentPercentage(): void {
		$this->rollup(['assessment-result/r-1' => ['assessmentId' => 'e-1'], 'exam/e-1' => ['competencyIds' => ['c-1'], 'itemRefs' => [['points' => 2], ['points' => 2]]]])
			->rollupPublishedGradeEntry(['sourceKind' => 'assessment-result', 'assessmentResultId' => 'r-1', 'value' => 3, 'learnerId' => 'l-1']);

		self::assertSame(75.0, $this->upserts[0]['evidence']->percent);
	}//end testItemPointsGiveTheAssessmentPercentage()
}//end class
