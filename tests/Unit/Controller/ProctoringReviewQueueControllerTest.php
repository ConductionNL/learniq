<?php

/**
 * Unit tests for ProctoringReviewQueueController.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ProctoringReviewQueueController;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The review queue lists every open flag once, with its session.
 */
class ProctoringReviewQueueControllerTest extends TestCase {

	/**
	 * A controller over the given object service, signed in or not.
	 *
	 * @param ObjectService $objects The object service.
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return ProctoringReviewQueueController
	 */
	private function controller(ObjectService $objects, bool $signedIn=true): ProctoringReviewQueueController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);
		return new ProctoringReviewQueueController(
			$this->createMock(IRequest::class),
			$session,
			$objects,
			$this->createMock(LoggerInterface::class),
		);
	}

	/**
	 * Only pending flags (or flags without a decision) become rows, oldest first.
	 *
	 * @return void
	 */
	public function testOnlyOpenFlagsBecomeRowsOldestFirst(): void {
		$rows = ProctoringReviewQueueController::openFlags(sessions: [
			[
				'id'                 => 's1',
				'learnerId'          => 'ana',
				'assessmentResultId' => 'r1',
				'flags'              => [
					['flagId' => 'f1', 'kind' => 'gaze-away', 'severity' => 'low', 'occurredAt' => '2026-05-01T10:05:00Z', 'reviewDecision' => 'pending'],
					['flagId' => 'f2', 'kind' => 'audio-event', 'severity' => 'high', 'occurredAt' => '2026-05-01T10:01:00Z', 'reviewDecision' => 'allowed'],
				],
			],
			[
				'@self' => ['id' => 's2'],
				'flags' => [['flagId' => 'f3', 'kind' => 'object-detected', 'severity' => 'medium', 'occurredAt' => '2026-05-01T09:00:00Z']],
			],
			['id' => 's3', 'flags' => [['flagId' => 'f4', 'reviewDecision' => 'annulled']]],
			['id' => 's4', 'flags' => 'not a list'],
			['flags' => [['flagId' => 'f5']]],
		]);

		$this->assertSame(['s2:f3', 's1:f1'], array_column($rows, 'id'));
		$this->assertSame(
			[
				'id'                 => 's1:f1',
				'sessionId'          => 's1',
				'flagId'             => 'f1',
				'learnerId'          => 'ana',
				'assessmentResultId' => 'r1',
				'kind'               => 'gaze-away',
				'severity'           => 'low',
				'occurredAt'         => '2026-05-01T10:05:00Z',
			],
			$rows[1]
		);
		$this->assertNull($rows[0]['learnerId']);
	}

	/**
	 * The endpoint reads the sessions and answers the rows with their count.
	 *
	 * @return void
	 */
	public function testIndexReadsTheSessions(): void {
		$entity = new class {
			/**
			 * The stored session.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 's1', 'flags' => [['flagId' => 'f1', 'occurredAt' => '2026-05-01T10:00:00Z']]];
			}
		};
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'proctoring-session'], 'limit' => 100])
			->willReturn([$entity]);

		$data = $this->controller($objects)->index()->getData();
		$this->assertSame(1, $data['total']);
		$this->assertSame('s1:f1', $data['results'][0]['id']);
	}

	/**
	 * A signed-out caller gets 401; a failing read answers 500.
	 *
	 * @return void
	 */
	public function testSignedOutAndFailingRead(): void {
		$never = $this->createMock(ObjectService::class);
		$never->expects($this->never())->method('findAll');
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller($never, false)->index()->getStatus());

		$failing = $this->createMock(ObjectService::class);
		$failing->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller($failing)->index()->getStatus());
	}
}
