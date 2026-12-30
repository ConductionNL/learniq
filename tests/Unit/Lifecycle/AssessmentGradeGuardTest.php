<?php

/**
 * Learniq AssessmentGradeGuard: the grade transition waits for manual scores.
 *
 * An AssessmentResult may move from `submitted` to `graded` only when every
 * item that can only be scored by a human has a score in the result's
 * responses. The guard reads the Assessment and its Items through
 * OpenRegister, tenant-scoped, and answers with a GuardResult.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\AssessmentGradeGuard;
use OCA\Learniq\Tests\Support\GuardVerdicts;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The manual-scoring rule of the grade guard.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\AssessmentGradeGuard::class)]
#[UsesClass(\OCA\Learniq\Lifecycle\TenantScopedQuery::class)]
#[UsesClass(\OCA\Learniq\Support\ResultArrays::class)]
class AssessmentGradeGuardTest extends TestCase {

	use GuardVerdicts;

	/**
	 * A submitted result for assessment-1 with the given responses.
	 *
	 * @param array<int,array<string,mixed>> $responses The responses.
	 * @param array<string,mixed> $overrides Fields that replace the defaults.
	 *
	 * @return array<string,mixed>
	 */
	private static function submitted(array $responses = [], array $overrides = []): array {
		return array_merge(
			['assessmentId' => 'assessment-1', 'tenant_id' => 'tenant-a', 'responses' => $responses],
			$overrides
		);
	}//end submitted()

	/**
	 * A guard over an ObjectService that answers per schema.
	 *
	 * @param array<int,mixed> $assessments What findAll() answers for the exam schema.
	 * @param array<int,mixed> $items What findAll() answers for the item schema.
	 * @param array<int,array<string,mixed>> $configs Collects every findAll() config.
	 *
	 * @return AssessmentGradeGuard
	 */
	private function guard(array $assessments, array $items = [], array &$configs = []): AssessmentGradeGuard {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use ($assessments, $items, &$configs): array {
				$configs[] = $config;
				if (($config['filters']['schema'] ?? '') === 'exam') {
					return $assessments;
				}

				if (($config['filters']['schema'] ?? '') === 'item') {
					return $items;
				}

				return [];
			}
		);

		return new AssessmentGradeGuard($objectService, $this->createMock(LoggerInterface::class));
	}//end guard()

	/**
	 * An Assessment row that references the given item ids.
	 *
	 * @param array<int,string> $itemIds The referenced item ids.
	 *
	 * @return array<string,mixed>
	 */
	private static function assessment(array $itemIds): array {
		return ['uuid' => 'assessment-1', 'itemRefs' => array_map(static fn (string $id): array => ['itemId' => $id], $itemIds)];
	}//end assessment()

	/**
	 * An extended-text item: only a human can score it, even when it carries a model answer.
	 *
	 * @param string $uuid The item uuid.
	 *
	 * @return array<string,mixed>
	 */
	private static function essayItem(string $uuid): array {
		return ['uuid' => $uuid, 'interactionType' => 'extendedText', 'correctResponse' => 'model answer'];
	}//end essayItem()

	/**
	 * A choice item with a correct response: scored automatically on submit.
	 *
	 * @param string $uuid The item uuid.
	 *
	 * @return array<string,mixed>
	 */
	private static function choiceItem(string $uuid): array {
		return ['uuid' => $uuid, 'interactionType' => 'choice', 'correctResponse' => 'A'];
	}//end choiceItem()

	/**
	 * A result without an assessment id is refused.
	 *
	 * @return void
	 */
	public function testAResultWithoutAnAssessmentIsRefused(): void {
		$guard = $this->guard(assessments: [self::assessment(['q1'])]);

		$verdict = $guard->check(['tenant_id' => 'tenant-a', 'responses' => []], 'grade', 'teacher');

		self::assertDenied($verdict);
	}//end testAResultWithoutAnAssessmentIsRefused()

	/**
	 * A result whose assessment can not be found is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownAssessmentIsRefused(): void {
		$guard = $this->guard(assessments: []);

		self::assertDenied($guard->check(self::submitted(), 'grade', 'teacher'));
	}//end testAnUnknownAssessmentIsRefused()

	/**
	 * An assessment without items has nothing to wait for.
	 *
	 * @return void
	 */
	public function testAnAssessmentWithoutItemsMayBeGraded(): void {
		$guard = $this->guard(assessments: [['uuid' => 'assessment-1']]);

		self::assertAllowed($guard->check(self::submitted(), 'grade', 'teacher'));
	}//end testAnAssessmentWithoutItemsMayBeGraded()

	/**
	 * An essay with no score blocks the grade transition, and the reason is shown.
	 *
	 * @return void
	 */
	public function testAnUnscoredEssayBlocksGrading(): void {
		$guard = $this->guard(assessments: [self::assessment(['q1'])], items: [self::essayItem('q1')]);

		$verdict = $guard->check(self::submitted(responses: [['itemId' => 'q1', 'answer' => 'text']]), 'grade', 'teacher');

		self::assertDenied($verdict);
		self::assertStringContainsString('manual scoring', (string)$verdict->getMessage());
	}//end testAnUnscoredEssayBlocksGrading()

	/**
	 * An essay with no response at all blocks the grade transition too.
	 *
	 * @return void
	 */
	public function testAnEssayWithoutAResponseBlocksGrading(): void {
		$guard = $this->guard(assessments: [self::assessment(['q1'])], items: [self::essayItem('q1')]);

		self::assertDenied($guard->check(self::submitted(responses: []), 'grade', 'teacher'));
	}//end testAnEssayWithoutAResponseBlocksGrading()

	/**
	 * A manual score lets the essay through.
	 *
	 * @return void
	 */
	public function testAManuallyScoredEssayMayBeGraded(): void {
		$guard = $this->guard(assessments: [self::assessment(['q1'])], items: [self::essayItem('q1')]);

		$verdict = $guard->check(self::submitted(responses: [['itemId' => 'q1', 'manualScore' => 0]]), 'grade', 'teacher');

		self::assertAllowed($verdict, 'A score of zero is still a score.');
	}//end testAManuallyScoredEssayMayBeGraded()

	/**
	 * An auto score is an acceptable fallback for an item with no correct response (#199).
	 *
	 * @return void
	 */
	public function testAnAutoScoreCountsWhenThereIsNoManualScore(): void {
		$guard = $this->guard(assessments: [self::assessment(['q1'])], items: [self::essayItem('q1')]);

		$verdict = $guard->check(self::submitted(responses: [['itemId' => 'q1', 'autoScore' => 2]]), 'grade', 'teacher');

		self::assertAllowed($verdict);
	}//end testAnAutoScoreCountsWhenThereIsNoManualScore()

	/**
	 * An item with a null correct response needs a human even when it is not extended text.
	 *
	 * @return void
	 */
	public function testAnItemWithoutACorrectResponseNeedsAScore(): void {
		$item = ['uuid' => 'q1', 'interactionType' => 'choice', 'correctResponse' => null];
		$guard = $this->guard(assessments: [self::assessment(['q1'])], items: [$item]);

		self::assertDenied($guard->check(self::submitted(responses: [['itemId' => 'q1']]), 'grade', 'teacher'));
	}//end testAnItemWithoutACorrectResponseNeedsAScore()

	/**
	 * An attempt of auto-scored items only may be graded straight away.
	 *
	 * @return void
	 */
	public function testAnAutoScoredOnlyAttemptMayBeGraded(): void {
		$guard = $this->guard(assessments: [self::assessment(['q1', 'q2'])], items: [self::choiceItem('q1'), self::choiceItem('q2')]);

		self::assertAllowed($guard->check(self::submitted(responses: [['itemId' => 'q1'], ['itemId' => 'q2']]), 'grade', 'teacher'));
	}//end testAnAutoScoredOnlyAttemptMayBeGraded()

	/**
	 * One unscored essay among scored items still blocks.
	 *
	 * @return void
	 */
	public function testOneUnscoredEssayAmongScoredItemsBlocks(): void {
		$guard = $this->guard(
			assessments: [self::assessment(['q1', 'q2', 'q3'])],
			items: [self::choiceItem('q1'), self::essayItem('q2'), self::essayItem('q3')]
		);
		$responses = [
			['itemId' => 'q1', 'autoScore' => 1],
			['itemId' => 'q2', 'manualScore' => 3],
			['itemId' => 'q3'],
		];

		self::assertDenied($guard->check(self::submitted(responses: $responses), 'grade', 'teacher'));
	}//end testOneUnscoredEssayAmongScoredItemsBlocks()

	/**
	 * Items come back as OpenRegister entities and are read through their serialisation.
	 *
	 * @return void
	 */
	public function testItemsReturnedAsEntitiesAreRead(): void {
		$entity = (new ObjectEntity())->hydrateObject(array_merge(self::essayItem('q1'), ['@self' => ['uuid' => 'q1']]));
		$guard = $this->guard(assessments: [self::assessment(['q1'])], items: [$entity]);

		self::assertDenied($guard->check(self::submitted(responses: []), 'grade', 'teacher'));
	}//end testItemsReturnedAsEntitiesAreRead()

	/**
	 * Both lookups stay inside the result's own tenant, and the items are fetched in one query.
	 *
	 * @return void
	 */
	public function testLookupsAreTenantScopedAndBulk(): void {
		$configs = [];
		$guard = $this->guard(
			assessments: [self::assessment(['q1', 'q2'])],
			items: [self::choiceItem('q1'), self::choiceItem('q2')],
			configs: $configs
		);

		$guard->check(self::submitted(), 'grade', 'teacher');

		self::assertCount(2, $configs);
		self::assertSame(['register' => 'learniq', 'schema' => 'exam', 'tenant_id' => 'tenant-a'], $configs[0]['filters']);
		self::assertSame(['assessment-1'], $configs[0]['ids']);
		self::assertSame(['register' => 'learniq', 'schema' => 'item', 'tenant_id' => 'tenant-a'], $configs[1]['filters']);
		self::assertSame(['q1', 'q2'], $configs[1]['ids']);
	}//end testLookupsAreTenantScopedAndBulk()

	/**
	 * Without a tenant id the lookup carries no tenant filter.
	 *
	 * @return void
	 */
	public function testNoTenantMeansNoTenantFilter(): void {
		$configs = [];
		$guard = $this->guard(assessments: [self::assessment([])], configs: $configs);

		$guard->check(['assessmentId' => 'assessment-1', 'responses' => []], 'grade', 'teacher');

		self::assertArrayNotHasKey('tenant_id', $configs[0]['filters']);
	}//end testNoTenantMeansNoTenantFilter()
}//end class
