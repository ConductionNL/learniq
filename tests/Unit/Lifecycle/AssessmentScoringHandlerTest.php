<?php

/**
 * Tests for AssessmentScoringHandler as an OpenRegister lifecycle guard.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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

namespace OCA\Learniq\Tests\Unit\Lifecycle;

require_once __DIR__.'/../../Support/TestDoubles.php';

use OCA\Learniq\Lifecycle\AssessmentScoringHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The submit guard refuses an attempt whose parent Assessment can not be
 * resolved (learniq#983), and the scoring it hands the action is unchanged.
 *
 * Fixtures are the object OpenRegister hands a guard: the flat AssessmentResult
 * with the lifecycle field already at `submitted`.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\AssessmentScoringHandler::class)]
#[UsesClass(\OCA\Learniq\Lifecycle\ResponseScoring::class)]
#[UsesClass(\OCA\Learniq\Lifecycle\TenantScopedQuery::class)]
#[UsesClass(\OCA\Learniq\Support\ResultArrays::class)]
class AssessmentScoringHandlerTest extends TestCase {

	/**
	 * Build the handler over the given Assessment and Item fixtures.
	 *
	 * @param TestCase $test The test that owns the mocks.
	 * @param array<string,mixed>|null $assessment The parent Assessment, or null when unreachable.
	 * @param array<string,array<string,mixed>> $items Item fixtures by uuid.
	 *
	 * @return AssessmentScoringHandler
	 */
	public static function makeHandler(TestCase $test, ?array $assessment, array $items = []): AssessmentScoringHandler {
		$objectService = \OCA\Learniq\Tests\Support\TestDoubles::mock($test, ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use ($assessment, $items): array {
				$uuid = ($config['ids'][0] ?? '');
				if ($config['filters']['schema'] === 'exam') {
					if ($assessment === null) {
						return [];
					}

					return [$assessment];
				}

				if (isset($items[$uuid]) === true) {
					return [$items[$uuid]];
				}

				return [];
			}
		);

		$logger = \OCA\Learniq\Tests\Support\TestDoubles::mock($test, LoggerInterface::class);

		return new AssessmentScoringHandler($objectService, $logger);
	}//end makeHandler()

	/**
	 * The submitted AssessmentResult as OpenRegister saves it.
	 *
	 * @return array<string,mixed>
	 */
	public static function submittedResult(): array {
		return [
			'id' => 'result-1',
			'lifecycle' => 'submitted',
			'assessmentId' => 'exam-1',
			'tenant_id' => 'tenant-1',
			'responses' => [
				['itemId' => 'item-choice', 'response' => 'B', 'autoScore' => 99],
				['itemId' => 'item-essay', 'response' => 'My essay.', 'autoScore' => 99],
			],
		];
	}//end submittedResult()

	/**
	 * OpenRegister only runs a guard that implements its interface.
	 *
	 * @return void
	 */
	public function testImplementsTheGuardInterface(): void {
		self::assertInstanceOf(LifecycleGuardInterface::class, self::makeHandler($this, null));
	}//end testImplementsTheGuardInterface()

	/**
	 * An unreachable parent Assessment refuses the submit, as the old guard did.
	 *
	 * @return void
	 */
	public function testUnreachableAssessmentRefusesSubmit(): void {
		$result = self::makeHandler($this, null)->check(self::submittedResult(), 'submit', 'learner-1');

		self::assertFalse($result->isAllowed());
		self::assertNotSame('', (string)$result->getMessage());
	}//end testUnreachableAssessmentRefusesSubmit()

	/**
	 * A reachable parent Assessment allows the submit.
	 *
	 * @return void
	 */
	public function testReachableAssessmentAllowsSubmit(): void {
		$handler = self::makeHandler($this, ['id' => 'exam-1', 'itemRefs' => []]);

		self::assertTrue($handler->check(self::submittedResult(), 'submit', 'learner-1')->isAllowed());
	}//end testReachableAssessmentAllowsSubmit()

	/**
	 * An attempt with no responses has nothing to score and is allowed.
	 *
	 * @return void
	 */
	public function testAttemptWithoutResponsesIsAllowed(): void {
		$object = self::submittedResult();
		$object['responses'] = [];

		self::assertTrue(self::makeHandler($this, null)->check($object, 'submit', 'learner-1')->isAllowed());
	}//end testAttemptWithoutResponsesIsAllowed()

	/**
	 * Answers are stored as `{value: X}`: TakeAssessmentView and the portal
	 * write that shape, ItemAnalysisService and AssessmentScoringView read it.
	 * Scoring compares X with the correct response, so a right answer earns its
	 * points and a wrong one does not; a bare value still scores as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#requirement-auto-scoring-reads-the-stored-answer-shape
	 * @spec openspec/specs/assessment/spec.md#scenario-a-wrapped-correct-answer-earns-its-points
	 */
	public function testTheStoredValueShapeIsScored(): void {
		$handler = self::makeHandler(
			$this,
			['id' => 'exam-1', 'itemRefs' => [['itemId' => 'item-choice', 'points' => 2], ['itemId' => 'item-order', 'points' => 4]]],
			[
				'item-choice' => ['interactionType' => 'choice', 'correctResponse' => 'B', 'maxScore' => 1],
				'item-order' => ['interactionType' => 'order', 'correctResponse' => ['C', 'A', 'B'], 'maxScore' => 4],
				'item-wrong' => ['interactionType' => 'choice', 'correctResponse' => 'B', 'maxScore' => 1],
				'item-bare' => ['interactionType' => 'choice', 'correctResponse' => 'B', 'maxScore' => 1],
			]
		);
		$result = self::submittedResult();
		$result['responses'] = [
			['itemId' => 'item-choice', 'response' => ['value' => 'B'], 'autoScore' => null],
			['itemId' => 'item-order', 'response' => ['value' => ['C', 'A', 'B']], 'autoScore' => null],
			['itemId' => 'item-wrong', 'response' => ['value' => 'A'], 'autoScore' => null],
			['itemId' => 'item-bare', 'response' => 'B', 'autoScore' => null],
		];

		$scored = $handler->score($result);

		self::assertNotNull($scored);
		self::assertSame(2.0, $scored['responses'][0]['autoScore']);
		self::assertSame(4.0, $scored['responses'][1]['autoScore']);
		self::assertSame(0.0, $scored['responses'][2]['autoScore']);
		self::assertSame(1.0, $scored['responses'][3]['autoScore']);
	}//end testTheStoredValueShapeIsScored()
	/**
	 * OpenRegister's findAll() answers with ObjectEntity instances, not arrays.
	 * The handler read them as arrays and a learner's hand-in died with a
	 * TypeError (500); it must score the same as with plain rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-handing-in-scores-the-closed-items
	 */
	public function testFindAllEntitiesAreReadAsRows(): void {
		$entity = static function (string $uuid, array $data): ObjectEntity {
			return (new ObjectEntity())->hydrateObject(object: array_merge($data, ['@self' => ['uuid' => $uuid]]));
		};
		$objectService = $this->getMockBuilder(className: ObjectService::class)->disableOriginalConstructor()->getMock();
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use ($entity): array {
				if ($config['filters']['schema'] === 'exam') {
					return [$entity('exam-1', ['itemRefs' => [['itemId' => 'item-choice', 'points' => 2]]])];
				}

				return [$entity('item-choice', ['interactionType' => 'choice', 'correctResponse' => 'B', 'maxScore' => 1])];
			}
		);
		$handler = new AssessmentScoringHandler(objectService: $objectService, logger: $this->getMockBuilder(className: LoggerInterface::class)->getMock());
		$result = self::submittedResult();
		$result['responses'] = [['itemId' => 'item-choice', 'response' => ['value' => 'B'], 'autoScore' => null]];

		self::assertTrue(condition: $handler->check(object: $result, action: 'submit', userId: 'learner-1')->isAllowed());
		$scored = $handler->score(result: $result);
		self::assertNotNull(actual: $scored);
		self::assertSame(expected: 2.0, actual: $scored['responses'][0]['autoScore']);
	}//end testFindAllEntitiesAreReadAsRows()

	/**
	 * Every response naming an item gets its auto score and keeps its key;
	 * one without an item is left exactly as it came; the rest of the result
	 * is untouched and the count is logged once.
	 *
	 * @return void
	 */
	public function testEveryResponseIsScoredInPlaceAndCounted(): void {
		$queries = [];
		$objectService = $this->getMockBuilder(ObjectService::class)->disableOriginalConstructor()->getMock();
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use (&$queries): array {
				$queries[] = [$config['filters']['schema'], ($config['ids'][0] ?? ''), ($config['filters']['tenant_id'] ?? null)];
				if ($config['filters']['schema'] === 'exam') {
					return [['id' => 'exam-1', 'itemRefs' => [['itemId' => 'item-choice', 'points' => 3], ['points' => 9]]]];
				}

				return [['interactionType' => 'choice', 'correctResponse' => 'B', 'maxScore' => 1]];
			}
		);
		$logged = [];
		$logger = $this->getMockBuilder(LoggerInterface::class)->getMock();
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);
		$handler = new AssessmentScoringHandler($objectService, $logger);

		$scored = $handler->score(
			[
				'assessmentId' => 'exam-1',
				'tenant_id' => 'tenant-1',
				'note' => 'kept',
				'responses' => [
					'first' => ['itemId' => 'item-choice', 'response' => 'B', 'autoScore' => 99],
					'second' => ['response' => 'no item', 'autoScore' => 7],
					'third' => ['itemId' => 'item-other', 'response' => 'A'],
				],
			]
		);

		self::assertSame(
			[
				'assessmentId' => 'exam-1',
				'tenant_id' => 'tenant-1',
				'note' => 'kept',
				'responses' => [
					'first' => ['itemId' => 'item-choice', 'response' => 'B', 'autoScore' => 3.0],
					'second' => ['response' => 'no item', 'autoScore' => 7],
					'third' => ['itemId' => 'item-other', 'response' => 'A', 'autoScore' => 0.0],
				],
			],
			$scored
		);
		self::assertSame([['[AssessmentScoringHandler] Auto-scored {count} responses for AssessmentResult.', ['count' => 3]]], $logged);
		self::assertSame('exam', $queries[0][0]);
		self::assertSame('exam-1', $queries[0][1]);
		self::assertCount(3, $queries);

		$queries = [];
		$logged = [];
		$nothing = ['assessmentId' => 'exam-1', 'responses' => []];
		self::assertSame($nothing, $handler->score($nothing));
		$noAssessment = ['responses' => [['itemId' => 'item-choice']]];
		self::assertSame($noAssessment, $handler->score($noAssessment));
		self::assertSame([], $queries);
		self::assertSame([], $logged);
	}//end testEveryResponseIsScoredInPlaceAndCounted()

	/**
	 * The auto score one response earns against one item of the given maxScore.
	 *
	 * @param array<string,mixed>|null $item     The item, or null when it is unreachable.
	 * @param mixed                    $response The learner's stored response.
	 *
	 * @return float|null
	 */
	private function autoScoreOf(?array $item, mixed $response): ?float {
		$items = [];
		if ($item !== null) {
			$items['item-1'] = $item;
		}

		$handler = self::makeHandler(test: $this, assessment: ['id' => 'exam-1', 'itemRefs' => [['itemId' => 'item-1']]], items: $items);
		$result  = ['assessmentId' => 'exam-1', 'responses' => [['itemId' => 'item-1', 'response' => $response, 'autoScore' => 99]]];

		$scored = $handler->score(result: $result);
		$this->assertNotNull(actual: $scored);
		$this->assertArrayHasKey(key: 'autoScore', array: $scored['responses'][0]);

		return $scored['responses'][0]['autoScore'];
	}//end autoScoreOf()

	/**
	 * score() refuses (null) when the parent Assessment cannot be resolved, so
	 * the client's autoScore never persists; the refusal is logged.
	 *
	 * @return void
	 */
	public function testScoreFailsClosedOnAnUnreachableAssessment(): void {
		$objectService = $this->getMockBuilder(className: ObjectService::class)->disableOriginalConstructor()->getMock();
		$objectService->expects($this->once())->method('findAll')->willReturn([]);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[AssessmentScoringHandler] Assessment {id} not found or out-of-tenant; blocking submit transition (fail-closed).',
			['id' => 'exam-1']
		);

		$handler = new AssessmentScoringHandler(objectService: $objectService, logger: $logger);
		$this->assertNull(actual: $handler->score(result: self::submittedResult()));
	}//end testScoreFailsClosedOnAnUnreachableAssessment()

	/**
	 * An item that cannot be found zeroes the client's score.
	 *
	 * @return void
	 */
	public function testAnUnreachableItemScoresZero(): void {
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: null, response: 'B'));
	}//end testAnUnreachableItemScoresZero()

	/**
	 * Items only a human can score get null, not a machine guess.
	 *
	 * @return void
	 */
	public function testItemsOnlyAHumanCanScoreGetNull(): void {
		$essay = ['interactionType' => 'extendedText', 'correctResponse' => 'B', 'maxScore' => 2];
		$this->assertNull(actual: $this->autoScoreOf(item: $essay, response: 'B'));
		$this->assertNull(actual: $this->autoScoreOf(item: ['interactionType' => 'choice', 'maxScore' => 2], response: 'B'));
		$this->assertNull(actual: $this->autoScoreOf(item: ['interactionType' => 'drawing', 'correctResponse' => 'B', 'maxScore' => 2], response: 'B'));
	}//end testItemsOnlyAHumanCanScoreGetNull()

	/**
	 * No answer scores zero; exact matching ignores case and surrounding spaces;
	 * with no maxScore anywhere a right answer is worth nothing.
	 *
	 * @return void
	 */
	public function testExactMatchScoring(): void {
		$item = ['interactionType' => 'textEntry', 'correctResponse' => ' Paris ', 'maxScore' => 2];

		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $item, response: null));
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $item, response: ['value' => null]));
		$this->assertSame(expected: 2.0, actual: $this->autoScoreOf(item: $item, response: ['value' => 'PARIS  ']));
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $item, response: 'Lyon'));
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: ['interactionType' => 'inlineChoice', 'correctResponse' => 'a'], response: 'a'));
	}//end testExactMatchScoring()

	/**
	 * Positional scoring gives a share per element in place, and nothing for a
	 * scalar answer or an empty declared answer.
	 *
	 * @return void
	 */
	public function testPositionalScoring(): void {
		$item = ['interactionType' => 'match', 'correctResponse' => ['a' => 1, 'b' => 2, 'c' => 3], 'maxScore' => 3];

		$this->assertSame(expected: 2.0, actual: $this->autoScoreOf(item: $item, response: ['a' => 1, 'b' => 2, 'c' => 4]));
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $item, response: 'a'));
		$scalarAnswer = ['interactionType' => 'gapMatch', 'correctResponse' => 'x', 'maxScore' => 3];
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $scalarAnswer, response: ['x']));
		$emptyAnswer = ['interactionType' => 'gapMatch', 'correctResponse' => [], 'maxScore' => 3];
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $emptyAnswer, response: ['x']));
		$order = ['interactionType' => 'order', 'correctResponse' => ['A', 'B', 'C'], 'maxScore' => 1];
		$this->assertSame(expected: 0.67, actual: $this->autoScoreOf(item: $order, response: ['A', 'C', 'C']));
	}//end testPositionalScoring()

	/**
	 * Hotspot scoring gives the share of required spots hit; wrong hits do not
	 * subtract, and scalars on either side count as one spot.
	 *
	 * @return void
	 */
	public function testHotspotScoring(): void {
		$item = ['interactionType' => 'hotspot', 'correctResponse' => ['h1', 'h2', 'h3', 'h4'], 'maxScore' => 4];

		$this->assertSame(expected: 2.0, actual: $this->autoScoreOf(item: $item, response: ['h1', 'h3', 'wrong']));
		$this->assertSame(expected: 1.0, actual: $this->autoScoreOf(item: $item, response: 'h2'));
		$oneSpot = ['interactionType' => 'hotspot', 'correctResponse' => 'h1', 'maxScore' => 4];
		$this->assertSame(expected: 4.0, actual: $this->autoScoreOf(item: $oneSpot, response: ['h1', 'h9']));
		$noSpots = ['interactionType' => 'hotspot', 'correctResponse' => [], 'maxScore' => 4];
		$this->assertSame(expected: 0.0, actual: $this->autoScoreOf(item: $noSpots, response: ['h1']));
	}//end testHotspotScoring()
}//end class
