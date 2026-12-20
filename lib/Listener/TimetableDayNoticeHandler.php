<?php

/**
 * Learniq TimetableDayNoticeHandler
 *
 * Keeps one message per group per day about the changes to that day's
 * lessons (board vaartveld/Berichten: "Roosterwijziging voor maandag 5
 * oktober" with "Economie zit het 3e uur in lokaal 0.21. Het 7e uur
 * lichamelijke opvoeding vervalt."). After a lesson is cancelled, given a
 * substitute or otherwise changed, the handler reads the group's lessons of
 * that day again and writes the message on the first changed one
 * (noticeSubject, noticeText, senderLine, noticeAt, pupilNotice), clearing it
 * from the others. A lesson is only saved when its message differs, so the
 * handler's own saves end in a no-op.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\TimetableDayNotice;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes a group's day-of-changes message on its first changed lesson.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
 */
class TimetableDayNoticeHandler implements IEventListener {

	private const REGISTER = 'learniq';
	private const SCHEMA = 'session';

	/**
	 * The fields of the message; a lesson is saved only when one of them changes.
	 */
	private const NOTICE_FIELDS = ['noticeSubject', 'noticeText', 'senderLine', 'pupilNotice'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService                   $objectService OR object access service.
	 * @param ListenerSchemaResolverInterface $schemas       Resolves register and schema slugs.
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
	 * Handle a lesson's transition or update.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	#[\Override]
	public function handle(Event $event): void {
		$session = $this->sessionOf(event: $event);
		if ($session === null) {
			return;
		}

		$cohortId = (string) ($session['cohortId'] ?? '');
		$day = (new TimetableDayNotice())->dayOf(startsAt: ($session['startsAt'] ?? null));
		if ($cohortId === '' || $day === '') {
			return;
		}

		try {
			$this->writeDay(cohortId: $cohortId, day: $day);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[TimetableDayNoticeHandler] Could not write the day message of group {cohort} on {day}: {msg}',
				['cohort' => $cohortId, 'day' => $day, 'msg' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * The lesson of a Learniq session event, or null for any other event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string, mixed>|null
	 */
	private function sessionOf(Event $event): ?array {
		if ($event instanceof ObjectTransitionedEvent) {
			if ($this->schemas->eventRegister(event: $event) !== self::REGISTER || $this->schemas->eventSchema(event: $event) !== self::SCHEMA) {
				return null;
			}

			return $event->getObject()->jsonSerialize();
		}

		if ($event instanceof ObjectUpdatedEvent) {
			$entity = $event->getNewObject();
			if ($this->schemas->registerSlug(entity: $entity) !== self::REGISTER || $this->schemas->schemaSlug(entity: $entity) !== self::SCHEMA) {
				return null;
			}

			return $entity->jsonSerialize();
		}

		return null;
	}//end sessionOf()

	/**
	 * Write the group's message for the day on its first changed lesson and
	 * clear it from every other lesson of that day.
	 *
	 * @param string $cohortId The group.
	 * @param string $day      The day (Y-m-d).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public function writeDay(string $cohortId, string $day): void {
		$lessons = $this->lessonsOf(cohortId: $cohortId, day: $day);
		$wanted = self::messages(lessons: $lessons, day: $day);

		// ISO 8601 in UTC, as the other server-written moments of a lesson.
		$now = (new DateTimeImmutable('@' . time()))->format('c');
		foreach ($lessons as $index => $lesson) {
			$message = $wanted[$index];
			if ($this->differs(lesson: $lesson, message: $message) === false) {
				continue;
			}

			if ($message['pupilNotice'] === true) {
				$message['noticeAt'] = $now;
			}

			$this->objectService->saveObject(
				object: array_merge($lesson, $message),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
				// A server write: whoever changed the source may not update every row it touches.
				_rbac: false,
				_multitenancy: false
			);
		}
	}//end writeDay()

	/**
	 * The message each lesson of the day should carry, by position: the day's
	 * message on the first changed lesson, nothing on the others.
	 *
	 * @param array<int, array<string, mixed>> $lessons The group's lessons of the day.
	 * @param string                           $day     The day (Y-m-d).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
	 */
	public static function messages(array $lessons, string $day): array {
		$carrier = null;
		foreach ($lessons as $index => $lesson) {
			if ((new TimetableDayNotice())->isChanged(session: $lesson) === false) {
				continue;
			}

			$starts = (string) ($lesson['startsAt'] ?? '');
			if ($carrier === null || strcmp($starts, (string) ($lessons[$carrier]['startsAt'] ?? '')) < 0) {
				$carrier = $index;
			}
		}

		$none = ['noticeSubject' => null, 'noticeText' => null, 'senderLine' => null, 'pupilNotice' => false];
		$messages = [];
		foreach (array_keys($lessons) as $index) {
			$messages[$index] = $none;
		}

		if ($carrier !== null) {
			$messages[$carrier] = [
				'noticeSubject' => (new TimetableDayNotice())->subject(day: $day),
				'noticeText' => (new TimetableDayNotice())->text(sessions: $lessons),
				'senderLine' => TimetableDayNotice::SENDER,
				'pupilNotice' => true,
			];
		}

		return $messages;
	}//end messages()

	/**
	 * Whether a lesson's stored message differs from the wanted one. A lesson
	 * that never carried a message and should not carry one is left alone.
	 *
	 * @param array<string, mixed> $lesson  The lesson as stored.
	 * @param array<string, mixed> $message The wanted message.
	 *
	 * @return bool
	 */
	private function differs(array $lesson, array $message): bool {
		if ($message['pupilNotice'] === false && ($lesson['pupilNotice'] ?? null) !== true) {
			return false;
		}

		foreach (self::NOTICE_FIELDS as $field) {
			if (($lesson[$field] ?? null) !== $message[$field]) {
				return true;
			}
		}

		return false;
	}//end differs()

	/**
	 * The group's lessons of one day, as stored now.
	 *
	 * @param string $cohortId The group.
	 * @param string $day      The day (Y-m-d).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lessonsOf(string $cohortId, string $day): array {
		$objects = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'cohortId' => $cohortId],
				'limit' => 5000,
			],
			_rbac: false,
			_multitenancy: false
		);

		$lessons = [];
		foreach ($objects as $object) {
			if (is_array($object) === false) {
				$object = $object->jsonSerialize();
			}

			if (($object['cohortId'] ?? null) === $cohortId && (new TimetableDayNotice())->dayOf(startsAt: ($object['startsAt'] ?? null)) === $day) {
				$lessons[] = $object;
			}
		}

		return $lessons;
	}//end lessonsOf()
}//end class
