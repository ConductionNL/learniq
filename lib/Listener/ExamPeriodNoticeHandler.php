<?php

/**
 * Learniq ExamPeriodNoticeHandler
 *
 * When a test week's schedule is published (ExamPeriod `publish`), writes the
 * message its classes' pupils read in their messages (board
 * vaartveld/Berichten): the line, the text with the dates and the planner's
 * note, when it was sent, and the flag the pupils' inbox lists it by. A plain
 * field save on the same object, never another transition.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\TestWeekNotice;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Writes a published test week's pupil message.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
 */
class ExamPeriodNoticeHandler implements IEventListener {

	private const REGISTER = 'learniq';
	private const SCHEMA = 'exam-period';
	private const ACTION = 'publish';

	/**
	 * Constructor.
	 *
	 * @param ObjectService                   $objectService OR object access service.
	 * @param ListenerSchemaResolverInterface $schemas       Resolves the event's register and schema ids to slugs.
	 * @param LoggerInterface                 $logger        PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ListenerSchemaResolverInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false
			|| $event->getAction() !== self::ACTION
			|| $this->schemas->eventRegister(event: $event) !== self::REGISTER
			|| $this->schemas->eventSchema(event: $event) !== self::SCHEMA
		) {
			return;
		}

		$period = $event->getObject()->jsonSerialize();
		if ((string) ($period['id'] ?? ($period['uuid'] ?? '')) === '') {
			$this->logger->warning('[ExamPeriodNoticeHandler] Test week has no id; no message written.');
			return;
		}

		$period = array_merge($period, self::notice(period: $period, now: new DateTimeImmutable('now', new DateTimeZone('UTC'))));

		$this->objectService->saveObject(
			object: $period,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			// A server write: whoever changed the source may not update every row it touches.
			_rbac: false,
			_multitenancy: false
		);
	}//end handle()

	/**
	 * The message fields for a published test week.
	 *
	 * @param array<string, mixed> $period The test week.
	 * @param DateTimeImmutable    $now    The moment of publishing.
	 *
	 * @return array{noticeSubject: string, noticeText: string, noticeAt: string, pupilNotice: true}
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
	 */
	public static function notice(array $period, DateTimeImmutable $now): array {
		return [
			'noticeSubject' => (new TestWeekNotice())->subject(name: (string) ($period['name'] ?? '')),
			'noticeText' => (new TestWeekNotice())->text(
				startsOn: (string) ($period['startsOn'] ?? ''),
				endsOn: (string) ($period['endsOn'] ?? ''),
				pupilNote: (string) ($period['pupilNote'] ?? '')
			),
			'noticeAt' => $now->format(DateTimeInterface::ATOM),
			'pupilNotice' => true,
		];
	}//end notice()
}//end class
