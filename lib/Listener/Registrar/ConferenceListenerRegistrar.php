<?php

/**
 * Learniq Conference Listener Registrar
 *
 * Wires the listeners of direct conference booking
 * (direct-conference-booking): the booking mode a new round gets, the free
 * times a direct round's teachers publish, a parent's portal booking that
 * claims one, and what follows when a booked time is acknowledged, declined
 * or cancelled, and the per-child invitations a guardian's tasks read. The
 * preference flow's listeners (ConferenceScheduleGenerator,
 * ConferenceSignupPortalStamp) stay where they were.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCA\Learniq\Listener\ConferenceFreeSlotGenerator;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the direct conference booking listeners.
 *
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener it
 * wires and every event it wires them to; that list is its job.
 */
class ConferenceListenerRegistrar {
	use RegistersEventListeners;

	/**
	 * Register the listeners.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// A new round without a booking mode: direct in a primary school,
		// preference elsewhere. Old rounds keep no value and so the old flow.

		// On open-booking and create-free-slots, availability becomes free times.
		// Its guard requires register learniq, so it is narrowed to it (learniq#3608).
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, ConferenceFreeSlotGenerator::class, ['learniq']]]);

		// A portal booking of a free time claims the slot under a lock.

		// A booked time acknowledged, declined or cancelled: the booking
		// follows, a late portal cancel is refused, a released time is free again.
		// Its updated half is a filtered boot listener, built for slot writes only.

		// The waitlist placement, the invitation rows and the pupil-may-book
		// cascade are filtered boot listeners (BootListenerRegistrar).
	}//end register()
}//end class
