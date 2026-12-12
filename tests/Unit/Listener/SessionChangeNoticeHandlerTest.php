<?php

/**
 * Learniq SessionChangeNoticeHandler unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/timetabling/spec.md#requirement-cancellation-or-substitution-notifies-affected-learners-and-parents
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\SessionChangeNoticeHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for SessionChangeNoticeHandler::handle().
 */
class SessionChangeNoticeHandlerTest extends TestCase {

	/**
	 * ObjectService mock.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * @var array<int,array<string,mixed>> Objects passed to saveObject(), in call order.
	 */
	private array $saved = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectService::class);
		$this->saved = [];

	}//end setUp()

	/**
	 * Build the handler under test.
	 *
	 * @return SessionChangeNoticeHandler
	 */
	private function handler(): SessionChangeNoticeHandler {
		return new SessionChangeNoticeHandler($this->objectService, new NullLogger(), \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end handler()

	/**
	 * Wire ObjectService::findAll for cohort/learner-profile lookups, and
	 * capture saveObject() calls into $this->saved.
	 *
	 * @param array<int,array<string,mixed>> $cohorts Cohort fixtures.
	 * @param array<int,array<string,mixed>> $profiles LearnerProfile fixtures.
	 *
	 * @return void
	 */
	private function wire(array $cohorts, array $profiles): void {
		$this->objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($cohorts, $profiles): array {
				$schema = $config['filters']['schema'] ?? '';
				$filters = array_diff_key(($config['filters'] ?? []), ['register' => true, 'schema' => true]);

				if ($schema === 'cohort') {
					return array_values(array_filter($cohorts, static fn (array $c): bool => ($c['id'] ?? null) === ($config['ids'][0] ?? null)));
				}

				if ($schema === 'learner-profile') {
					return array_values(array_filter($profiles, static fn (array $p): bool => ($p['ncUserId'] ?? null) === ($filters['ncUserId'] ?? null)));
				}

				return [];
			}
		);

		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->saved[] = $data;
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

	}//end wire()

	/**
	 * Build a mocked ObjectTransitionedEvent for a Session transition.
	 *
	 * @param string $action Transition action.
	 * @param array<string,mixed> $sessionData The Session's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(string $action, array $sessionData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($sessionData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('session');
		$event->method('getAction')->willReturn($action);

		return $event;
	}//end makeEvent()

	/**
	 * Cancelling a Session materialises affectedLearnerIds/affectedParentIds
	 * and stamps changedAt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-cancelling-a-session-notifies-every-affected-learner-and-parent
	 */
	public function testCancelMaterialisesAffectedLearnersAndParents(): void {
		$this->wire(
			[['id' => 'cohort-1', 'learnerIds' => ['alice', 'bob']]],
			[
				['ncUserId' => 'alice', 'parentIds' => ['parent-alice']],
				['ncUserId' => 'bob', 'parentIds' => ['parent-bob', 'parent-alice']],
			]
		);

		$this->handler()->handle(
			$this->makeEvent('cancel', ['id' => 'session-1', 'cohortId' => 'cohort-1', 'tenant_id' => 'tenant-a'])
		);

		self::assertCount(1, $this->saved);
		$saved = $this->saved[0];
		self::assertSame(['alice', 'bob'], $saved['affectedLearnerIds']);
		self::assertEqualsCanonicalizing(['parent-alice', 'parent-bob'], $saved['affectedParentIds']);
		self::assertNotEmpty($saved['changedAt']);

	}//end testCancelMaterialisesAffectedLearnersAndParents()

	/**
	 * substitute-teacher also triggers materialisation.
	 *
	 * @return void
	 */
	public function testSubstituteTeacherAlsoMaterialises(): void {
		$this->wire([['id' => 'cohort-1', 'learnerIds' => ['alice']]], [['ncUserId' => 'alice', 'parentIds' => []]]);

		$this->handler()->handle(
			$this->makeEvent('substitute-teacher', ['id' => 'session-1', 'cohortId' => 'cohort-1', 'tenant_id' => 'tenant-a'])
		);

		self::assertCount(1, $this->saved);
		self::assertSame(['alice'], $this->saved[0]['affectedLearnerIds']);
		self::assertSame([], $this->saved[0]['affectedParentIds']);

	}//end testSubstituteTeacherAlsoMaterialises()

	/**
	 * A learner with no linked parents yields an empty affectedParentIds.
	 *
	 * @return void
	 */
	public function testLearnerWithNoParentsYieldsEmptyParentIds(): void {
		$this->wire([['id' => 'cohort-1', 'learnerIds' => ['alice']]], [['ncUserId' => 'alice', 'parentIds' => []]]);

		$this->handler()->handle(
			$this->makeEvent('cancel', ['id' => 'session-1', 'cohortId' => 'cohort-1', 'tenant_id' => 'tenant-a'])
		);

		self::assertSame([], $this->saved[0]['affectedParentIds']);

	}//end testLearnerWithNoParentsYieldsEmptyParentIds()

	/**
	 * A transition on a different schema is ignored.
	 *
	 * @return void
	 */
	public function testDifferentSchemaIsIgnored(): void {
		$this->wire([], []);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('cohort');
		$event->method('getAction')->willReturn('activate');
		$event->expects(self::never())->method('getObject');

		$this->handler()->handle($event);

		self::assertCount(0, $this->saved);

	}//end testDifferentSchemaIsIgnored()

	/**
	 * An unwatched action (e.g. 'start') is ignored.
	 *
	 * @return void
	 */
	public function testUnwatchedActionIsIgnored(): void {
		$this->wire([], []);

		$this->handler()->handle(
			$this->makeEvent('start', ['id' => 'session-1', 'cohortId' => 'cohort-1'])
		);

		self::assertCount(0, $this->saved);

	}//end testUnwatchedActionIsIgnored()
	/**
	 * A lesson changed in a batch sends no message of its own: nothing is
	 * written onto it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#requirement-affected-people-get-one-message-per-batch
	 */
	public function testALessonInABatchIsLeftToTheBatch(): void {
		$this->wire([['id' => 'cohort-1', 'learnerIds' => ['alice']]], [['ncUserId' => 'alice', 'parentIds' => ['parent-alice']]]);

		$this->handler()->handle(
			$this->makeEvent('cancel', ['id' => 'session-1', 'cohortId' => 'cohort-1', 'changeBatchId' => 'batch-1'])
		);

		self::assertCount(0, $this->saved);

	}//end testALessonInABatchIsLeftToTheBatch()

	/**
	 * affectedPeople() resolves learners and parents without writing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#requirement-affected-people-get-one-message-per-batch
	 */
	public function testAffectedPeopleResolvesWithoutWriting(): void {
		$this->wire([['id' => 'cohort-1', 'learnerIds' => ['alice', 'bob']]], [['ncUserId' => 'bob', 'parentIds' => ['parent-bob']]]);

		$people = $this->handler()->affectedPeople(['id' => 'session-1', 'cohortId' => 'cohort-1']);

		self::assertSame(['learnerIds' => ['alice', 'bob'], 'parentIds' => ['parent-bob']], $people);
		self::assertCount(0, $this->saved);

	}//end testAffectedPeopleResolvesWithoutWriting()

	/**
	 * The reads behind the affected people, recorded: the cohort by id and
	 * each learner's profile by user id, both tenant-forced; learner ids are
	 * the cohort's distinct non-empty strings, parent ids the distinct
	 * non-empty strings across every profile, in first-seen order.
	 *
	 * @return void
	 */
	public function testAffectedPeopleReadsTenantScopedAndKeepsOnlyRealIds(): void {
		$queries = [];
		$this->objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$queries): array {
				$queries[] = $config;
				$schema = $config['filters']['schema'];
				if ($schema === 'cohort') {
					return [OrEntityFactory::make(['learnerIds' => ['alice', '', 7, 'bob', 'alice', 'carol', 'dave']], 'cohort', 'learniq', 'cohort-1')];
				}

				return match ($config['filters']['ncUserId']) {
					'alice' => [['parentIds' => ['p-1', '', 'p-2']]],
					'bob'   => [OrEntityFactory::make(['parentIds' => ['p-2', 3, 'p-3']], 'learner-profile')],
					'carol' => [['parentIds' => 'p-9']],
					default => [],
				};
			}
		);

		$people = $this->handler()->affectedPeople(['cohortId' => 'cohort-1', 'tenant_id' => 'tenant-a']);

		self::assertSame(['learnerIds' => ['alice', 'bob', 'carol', 'dave'], 'parentIds' => ['p-1', 'p-2', 'p-3']], $people);
		$profile = static fn (string $uid): array => [
			'filters' => ['ncUserId' => $uid, 'tenant_id' => 'tenant-a', 'register' => 'learniq', 'schema' => 'learner-profile'],
			'limit'   => 1,
		];
		self::assertSame(
			[
				['ids' => ['cohort-1'], 'filters' => ['tenant_id' => 'tenant-a', 'register' => 'learniq', 'schema' => 'cohort'], 'limit' => 1],
				$profile('alice'),
				$profile('bob'),
				$profile('carol'),
				$profile('dave'),
			],
			$queries
		);
	}//end testAffectedPeopleReadsTenantScopedAndKeepsOnlyRealIds()

	/**
	 * No cohort id reads nothing; a missing cohort or one whose learnerIds is
	 * not a list affects nobody; without a tenant no tenant filter is sent.
	 *
	 * @return void
	 */
	public function testNoCohortAffectsNobody(): void {
		$queries = [];
		$this->objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$queries): array {
				$queries[] = $config;
				return match ($config['ids'][0] ?? '') {
					'odd' => [['learnerIds' => 'alice']],
					default => [],
				};
			}
		);

		$none = ['learnerIds' => [], 'parentIds' => []];
		self::assertSame($none, $this->handler()->affectedPeople(['cohortId' => '', 'tenant_id' => 'tenant-a']));
		self::assertSame([], $queries);
		self::assertSame($none, $this->handler()->affectedPeople(['cohortId' => 'gone']));
		self::assertSame($none, $this->handler()->affectedPeople(['cohortId' => 'odd']));
		self::assertSame(
			['ids' => ['gone'], 'filters' => ['register' => 'learniq', 'schema' => 'cohort'], 'limit' => 1],
			$queries[0]
		);
	}//end testNoCohortAffectsNobody()

	/**
	 * Only a watched transition of a Learniq session outside a batch is
	 * materialised; an empty or non-string batch id does not count as a batch.
	 *
	 * @return void
	 */
	public function testOnlyAWatchedTransitionOutsideABatchMaterialises(): void {
		$this->wire([['id' => 'cohort-1', 'learnerIds' => ['alice']]], [['ncUserId' => 'alice', 'parentIds' => ['parent-alice']]]);

		$this->handler()->handle($this->createMock(\OCP\EventDispatcher\Event::class));
		$foreign = $this->createMock(ObjectTransitionedEvent::class);
		$foreign->method('getRegister')->willReturn('opencatalogi');
		$foreign->method('getSchema')->willReturn('session');
		$foreign->method('getAction')->willReturn('cancel');
		$foreign->expects(self::never())->method('getObject');
		$this->handler()->handle($foreign);
		self::assertCount(0, $this->saved);

		$this->handler()->handle($this->makeEvent('cancel', ['id' => 's-1', 'cohortId' => 'cohort-1', 'changeBatchId' => '']));
		$this->handler()->handle($this->makeEvent('cancel', ['id' => 's-2', 'cohortId' => 'cohort-1', 'changeBatchId' => 5]));
		self::assertSame(['s-1', 's-2'], array_column($this->saved, 'id'));
		self::assertSame(['parent-alice'], $this->saved[0]['affectedParentIds']);
	}//end testOnlyAWatchedTransitionOutsideABatchMaterialises()

	/**
	 * A cancelled lesson without an id cannot be written: nothing is saved
	 * and the abort is logged.
	 *
	 * @return void
	 */
	public function testALessonWithoutAnIdIsNotWritten(): void {
		$this->wire([['id' => 'cohort-1', 'learnerIds' => ['alice']]], [['ncUserId' => 'alice', 'parentIds' => ['parent-alice']]]);
		$logger  = new \OCA\Learniq\Tests\Support\CapturingLogger();
		$handler = new SessionChangeNoticeHandler($this->objectService, $logger, \OCA\Learniq\Tests\Support\TransitionScope::resolver());

		$handler->handle($this->makeEvent('cancel', ['cohortId' => 'cohort-1']));

		self::assertCount(0, $this->saved);
		self::assertSame('[SessionChangeNoticeHandler] Session has no id; aborting.', $logger->records[0]['message'] ?? null);
	}//end testALessonWithoutAnIdIsNotWritten()
}//end class
