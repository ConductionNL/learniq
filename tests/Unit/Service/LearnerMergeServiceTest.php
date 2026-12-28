<?php

/**
 * Unit tests for LearnerMergeService.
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
 * @spec openspec/parity/capabilities.json#gov-merge-duplicate-accounts
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LearnerMergeService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Moving the records of a merged profile when its survivor cannot be used.
 */
#[CoversClass(\OCA\Learniq\Service\LearnerMergeService::class)]
class LearnerMergeServiceTest extends TestCase {

	/**
	 * A merge without a survivor reference moves nothing and reads nothing else.
	 *
	 * @return void
	 */
	public function testNoSurvivorReferenceMovesNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::never())->method('find');
		$objects->expects(self::never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('warning')
			->with('[LearnerMergeService] Surviving profile not found; nothing moved.');

		self::assertSame(0, (new LearnerMergeService($objects, $logger))->moveRecords(['id' => 'lp-1']));
	}//end testNoSurvivorReferenceMovesNothing()

	/**
	 * A survivor that cannot be loaded is logged and nothing is moved.
	 *
	 * @return void
	 */
	public function testAnUnloadableSurvivorMovesNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willThrowException(new RuntimeException('register offline'));
		$objects->expects(self::never())->method('findAll');
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		self::assertSame(0, (new LearnerMergeService($objects, $logger))->moveRecords(['id' => 'lp-1', 'mergedInto' => 'lp-2']));
		self::assertSame(
			[
				['[LearnerMergeService] Profile {id} could not be loaded: {m}', ['id' => 'lp-2', 'm' => 'register offline']],
				['[LearnerMergeService] Surviving profile not found; nothing moved.', []],
			],
			$warnings
		);
	}//end testAnUnloadableSurvivorMovesNothing()

	/**
	 * Nothing to rewrite (no account and no id differ) searches and saves nothing.
	 *
	 * @return void
	 */
	public function testNothingToRewriteMovesNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(OrEntityFactory::make(['id' => 'lp-2', 'ncUserId' => 'milan'], 'learner-profile'));
		$objects->expects(self::never())->method('findAll');
		$objects->expects(self::never())->method('saveObject');

		$service = new LearnerMergeService($objects, $this->createMock(LoggerInterface::class));

		self::assertSame(0, $service->moveRecords(['mergedInto' => 'lp-2', 'ncUserId' => 'milan']));
	}//end testNothingToRewriteMovesNothing()
}//end class
