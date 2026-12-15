<?php

/**
 * Learniq CourseNoticeStamp
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes a course notice's sender line, "about" line and link on every save
 * (CourseNoticeLines), so the company's portal reads them as plain fields.
 * Every other write is left alone.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\Portal\CourseNoticeLines;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * Stamps the computed lines on a course notice.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
 */
class CourseNoticeStamp implements IEventListener {

	private const SCHEMA = 'course-notice';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the written object's schema slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
	) {
	}//end __construct()

	/**
	 * Stamp a course notice that is being created or updated.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) === false
			|| $event->isPropagationStopped() === true
		) {
			return;
		}

		$entity = (new WrittenObject())->entityOf(event: $event);
		if ($this->isNotice(entity: $entity) === false) {
			return;
		}

		$entity->setObject((new CourseNoticeLines())->stamped(notice: ($entity->getObject() ?? [])));
	}//end handle()

	/**
	 * Whether the written object is a course notice.
	 *
	 * @param ObjectEntity $entity The written object.
	 *
	 * @return bool
	 */
	private function isNotice(ObjectEntity $entity): bool {
		try {
			return $this->schemaResolver->guardSchemaSlug(entity: $entity) === self::SCHEMA;
		} catch (Throwable $exception) {
			// Not knowing the schema is not knowing it is ours: never break another app's writes.
			return false;
		}
	}//end isNotice()
}//end class
