<?php

/**
 * Unit tests for the proctoring review queue endpoint.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ProctoringReviewController;
use OCA\Learniq\Proctoring\ReviewContextReader;
use OCA\Learniq\Proctoring\ReviewQueue;
use OCA\Learniq\Proctoring\ReviewSessions;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\Learniq\Proctoring\FlagDecision;
use OCA\Learniq\Proctoring\ReviewContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Staff get the rows and decide flags; everyone else is refused.
 */
#[CoversClass(ProctoringReviewController::class)]
#[UsesClass(ReviewQueue::class)]
#[UsesClass(ReviewContextReader::class)]
#[UsesClass(ReviewContext::class)]
#[UsesClass(FlagDecision::class)]
class ProctoringReviewControllerTest extends TestCase {

	private ReviewSessions&Stub $sessions;

	/**
	 * A stored session with one pending flag.
	 *
	 * @return array<string, mixed>
	 */
	private function session(): array {
		return [
			'id' => 's-1',
			'learnerId' => 'anna',
			'assessmentResultId' => 'r-1',
			'flags' => [['flagId' => 'f-1', 'kind' => 'tab-hidden', 'occurredAt' => '2026-12-01T10:14:00Z']],
		];
	}

	/**
	 * The controller for a caller in the given groups (null: nobody signed in).
	 *
	 * @param list<string>|null $groups   The caller's groups.
	 * @param string            $decision The body's decision.
	 *
	 * @return ProctoringReviewController
	 */
	private function controller(?array $groups, string $decision = ''): ProctoringReviewController {
		$session = $this->createStub(IUserSession::class);
		if ($groups !== null) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn('teacher');
			$session->method('getUser')->willReturn($user);
		}

		$groupManager = $this->createStub(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups ?? [], true));
		$groupManager->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => in_array($group, $groups ?? [], true));
		$users = $this->createStub(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['anna', 'Anna de Vries']]);

		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnMap([['decision', '', $decision]]);

		return new ProctoringReviewController(
			request: $request,
			userSession: $session,
			groupManager: $groupManager,
			sessions: $this->sessions,
			queue: new ReviewQueue(),
			context: new ReviewContextReader(sessions: $this->sessions, userManager: $users),
		);
	}

	protected function setUp(): void {
		$this->sessions = $this->createStub(ReviewSessions::class);
	}

	/**
	 * An instructor gets one row per pending flag with the context filled in.
	 */
	public function testIndexListsPendingFlagsForStaff(): void {
		$this->sessions->method('sessions')->willReturn([$this->session()]);
		$this->sessions->method('one')->willReturnMap([
			[ReviewSessions::RESULT, 'r-1', ['assessmentId' => 'e-1', 'startedAt' => '2026-12-01T10:02:00Z']],
			[ReviewSessions::EXAM, 'e-1', ['title' => 'Final exam']],
		]);

		$response = $this->controller(groups: ['instructors'])->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$row = $response->getData()['results'][0];
		$this->assertSame('s-1--f-1', $row['id']);
		$this->assertSame('Anna de Vries', $row['learnerName']);
		$this->assertSame('Final exam', $row['assessmentTitle']);
		$this->assertSame(12, $row['minutesIn']);
	}

	/**
	 * A learner is refused, and so is a caller who is not signed in.
	 */
	public function testIndexRefusesNonStaff(): void {
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller(groups: ['learners'])->index()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(groups: null)->index()->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller(groups: [], decision: 'allowed')->decide(sessionId: 's-1', flagId: 'f-1')->getStatus());
	}

	/**
	 * An unreadable OpenRegister is a bad gateway, not an empty queue.
	 */
	public function testIndexSaysWhenTheSessionsCannotBeRead(): void {
		$this->sessions->method('sessions')->willReturn(null);

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $this->controller(groups: ['admin'])->index()->getStatus());
	}

	/**
	 * A compliance officer's decision is saved onto the session.
	 */
	public function testDecideSavesTheDecision(): void {
		$sessions = $this->createMock(ReviewSessions::class);
		$sessions->method('one')->willReturn($this->session());
		$saved = ['flags' => [['flagId' => 'f-1', 'kind' => 'tab-hidden', 'occurredAt' => '2026-12-01T10:14:00Z', 'reviewDecision' => 'annulled']]] + $this->session();
		$sessions->expects($this->once())->method('save')->with('s-1', $saved)->willReturn([]);
		$this->sessions = $sessions;

		$response = $this->controller(groups: ['compliance-officers'], decision: 'annulled')->decide(sessionId: 's-1', flagId: 'f-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('annulled', $response->getData()['reviewDecision']);
	}

	/**
	 * A missing session, an unknown decision and a refused save are errors.
	 */
	public function testDecideRefusesWhatCannotBeDecided(): void {
		$this->sessions->method('one')->willReturnCallback(fn (string $schema, string $id): ?array => $id === 's-1' ? $this->session() : null);
		$this->sessions->method('save')->willThrowException(new HookStoppedException('refused by guard'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller(groups: ['instructors'], decision: 'allowed')->decide(sessionId: 'gone', flagId: 'f-1')->getStatus());
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $this->controller(groups: ['instructors'], decision: 'maybe')->decide(sessionId: 's-1', flagId: 'f-1')->getStatus());
		$refused = $this->controller(groups: ['instructors'], decision: 'allowed')->decide(sessionId: 's-1', flagId: 'f-1');
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		$this->assertStringContainsString('refused by guard', $refused->getData()['error']);
	}

	/**
	 * Any other save failure is a bad gateway whose text does not leak.
	 */
	public function testDecideHidesAnUnexpectedSaveError(): void {
		$this->sessions->method('one')->willReturn($this->session());
		$this->sessions->method('save')->willThrowException(new RuntimeException('SQLSTATE[HY000] secret detail'));

		$response = $this->controller(groups: ['instructors'], decision: 'allowed')->decide(sessionId: 's-1', flagId: 'f-1');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertStringNotContainsString('SQLSTATE', $response->getData()['error']);
	}
}
