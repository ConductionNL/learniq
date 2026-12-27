<?php

/**
 * Unit tests for LtiAgsGradeEntryResolver.
 *
 * A pulled AGS score message for a known placement becomes one concept
 * GradeEntry; a message without an id or CloudEvent data, an orphaned
 * message and a redelivered one become nothing.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\BackgroundJob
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
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.7
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.8
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.9
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\BackgroundJob;

use OCA\Learniq\BackgroundJob\LtiAgsGradeEntryResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for the message-to-GradeEntry resolution of the AGS score poll.
 */
class LtiAgsGradeEntryResolverTest extends TestCase {

	/**
	 * The GradeEntry rows the store reports as already existing.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $existingGradeEntries = [];

	/**
	 * A resolver over a store holding one placement for `deployment-1`.
	 *
	 * @return LtiAgsGradeEntryResolver
	 */
	private function resolver(): LtiAgsGradeEntryResolver {
		$placement = [
			'id' => 'placement-1',
			'openconnectorDeploymentId' => 'deployment-1',
			'curriculumPlanId' => 'plan-1',
			'gradeEntryComponentId' => 'component-1',
			'gradeScaleId' => '',
			'tenant_id' => 'tenant-1',
		];

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(null);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($placement): array {
				$filters = ($config['filters'] ?? []);
				$schema  = ($filters['schema'] ?? '');
				if ($schema === 'lti-tool-placement' && ($filters['openconnectorDeploymentId'] ?? null) === 'deployment-1') {
					return OrEntityFactory::makeMany([$placement], 'lti-tool-placement');
				}

				if ($schema === 'grade-entry') {
					$matching = array_filter(
						$this->existingGradeEntries,
						static fn (array $entry): bool => $entry['ltiToolPlacementId'] === ($filters['ltiToolPlacementId'] ?? null)
							&& $entry['ltiAgsResultId'] === ($filters['ltiAgsResultId'] ?? null)
					);
					return OrEntityFactory::makeMany(array_values($matching), 'grade-entry');
				}

				return [];
			}
		);

		return new LtiAgsGradeEntryResolver(objectService: $objectService, logger: new NullLogger());
	}//end resolver()

	/**
	 * A pulled message as the pull endpoint returns it.
	 *
	 * @param string $id         The message id (the AGS result id).
	 * @param string $deployment The deployment uuid in the CloudEvent data.
	 *
	 * @return array<string,mixed>
	 */
	private function message(string $id, string $deployment): array {
		return [
			'id' => $id,
			'payload' => [
				'data' => [
					'deploymentUuid' => $deployment,
					'score' => ['userId' => 'learner-1', 'scoreGiven' => 8.5, 'scoreMaximum' => 10],
				],
			],
		];
	}//end message()

	/**
	 * A message for a known placement becomes a concept GradeEntry on it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.7
	 */
	public function testAMessageForAKnownPlacementBecomesAConceptGradeEntry(): void {
		$entry = $this->resolver()->gradeEntryForMessage(message: $this->message(id: 'msg-1', deployment: 'deployment-1'));

		self::assertIsArray($entry);
		self::assertSame('lti-ags', $entry['sourceKind']);
		self::assertSame('component-1', $entry['componentId']);
		self::assertSame('plan-1', $entry['curriculumPlanId']);
		self::assertSame('placement-1', $entry['ltiToolPlacementId']);
		self::assertSame('msg-1', $entry['ltiAgsResultId']);
		self::assertSame('learner-1', $entry['learnerId']);
		self::assertSame('concept', $entry['lifecycle']);
		self::assertSame(8.5, $entry['value']);
	}//end testAMessageForAKnownPlacementBecomesAConceptGradeEntry()

	/**
	 * A redelivered result becomes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.8
	 */
	public function testARedeliveredResultBecomesNothing(): void {
		$this->existingGradeEntries = [['ltiToolPlacementId' => 'placement-1', 'ltiAgsResultId' => 'msg-1']];

		self::assertNull($this->resolver()->gradeEntryForMessage(message: $this->message(id: 'msg-1', deployment: 'deployment-1')));
	}//end testARedeliveredResultBecomesNothing()

	/**
	 * A message without an id, without data, or for an unknown deployment
	 * becomes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.9
	 */
	public function testUnusableMessagesBecomeNothing(): void {
		$resolver = $this->resolver();

		$withoutId = $this->message(id: '', deployment: 'deployment-1');
		self::assertNull($resolver->gradeEntryForMessage(message: $withoutId));
		self::assertNull($resolver->gradeEntryForMessage(message: ['id' => 'msg-2', 'payload' => 'not an event']));
		self::assertNull($resolver->gradeEntryForMessage(message: $this->message(id: 'msg-3', deployment: 'deployment-unknown')));
	}//end testUnusableMessagesBecomeNothing()
}//end class
