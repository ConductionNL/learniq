<?php

/**
 * Learniq Mentor Talk Reminders
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes "Herinnering sturen" of a mentor's Today on the open conference
 * invitations of her pupils without a time: `reminder` `sent` and
 * `remindedAt`, at most once a day, so the pupil's portal rule
 * conference.reminder tells her.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Marks invitations reminded.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
 */
class MentorTalkReminders {

	/**
	 * The value of `reminder` on an invitation the mentor reminded.
	 */
	public const SENT = 'sent';

	/**
	 * A pupil is reminded at most once in this many seconds.
	 */
	private const QUIET_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Writes the reminder on the invitation.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * Write the reminder on each invitation not reminded in the last day.
	 *
	 * @param list<array<string, mixed>> $invitations The invitations.
	 * @param DateTimeImmutable          $now         Now.
	 *
	 * @return array{status: int, reminded: int, skipped: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
	 */
	public function send(array $invitations, DateTimeImmutable $now): array {
		if ($invitations === []) {
			return ['status' => 404, 'reminded' => 0, 'skipped' => 0];
		}

		$reminded = 0;
		foreach ($invitations as $invitation) {
			if (self::remindedRecently(invitation: $invitation, now: $now) === true) {
				continue;
			}

			$this->sendFor(invitation: $invitation, now: $now);
			$reminded++;
		}

		return ['status' => 200, 'reminded' => $reminded, 'skipped' => (count($invitations) - $reminded)];
	}//end send()

	/**
	 * Whether the invitation was reminded less than a day ago.
	 *
	 * @param array<string, mixed> $invitation The invitation.
	 * @param DateTimeImmutable    $now        Now.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
	 */
	public static function remindedRecently(array $invitation, DateTimeImmutable $now): bool {
		$remindedAt = strtotime((string)($invitation['remindedAt'] ?? ''));
		if ($remindedAt === false) {
			return false;
		}

		return ($now->getTimestamp() - $remindedAt) < self::QUIET_SECONDS;
	}//end remindedRecently()

	/**
	 * Mark one invitation reminded. A second reminder first clears the mark, so the
	 * portal's change rule on `reminder` fires again.
	 *
	 * @param array<string, mixed> $invitation The invitation.
	 * @param DateTimeImmutable    $now        Now.
	 *
	 * @return void
	 */
	private function sendFor(array $invitation, DateTimeImmutable $now): void {
		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: 'learniq', schema: 'conference-invitation'),
			uuid: self::idOf(row: $invitation)
		);
		$object  = $invitation;
		unset($object['@self'], $object['id'], $object['uuid']);

		$writes = [];
		if (($invitation['reminder'] ?? '') === self::SENT) {
			$writes[] = ['reminder' => ''];
		}

		$writes[] = ['reminder' => self::SENT, 'remindedAt' => $now->format(DateTimeInterface::ATOM)];
		foreach ($writes as $fields) {
			$this->objectService->saveObject(object: ($fields + $object), options: $options, _rbac: false, _multitenancy: false);
		}
	}//end sendFor()

	/**
	 * Her pupils of the rounds that still have to choose a time.
	 *
	 * @param list<array<string, mixed>> $groups Her mentor groups.
	 * @param list<array<string, mixed>> $slots  Her talk slots.
	 *
	 * @return list<string> Nextcloud user ids.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
	 */
	public function withoutTime(array $groups, array $slots): array {
		$chosen = [];
		foreach ($slots as $slot) {
			if (in_array((string)($slot['lifecycle'] ?? ''), ['booked', 'acknowledged', 'confirmed'], true) === true) {
				$chosen[(string)($slot['learnerId'] ?? '')] = true;
			}
		}

		return array_values(
			array_filter(
				array_map('strval', array_keys((new MentorGroupFacts())->pupils(groups: $groups))),
				static fn (string $learnerId): bool => isset($chosen[$learnerId]) === false
			)
		);
	}//end withoutTime()

	/**
	 * A row's id.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? (((array)($row['@self'] ?? []))['id'] ?? '')));
	}//end idOf()
}//end class
