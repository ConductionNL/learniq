<?php

/**
 * Learniq LearnerGroupLabelRestamp unit tests.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LearnerGroupLabelRestamp;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the ways LearnerGroupLabelRestamp leaves a profile alone.
 */
class LearnerGroupLabelRestampTest extends TestCase {

	/**
	 * An empty profile id reads and writes nothing.
	 *
	 * @return void
	 */
	public function testEmptyIdIsNotRestamped(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');
		$objectService->expects($this->never())->method('saveObject');

		$restamp = new LearnerGroupLabelRestamp($objectService, $this->createStub(IUserManager::class), $this->createStub(LoggerInterface::class));

		$this->assertFalse($restamp->restamp(''));
	}//end testEmptyIdIsNotRestamped()

	/**
	 * A profile that is not found, or found under another id, is not written.
	 *
	 * @return void
	 */
	public function testMissingProfileIsNotWritten(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([['id' => 'other-profile']]);
		$objectService->expects($this->never())->method('saveObject');

		$restamp = new LearnerGroupLabelRestamp($objectService, $this->createStub(IUserManager::class), $this->createStub(LoggerInterface::class));

		$this->assertFalse($restamp->restamp('profile-1'));
	}//end testMissingProfileIsNotWritten()

	/**
	 * A read that fails is logged and answers false instead of throwing.
	 *
	 * @return void
	 */
	public function testFailedReadIsLoggedAndAnswersFalse(): void {
		$objectService = $this->createStub(ObjectService::class);
		$objectService->method('findAll')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not be written'),
			$this->callback(static fn(array $context): bool => $context['id'] === 'profile-1' && $context['msg'] === 'down')
		);

		$restamp = new LearnerGroupLabelRestamp($objectService, $this->createStub(IUserManager::class), $logger);

		$this->assertFalse($restamp->restamp('profile-1'));
	}//end testFailedReadIsLoggedAndAnswersFalse()
}//end class
