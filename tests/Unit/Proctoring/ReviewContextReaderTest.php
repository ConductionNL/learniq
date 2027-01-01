<?php

/**
 * Unit tests for the proctoring review context reader.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Proctoring
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Proctoring;

use OCA\Learniq\Proctoring\FlagDecision;
use OCA\Learniq\Proctoring\ReviewContextReader;
use OCA\Learniq\Proctoring\ReviewSessions;
use OCP\IUserManager;
use OCA\Learniq\Proctoring\ReviewContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each result, title and name is read once; empty ids are not read.
 */
#[CoversClass(ReviewContextReader::class)]
#[CoversClass(FlagDecision::class)]
#[UsesClass(ReviewContext::class)]
class ReviewContextReaderTest extends TestCase {

	/**
	 * Two rows of one learner and one result read that result and name once.
	 */
	public function testReadLooksUpEachIdOnce(): void {
		$sessions = $this->createMock(ReviewSessions::class);
		$sessions->expects($this->exactly(2))->method('one')->willReturnMap([
			[ReviewSessions::RESULT, 'r-1', ['assessmentId' => 'e-1', 'startedAt' => '2026-12-01T10:00:00Z']],
			[ReviewSessions::EXAM, 'e-1', ['title' => 'Final exam']],
		]);
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->once())->method('getDisplayName')->with('anna')->willReturn('Anna de Vries');
		$rows = [
			['assessmentResultId' => 'r-1', 'learnerId' => 'anna'],
			['assessmentResultId' => 'r-1', 'learnerId' => 'anna'],
			['assessmentResultId' => '', 'learnerId' => ''],
		];

		$context = (new ReviewContextReader(sessions: $sessions, userManager: $users))->read(rows: $rows);

		$this->assertSame('Final exam', $context->titleFor(row: $rows[0]));
		$this->assertSame('Anna de Vries', $context->nameFor(row: $rows[0]));
		$this->assertSame('2026-12-01T10:00:00Z', $context->startedAtFor(row: $rows[0]));
	}

	/**
	 * A decision is valid only with a flag id and allowed or annulled.
	 */
	public function testFlagDecisionValidity(): void {
		$this->assertTrue((new FlagDecision(flagId: 'f', decision: 'allowed'))->isValid());
		$this->assertTrue((new FlagDecision(flagId: 'f', decision: 'annulled'))->isValid());
		$this->assertFalse((new FlagDecision(flagId: 'f', decision: 'pending'))->isValid());
		$this->assertFalse((new FlagDecision(flagId: '', decision: 'allowed'))->isValid());
	}
}
