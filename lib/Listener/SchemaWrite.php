<?php

/**
 * Learniq write of a resolved schema.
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
 * @spec exclude Listener plumbing, not a behavioural requirement: it answers
 *       "is this a write of an object whose schema we know", so each stamp
 *       listener can bail out on every other event.
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;

/**
 * A create or update no earlier listener stopped, with the slug of the
 * schema of the object being written.
 *
 * @spec exclude Listener plumbing, not a behavioural requirement.
 */
final class SchemaWrite {

	/**
	 * Constructor.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 * @param string                                  $slug  The schema slug of the object being written.
	 */
	public function __construct(
		public readonly ObjectCreatingEvent|ObjectUpdatingEvent $event,
		public readonly string $slug,
	) {
	}//end __construct()

	/**
	 * The object being written: the new state on an update.
	 *
	 * @return ObjectEntity
	 *
	 * @spec exclude Listener plumbing, not a behavioural requirement.
	 */
	public function entity(): ObjectEntity {
		return self::entityOf(event: $this->event);
	}//end entity()

	/**
	 * The object a write event carries: getNewObject() on an update, only a
	 * create has getObject().
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 *
	 * @return ObjectEntity
	 */
	private static function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntity {
		return (new WrittenObject())->entityOf(event: $event);
	}//end entityOf()
}//end class
