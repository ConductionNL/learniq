<?php

/**
 * Unit tests for the proctoring review queue rows and decisions.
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
use OCA\Learniq\Proctoring\ReviewContext;
use OCA\Learniq\Proctoring\ReviewQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rows are one per pending flag; a decision changes exactly one pending flag.
 */
#[CoversClass(ReviewQueue::class)]
#[CoversClass(ReviewContext::class)]
#[CoversClass(FlagDecision::class)]
class ReviewQueueTest extends TestCase {

	/**
	 * Two sessions: one with a pending and a decided flag, one with a pending flag.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function sessions(): array {
		return [
			[
				'@self' => ['id' => 's-1'],
				'learnerId' => 'anna',
				'provider' => 'native',
				'assessmentResultId' => 'r-1',
				'flags' => [
					['flagId' => 'f-1', 'kind' => 'tab-hidden', 'occurredAt' => '2026-12-01T10:05:00Z'],
					['flagId' => 'f-2', 'kind' => 'window-blur', 'occurredAt' => '2026-12-01T10:01:00Z', 'reviewDecision' => 'allowed'],
				],
			],
			[
				'id' => 's-2',
				'learnerId' => 'bram',
				'flags' => [
					['flagId' => 'f-3', 'kind' => 'fullscreen-exit', 'occurredAt' => '2026-12-01T09:00:00Z', 'reviewDecision' => 'pending'],
				],
			],
			['flags' => [['flagId' => 'f-9']]],
		];
	}

	/**
	 * Only pending flags become rows, oldest first, with the ids the actions use.
	 */
	public function testRowsListOnlyPendingFlagsOldestFirst(): void {
		$rows = (new ReviewQueue())->rows(sessions: $this->sessions());

		$this->assertSame(['s-2--f-3', 's-1--f-1'], array_column($rows, 'id'));
		$this->assertSame('s-1', $rows[1]['sessionId']);
		$this->assertSame('f-1', $rows[1]['flagId']);
		$this->assertSame('tab-hidden', $rows[1]['kind']);
		$this->assertSame('anna', $rows[1]['learnerId']);
		$this->assertSame('r-1', $rows[1]['assessmentResultId']);
		$this->assertSame('', $rows[0]['provider']);
	}

	/**
	 * A session whose flags are not a list gives no rows.
	 */
	public function testRowsSkipMalformedFlags(): void {
		$rows = (new ReviewQueue())->rows(sessions: [['id' => 's', 'flags' => 'x'], ['id' => 't', 'flags' => ['no']]]);

		$this->assertSame([], $rows);
	}

	/**
	 * A decision sets only the named pending flag and keeps the others as stored.
	 */
	public function testDecidedFlagsChangesOnlyTheNamedFlag(): void {
		$session = $this->sessions()[0];

		$flags = (new ReviewQueue())->decidedFlags(session: $session, decision: new FlagDecision(flagId: 'f-1', decision: 'annulled'));

		$this->assertNotNull($flags);
		$this->assertSame('annulled', $flags[0]['reviewDecision']);
		$this->assertSame($session['flags'][1], $flags[1]);
	}

	/**
	 * A decided flag, an unknown flag or another decision is refused.
	 */
	public function testDecidedFlagsRefusesWhatCannotBeDecided(): void {
		$queue = new ReviewQueue();
		$session = $this->sessions()[0];

		$this->assertNull($queue->decidedFlags(session: $session, decision: new FlagDecision(flagId: 'f-2', decision: 'annulled')));
		$this->assertNull($queue->decidedFlags(session: $session, decision: new FlagDecision(flagId: 'nope', decision: 'allowed')));
		$this->assertNull($queue->decidedFlags(session: $session, decision: new FlagDecision(flagId: 'f-1', decision: 'pending')));
		$this->assertNull($queue->decidedFlags(session: $session, decision: new FlagDecision(flagId: '', decision: 'allowed')));
	}

	/**
	 * The id is read from @self first, then id, then uuid.
	 */
	public function testIdOfReadsEveryKey(): void {
		$queue = new ReviewQueue();

		$this->assertSame('a', $queue->idOf(session: ['@self' => ['id' => 'a'], 'id' => 'b']));
		$this->assertSame('b', $queue->idOf(session: ['id' => 'b']));
		$this->assertSame('c', $queue->idOf(session: ['uuid' => 'c']));
		$this->assertSame('', $queue->idOf(session: []));
	}
	/**
	 * Context adds the learner's name, the title and the minutes; a missing lookup keeps the id.
	 */
	public function testWithContextAddsNamesTitlesAndMinutes(): void {
		$queue = new ReviewQueue();
		$rows = $queue->rows(sessions: $this->sessions());

		$rows = $queue->withContext(
			rows: $rows,
			context: new ReviewContext(
				results: ['r-1' => ['assessmentId' => 'e-1', 'startedAt' => '2026-12-01T09:53:30Z']],
				titles: ['e-1' => 'Final exam'],
				names: ['anna' => 'Anna de Vries', 'bram' => ' '],
			),
		);

		$this->assertSame('Final exam', $rows[1]['assessmentTitle']);
		$this->assertSame('Anna de Vries', $rows[1]['learnerName']);
		$this->assertSame(11, $rows[1]['minutesIn']);
		$this->assertSame('', $rows[0]['assessmentTitle']);
		$this->assertSame('bram', $rows[0]['learnerName']);
		$this->assertNull($rows[0]['minutesIn']);
	}

	/**
	 * A result's own title wins, and a flag before the start has no minutes.
	 */
	public function testWithContextPrefersTheResultTitle(): void {
		$queue = new ReviewQueue();
		$rows = [['assessmentResultId' => 'r', 'learnerId' => 'x', 'occurredAt' => '2026-12-01T09:00:00Z']];

		$rows = $queue->withContext(
			rows: $rows,
			context: new ReviewContext(
				results: ['r' => ['assessmentTitle' => 'Quiz', 'assessmentId' => 'e', 'startedAt' => '2026-12-01T10:00:00Z']],
				titles: ['e' => 'Other'],
			),
		);

		$this->assertSame('Quiz', $rows[0]['assessmentTitle']);
		$this->assertSame('x', $rows[0]['learnerName']);
		$this->assertNull($rows[0]['minutesIn']);
	}
}
