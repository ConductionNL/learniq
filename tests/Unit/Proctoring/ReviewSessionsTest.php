<?php

/**
 * Unit tests for the proctoring review queue's OpenRegister reads and write.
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

use OCA\Learniq\Proctoring\ReviewSessions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads page through OpenRegister, a failed read is null, a save sends the flags.
 */
#[CoversClass(ReviewSessions::class)]
class ReviewSessionsTest extends TestCase {

	/**
	 * Sessions come back as arrays from the proctoring-session schema.
	 */
	public function testSessionsReadsTheSessionSchema(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with($this->callback(static fn (array $config): bool => $config['filters'] === ['register' => 'learniq', 'schema' => 'proctoring-session']))
			->willReturn([['id' => 's-1'], 'not an object']);

		$sessions = (new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class)))->sessions();

		$this->assertSame([['id' => 's-1']], $sessions);
	}

	/**
	 * A read that throws is null, so the page can say it could not load.
	 */
	public function testSessionsIsNullWhenTheReadFails(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('down'));

		$this->assertNull((new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class)))->sessions());
	}

	/**
	 * One object is read by id; an empty id or a failed lookup is null.
	 */
	public function testOneReadsByIdAndFailsToNull(): void {
		$entity = $this->createStub(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'r-1', 'startedAt' => 'x']);
		$objects = $this->createStub(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id) use ($entity): ObjectEntity {
				if ($id === 'r-1') {
					return $entity;
				}

				throw new RuntimeException('missing');
			}
		);
		$sessions = new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class));

		$this->assertSame(['id' => 'r-1', 'startedAt' => 'x'], $sessions->one(schema: 'assessment-result', id: 'r-1'));
		$this->assertNull($sessions->one(schema: 'assessment-result', id: 'gone'));
		$this->assertNull($sessions->one(schema: 'assessment-result', id: ''));
	}

	/**
	 * A save sends the session for its uuid, without its @self block.
	 */
	public function testSaveWritesTheSession(): void {
		$entity = $this->createStub(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 's-1', 'flags' => [['flagId' => 'f', 'reviewDecision' => 'allowed']]]);
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('saveObject')
			->with(
				['learnerId' => 'anna', 'flags' => [['flagId' => 'f', 'reviewDecision' => 'allowed']]],
				$this->callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 's-1' && $options->target->schema === 'proctoring-session')
			)
			->willReturn($entity);
		$sessions = new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class));

		$saved = $sessions->save(
			sessionId: 's-1',
			session: ['@self' => ['id' => 's-1'], 'learnerId' => 'anna', 'flags' => [['flagId' => 'f', 'reviewDecision' => 'allowed']]],
		);

		$this->assertSame('allowed', $saved['flags'][0]['reviewDecision']);
	}

	/**
	 * A full first page is followed by the next page; a failing later page makes the whole read null.
	 */
	public function testSessionsPagesUntilAShortPage(): void {
		$full = array_fill(0, 500, ['id' => 's']);
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->exactly(2))->method('findAll')
			->with($this->callback(static fn (array $config): bool => in_array($config['offset'], [0, 500], true)), false, false)
			->willReturnOnConsecutiveCalls($full, [['id' => 'last']]);

		$sessions = (new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class)))->sessions();

		$this->assertCount(501, $sessions);
		$this->assertSame(['id' => 'last'], $sessions[500]);
	}

	/**
	 * A second page that fails is not a partial list.
	 */
	public function testSessionsIsNullWhenALaterPageFails(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('findAll')->willReturnOnConsecutiveCalls(
			array_fill(0, 500, ['id' => 's']),
			$this->throwException(new RuntimeException('down'))
		);

		$this->assertNull((new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class)))->sessions());
	}

	/**
	 * The guard's refusal comes back as its reason; a save that works gives null.
	 */
	public function testSaveUnlessRefusedReturnsTheGuardReason(): void {
		$entity = $this->createStub(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 's-1']);
		$objects = $this->createStub(ObjectService::class);
		$objects->method('saveObject')->willReturnOnConsecutiveCalls($entity, $this->throwException(new HookStoppedException('Only staff decide a flag.')));
		$sessions = new ReviewSessions(objectService: $objects, logger: $this->createStub(LoggerInterface::class));

		$this->assertNull($sessions->saveUnlessRefused(sessionId: 's-1', session: ['flags' => []]));
		$this->assertSame('Only staff decide a flag.', $sessions->saveUnlessRefused(sessionId: 's-1', session: ['flags' => []]));
	}
}
