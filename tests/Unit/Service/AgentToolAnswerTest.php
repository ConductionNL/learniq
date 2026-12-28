<?php

/**
 * Tests for AgentToolAnswer: the answer envelopes of the agent tools.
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
 * @spec openspec/specs/mcp-tool-surface/spec.md#requirement-write-actions-are-curated-tools-with-declared-scope-req-007
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AgentToolAnswer;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AgentToolAnswer.
 */
#[CoversClass(\OCA\Learniq\Service\AgentToolAnswer::class)]
class AgentToolAnswerTest extends TestCase {

	/**
	 * The answer over a user manager that knows only "daan".
	 *
	 * @return AgentToolAnswer
	 */
	private function answer(): AgentToolAnswer {
		$daan = $this->createMock(IUser::class);
		$daan->method('getDisplayName')->willReturn('Meester Daan');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($uid === 'daan' ? $daan : null));

		return new AgentToolAnswer(userManager: $users);
	}//end answer()

	/**
	 * A success puts ok first and keeps the data.
	 *
	 * @return void
	 */
	public function testSuccessEnvelope(): void {
		self::assertSame(['ok' => true, 'id' => 'x', 'count' => 2], $this->answer()->success(['id' => 'x', 'count' => 2]));
		self::assertSame(['ok' => true], $this->answer()->success([]));
	}//end testSuccessEnvelope()

	/**
	 * An error carries its code and message.
	 *
	 * @return void
	 */
	public function testErrorEnvelope(): void {
		self::assertSame(
			['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Not yours']],
			$this->answer()->error(code: 'forbidden', message: 'Not yours')
		);
	}//end testErrorEnvelope()

	/**
	 * A known user is named; an unknown one reads as the uid; an empty uid is empty.
	 *
	 * @return void
	 */
	public function testDisplayName(): void {
		$answer = $this->answer();
		self::assertSame('Meester Daan', $answer->displayName('daan'));
		self::assertSame('ghost', $answer->displayName('ghost'));
		self::assertSame('', $answer->displayName(''));
	}//end testDisplayName()
}//end class
