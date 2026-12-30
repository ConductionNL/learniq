<?php

/**
 * Unit tests for LearnerMergeGuard: a learner merge goes ahead only when the merge service names no refusal.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Learniq\Kernel\Contracts\LearnerMergeServiceInterface;
use OCA\Learniq\Lifecycle\LearnerMergeGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Learniq\Lifecycle\LearnerMergeGuard::class)]
class LearnerMergeGuardTest extends TestCase {

	/**
	 * Without a refusal the merge is allowed and nothing is logged.
	 *
	 * @return void
	 */
	public function testAMergeWithoutARefusalIsAllowed(): void {
		$profile = ['id' => 'learner-1', 'mergeInto' => 'learner-2'];
		$service = $this->createMock(LearnerMergeServiceInterface::class);
		$service->expects($this->once())->method('refusalReason')->with($profile)->willReturn(null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');

		$result = (new LearnerMergeGuard(mergeService: $service, logger: $logger))->check($profile, 'merge', 'admin');

		self::assertTrue($result->isAllowed());
		self::assertNull($result->getMessage());
	}//end testAMergeWithoutARefusalIsAllowed()

	/**
	 * A refusal denies the merge with the service's reason in the message, and is logged.
	 *
	 * @return void
	 */
	public function testARefusedMergeIsDeniedWithItsReason(): void {
		$service = $this->createMock(LearnerMergeServiceInterface::class);
		$service->method('refusalReason')->willReturn('the target learner is archived');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'[LearnerMergeGuard] Merge refused: {reason}.',
			['reason' => 'the target learner is archived']
		);

		$result = (new LearnerMergeGuard(mergeService: $service, logger: $logger))->check(['id' => 'learner-1'], 'merge', 'admin');

		self::assertFalse($result->isAllowed());
		self::assertSame('This merge is refused: the target learner is archived.', $result->getMessage());
	}//end testARefusedMergeIsDeniedWithItsReason()
}//end class
