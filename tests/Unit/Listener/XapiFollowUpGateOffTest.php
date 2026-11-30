<?php

/**
 * The xAPI completion follow-ups run with the listener slug contract off.
 *
 * Found live by live-learniq-1 (30 Nov 2026, NC 34): a SCORM 1.2 completion was stored but
 * no XapiStatementFollowUpJob was ever queued, so the lesson completion and
 * the enrolment's progressPercent never followed. The handlers matched the
 * object through ListenerSchemaResolver::schemaSlug(), which with the
 * listener slug contract off (the default on every instance) answers the
 * schema's numeric id, never the slug 'xapi-statement'. These tests use the
 * real resolver with the contract off and numeric ids, as OpenRegister hands
 * them over in production.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\BackgroundJob\EnrolmentProgressRollupJob;
use OCA\Learniq\BackgroundJob\XapiStatementFollowUpJob;
use OCA\Learniq\Lifecycle\XapiCompletionHandler;
use OCA\Learniq\Listener\EnrolmentProgressRollupHandler;
use OCA\Learniq\Listener\LessonProgressHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The follow-ups of a completed statement are queued whatever the gate says.
 */
class XapiFollowUpGateOffTest extends TestCase {

	/**
	 * Entries queued through the deferral fake.
	 *
	 * @var array<int, array{jobClass: string, entry: array<string, mixed>, dedupeKey: string|null}>
	 */
	private array $deferred = [];

	/**
	 * A deferral fake that records what is queued.
	 *
	 * @return ListenerDeferralService
	 */
	private function deferral(): ListenerDeferralService {
		$this->deferred = [];
		$deferral = $this->createMock(originalClassName: ListenerDeferralService::class);
		$deferral->method('defer')->willReturnCallback(
			function (string $jobClass, array $entry, int $chunkSize = 0, ?string $dedupeKey = null): void {
				$this->deferred[] = ['jobClass' => $jobClass, 'entry' => $entry, 'dedupeKey' => $dedupeKey];
			}
		);

		return $deferral;
	}//end deferral()

	/**
	 * A created event for an object of the given schema, carrying numeric
	 * register and schema ids as OpenRegister does.
	 *
	 * @param array<string, mixed> $data     The object payload.
	 * @param string               $schema   The schema slug the id stands for.
	 * @param string               $register The register id.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function created(array $data, string $schema, string $register = TransitionScope::LEARNIQ_REGISTER_ID): ObjectCreatedEvent {
		$entity = OrEntityFactory::make(data: $data, schema: TransitionScope::schemaId(slug: $schema), register: $register);
		$event = $this->createMock(originalClassName: ObjectCreatedEvent::class);
		$event->method('getObject')->willReturn(value: $entity);

		return $event;
	}//end created()

	/**
	 * A stored SCORM completion statement.
	 *
	 * @return array<string, mixed>
	 */
	private static function statement(): array {
		return [
			'id' => 'stmt-scorm-1',
			'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed'],
			'object' => ['objectType' => 'Activity', 'id' => '/apps/learniq/lessons/lesson-1'],
			'lessonId' => 'lesson-1',
			'courseId' => 'course-1',
			'verified_actor_id' => 'learner-1',
		];
	}//end statement()

	/**
	 * Both follow-ups of a completed statement are queued with the gate off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
	 */
	public function testACompletedStatementQueuesBothFollowUpsWithTheGateOff(): void {
		$deferral = $this->deferral();
		$resolver = TransitionScope::resolver();
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(value: new \DateTime(datetime: '2026-11-30T03:00:00+00:00'));
		$event = $this->created(data: self::statement(), schema: 'xapi-statement');

		(new XapiCompletionHandler(deferral: $deferral, schemaResolver: $resolver))->handle(event: $event);
		(new LessonProgressHandler(deferral: $deferral, schemaResolver: $resolver, timeFactory: $time))->handle(event: $event);

		self::assertCount(expectedCount: 2, haystack: $this->deferred);
		self::assertSame(expected: XapiStatementFollowUpJob::class, actual: $this->deferred[0]['jobClass']);
		self::assertSame(expected: XapiStatementFollowUpJob::ENROLMENT_COMPLETION, actual: $this->deferred[0]['entry']['kind']);
		self::assertSame(expected: XapiStatementFollowUpJob::LESSON_PROGRESS, actual: $this->deferred[1]['entry']['kind']);
		self::assertSame(expected: 'stmt-scorm-1', actual: $this->deferred[1]['entry']['statement']['id']);
	}//end testACompletedStatementQueuesBothFollowUpsWithTheGateOff()

	/**
	 * A statement-shaped object in another register queues nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
	 */
	public function testAnObjectOutsideLearniqsRegisterQueuesNothing(): void {
		$deferral = $this->deferral();
		$resolver = TransitionScope::resolver();
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(value: new \DateTime(datetime: '2026-11-30T03:00:00+00:00'));
		$event = $this->created(data: self::statement(), schema: 'xapi-statement', register: TransitionScope::OTHER_REGISTER_ID);

		(new XapiCompletionHandler(deferral: $deferral, schemaResolver: $resolver))->handle(event: $event);
		(new LessonProgressHandler(deferral: $deferral, schemaResolver: $resolver, timeFactory: $time))->handle(event: $event);

		self::assertSame(expected: [], actual: $this->deferred);
	}//end testAnObjectOutsideLearniqsRegisterQueuesNothing()

	/**
	 * Another Learniq schema queues no xAPI follow-up.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
	 */
	public function testAnotherLearniqSchemaQueuesNothing(): void {
		$deferral = $this->deferral();
		$resolver = TransitionScope::resolver();
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(value: new \DateTime(datetime: '2026-11-30T03:00:00+00:00'));
		$event = $this->created(data: self::statement(), schema: 'lesson');

		(new XapiCompletionHandler(deferral: $deferral, schemaResolver: $resolver))->handle(event: $event);
		(new LessonProgressHandler(deferral: $deferral, schemaResolver: $resolver, timeFactory: $time))->handle(event: $event);

		self::assertSame(expected: [], actual: $this->deferred);
	}//end testAnotherLearniqSchemaQueuesNothing()

	/**
	 * The lesson completion the follow-up writes queues the progress roll-up
	 * with the gate off, so progressPercent moves.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-progress-percentage-recomputes-when-a-lesson-is-completed
	 */
	public function testALessonCompletionQueuesTheProgressRollupWithTheGateOff(): void {
		$deferral = $this->deferral();
		$event = $this->created(
			data: [
				'id' => 'lc-1',
				'learnerId' => 'learner-1',
				'lessonId' => 'lesson-1',
				'courseId' => 'course-1',
				'enrolmentId' => 'enr-1',
				'source' => 'xapi',
			],
			schema: 'lesson-completion'
		);

		(new EnrolmentProgressRollupHandler(deferral: $deferral, schemaResolver: TransitionScope::resolver()))->handle(event: $event);

		self::assertCount(expectedCount: 1, haystack: $this->deferred);
		self::assertSame(expected: EnrolmentProgressRollupJob::class, actual: $this->deferred[0]['jobClass']);
		self::assertSame(expected: 'learner-1|course-1', actual: $this->deferred[0]['dedupeKey']);
		self::assertSame(expected: 'enr-1', actual: $this->deferred[0]['entry']['enrolmentId']);
	}//end testALessonCompletionQueuesTheProgressRollupWithTheGateOff()
}//end class
