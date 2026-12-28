<?php

/**
 * Tests for CredentialReissueRun: the history fields a reissue writes.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/certification/spec.md#requirement-a-reissue-keeps-who-and-when-and-records-why
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialReissueRun;
use OCA\Learniq\Service\ReissueDecision;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CredentialReissueRun.
 */
#[CoversClass(\OCA\Learniq\Service\CredentialReissueRun::class)]
#[UsesClass(\OCA\Learniq\Service\ReissueDecision::class)]
class CredentialReissueRunTest extends TestCase {

	/**
	 * A reissue records when, the next count, why, by whom and in which run.
	 *
	 * @return void
	 */
	public function testHistoryFields(): void {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('admin-anna');
		$run = new CredentialReissueRun(runId: 'run-7', decision: new ReissueDecision(actor: $actor, reason: 'Naam gecorrigeerd'));

		self::assertSame('run-7', $run->runId);
		self::assertSame(
			[
				'reissuedAt' => '2026-12-09T10:00:00+00:00',
				'reissueCount' => 3,
				'reissueReason' => 'Naam gecorrigeerd',
				'reissuedBy' => 'admin-anna',
				'reissueRunId' => 'run-7',
			],
			$run->historyFields(previousCount: 2, now: '2026-12-09T10:00:00+00:00')
		);
	}//end testHistoryFields()
}//end class
