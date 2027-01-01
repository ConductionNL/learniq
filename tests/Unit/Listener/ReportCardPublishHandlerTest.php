<?php

/**
 * Learniq ReportCardPublishHandler unit tests.
 *
 * Covers the parent fan-out on `publishToParents`: one
 * ReportCardParentNotification per LearnerProfile.parentIds entry, each
 * carrying its own idempotencyKey, plus the no-parents and unresolvable-
 * profile no-op paths.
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
 * @spec openspec/specs/report-card/spec.md#scenario-publishing-notifies-the-learner-directly-and-fans-out-to-each-parent
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\ReportCardPublishHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for ReportCardPublishHandler::handle().
 */
class ReportCardPublishHandlerTest extends TestCase {

	/**
	 * Recorded saveObject() calls.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * OpenRegister-faithful store behind the findAll() double.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
		$this->store = new RegisterFaithfulStore();

	}//end setUp()

	/**
	 * Build a handler whose ObjectService::findAll(learner-profile) is answered
	 * the way OpenRegister answers it: rows are keyed on ncUserId, and a filter
	 * on a property LearnerProfile does not declare (learnerId) matches nothing.
	 *
	 * @param array<string,array<string,mixed>|null> $profiles ncUserId => LearnerProfile data (or null = unresolvable).
	 * @param DateTime $now The "now" the injected ITimeFactory reports.
	 *
	 * @return ReportCardPublishHandler
	 */
	private function makeHandler(array $profiles, DateTime $now): ReportCardPublishHandler {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config, bool $_rbac = true) use ($profiles) {
				foreach ($profiles as $ncUserId => $profile) {
					if ($profile !== null) {
						$this->store->rows['learner-profile'][] = array_merge($profile, ['ncUserId' => $ncUserId]);
					}
				}

				$rows = $this->store->findAll($config, $_rbac);
				$this->store->rows = [];

				return $rows;
			}
		);

		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn($now);

		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => ($text === 'The report of %s is ready' ? vsprintf('Het rapport van %s staat klaar', $parameters) : vsprintf($text, $parameters))
		);
		$l10nFactory = $this->createMock(\OCP\L10N\IFactory::class);
		$l10nFactory->method('findGenericLanguage')->willReturn('nl');
		$l10nFactory->method('get')->with('learniq', 'nl')->willReturn($l10n);

		return new ReportCardPublishHandler($objectService, $timeFactory, new NullLogger(), \OCA\Learniq\Tests\Support\TransitionScope::resolver(), $l10nFactory, new \OCA\Learniq\Service\ReportSubjectGradeRows($objectService));
	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for a ReportCard ->
	 * published-to-parents transition.
	 *
	 * @param array<string,mixed> $cardData The ReportCard's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $cardData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($cardData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('report-card');
		$event->method('getTo')->willReturn('published-to-parents');

		return $event;
	}//end makeEvent()

	/**
	 * A learner with 2 linked parents fans out 2 ReportCardParentNotifications,
	 * each with its own idempotencyKey ({sourceId}-parent-{recipient}).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-publishing-notifies-the-learner-directly-and-fans-out-to-each-parent
	 * @spec openspec/specs/report-card/spec.md#requirement-report-card-parent-notifications-find-the-learners-profile-on-ncuserid
	 * @spec openspec/specs/report-card/spec.md#scenario-both-parents-are-notified
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-published-report-card-is-a-message
	 */
	public function testTwoParentsYieldTwoNotificationsWithDistinctIdempotencyKeys(): void {
		$now = new DateTime('2026-07-13T09:00:00+00:00');
		$handler = $this->makeHandler(
			profiles: ['learner-1' => ['parentIds' => ['parent-1', 'parent-2'], 'givenName' => 'Vera']],
			now: $now
		);

		$card = [
			'id' => 'card-1',
			'learnerId' => 'learner-1',
			'learnerRef' => 'profile-uuid-1',
			'tenant_id' => 'tenant-a',
		];

		$handler->handle($this->makeEvent($card));

		$notificationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card-parent-notification'));
		self::assertCount(2, $notificationSaves);

		$byRecipient = [];
		foreach ($notificationSaves as $save) {
			$byRecipient[$save['object']['recipient']] = $save['object'];
		}

		self::assertSame('reportCardPublished', $byRecipient['parent-1']['event']);
		self::assertSame('card-1', $byRecipient['parent-1']['sourceId']);
		self::assertSame('learner-1', $byRecipient['parent-1']['learnerId']);
		self::assertSame('profile-uuid-1', $byRecipient['parent-1']['learnerRef']);
		self::assertSame('card-1-parent-parent-1', $byRecipient['parent-1']['idempotencyKey']);
		self::assertSame('card-1-parent-parent-2', $byRecipient['parent-2']['idempotencyKey']);
		self::assertSame('tenant-a', $byRecipient['parent-1']['tenant_id']);
		// The profile is found on ncUserId, read without RBAC: the publisher may not read LearnerProfile.
		self::assertSame('learner-1', $this->store->reads[0]['config']['filters']['ncUserId']);
		self::assertFalse($this->store->reads[0]['rbac']);
		self::assertNotEmpty($byRecipient['parent-1']['visibleFrom']);
		// The guardian's inbox reads the child's name and what happened, never a grade (site-guardian-portal-design T3).
		self::assertSame('Het rapport van Vera staat klaar', $byRecipient['parent-2']['subject']);

	}//end testTwoParentsYieldTwoNotificationsWithDistinctIdempotencyKeys()

	/**
	 * A learner with no linked parents yields zero notifications, no error.
	 *
	 * @return void
	 */
	public function testNoParentsYieldsNoNotifications(): void {
		$now = new DateTime('2026-07-13T09:00:00+00:00');
		$handler = $this->makeHandler(profiles: ['learner-1' => ['parentIds' => []]], now: $now);

		$card = ['id' => 'card-1', 'learnerId' => 'learner-1', 'tenant_id' => 'tenant-a'];

		$handler->handle($this->makeEvent($card));

		$notificationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card-parent-notification'));
		self::assertCount(0, $notificationSaves);

	}//end testNoParentsYieldsNoNotifications()

	/**
	 * An unresolvable LearnerProfile (no profile found for the learnerId)
	 * yields zero notifications, no error.
	 *
	 * @return void
	 */
	public function testUnresolvableProfileYieldsNoNotifications(): void {
		$now = new DateTime('2026-07-13T09:00:00+00:00');
		$handler = $this->makeHandler(profiles: [], now: $now);

		$card = ['id' => 'card-1', 'learnerId' => 'learner-1', 'tenant_id' => 'tenant-a'];

		$handler->handle($this->makeEvent($card));

		$notificationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card-parent-notification'));
		self::assertCount(0, $notificationSaves);

	}//end testUnresolvableProfileYieldsNoNotifications()
	/**
	 * An empty entry in parentIds is skipped; a card without a learner fans out nothing.
	 *
	 * @return void
	 */
	public function testEmptyParentIdsAndLearnerlessCardsAreSkipped(): void {
		$now = new DateTime('2026-07-13T09:00:00+00:00');
		$handler = $this->makeHandler(
			profiles: ['learner-1' => ['parentIds' => ['', 'parent-3', null], 'givenName' => '  Sem ']],
			now: $now
		);

		$handler->handle($this->makeEvent(['uuid' => 'card-2', 'learnerId' => 'learner-1', 'tenant_id' => 'tenant-b']));
		$handler->handle($this->makeEvent(['id' => 'card-3', 'learnerId' => '', 'tenant_id' => 'tenant-b']));

		$notificationSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card-parent-notification'));
		self::assertCount(1, $notificationSaves);
		self::assertSame('parent-3', $notificationSaves[0]['object']['recipient']);
		self::assertSame('card-2', $notificationSaves[0]['object']['sourceId']);
		self::assertSame('card-2-parent-parent-3', $notificationSaves[0]['object']['idempotencyKey']);
		self::assertNull($notificationSaves[0]['object']['learnerRef']);
		self::assertSame('Het rapport van Sem staat klaar', $notificationSaves[0]['object']['subject']);
		self::assertSame($now->format(\DATE_ATOM), $notificationSaves[0]['object']['visibleFrom']);
		self::assertCount(1, $this->store->reads, 'A card without a learner reads no profile.');

	}//end testEmptyParentIdsAndLearnerlessCardsAreSkipped()

	/**
	 * The handler over a subject-rows writer double and a register without profiles.
	 *
	 * @param \OCA\Learniq\Kernel\Contracts\ReportSubjectGradeRowsInterface $rows   The writer.
	 * @param \OCA\Learniq\Tests\Support\CapturingLogger                    $logger The logger.
	 *
	 * @return ReportCardPublishHandler
	 */
	private function handlerOver(\OCA\Learniq\Kernel\Contracts\ReportSubjectGradeRowsInterface $rows, \OCA\Learniq\Tests\Support\CapturingLogger $logger): ReportCardPublishHandler {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		return new ReportCardPublishHandler(
			$objectService,
			$this->createMock(ITimeFactory::class),
			$logger,
			\OCA\Learniq\Tests\Support\TransitionScope::resolver(),
			$this->createMock(\OCP\L10N\IFactory::class),
			$rows
		);
	}//end handlerOver()

	/**
	 * A failing subject-row write is logged with the card id and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingSubjectRowWriteIsLogged(): void {
		$rows = $this->createMock(\OCA\Learniq\Kernel\Contracts\ReportSubjectGradeRowsInterface::class);
		$rows->expects(self::once())->method('replace')->willThrowException(new \RuntimeException('schema missing'));
		$logger = new \OCA\Learniq\Tests\Support\CapturingLogger();

		$this->handlerOver($rows, $logger)->handle($this->makeEvent(['id' => 'card-9', 'learnerId' => 'learner-9']));

		$warnings = array_values(array_filter($logger->records, static fn (array $r): bool => $r['level'] === 'warning'));
		self::assertSame([['id' => 'card-9', 'msg' => 'schema missing']], array_column($warnings, 'context'));
	}//end testAFailingSubjectRowWriteIsLogged()

	/**
	 * Another event, or a report card moving to another state, writes nothing.
	 *
	 * @return void
	 */
	public function testOtherEventsAndStatesWriteNothing(): void {
		$rows = $this->createMock(\OCA\Learniq\Kernel\Contracts\ReportSubjectGradeRowsInterface::class);
		$rows->expects(self::never())->method('replace');
		$handler = $this->handlerOver($rows, new \OCA\Learniq\Tests\Support\CapturingLogger());

		$handler->handle(new \OCP\EventDispatcher\Event());

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('report-card');
		$event->method('getTo')->willReturn('published-to-learner');
		$handler->handle($event);
	}//end testOtherEventsAndStatesWriteNothing()
}//end class
