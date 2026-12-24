<?php

/**
 * Learniq ConferenceInvitations
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Keeps one `conference-invitation` row per invited child per conference
 * round, so the guardian's overview can list a task per child ("Kies een
 * tijd voor het oudergesprek van Sami") instead of one per round. A round
 * names its invited pupils in a list (`invitedLearnerRefs`), and portaliq
 * neither projects a list into rows nor reads a collection a provider
 * computes, so the rows are stored and kept in step here.
 *
 * Each row's `status`:
 * - `booked` once the child has a conversation time in the round (a slot of
 *   the round naming the child in a state that holds a time);
 * - otherwise `open` while the round is `booking-open`;
 * - otherwise `closed`, as is the row of a child no longer invited.
 *
 * A row is only created when it would be open or booked: a round that never
 * opened, or one long closed, gets no rows. The round itself is never
 * changed.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\ConferenceInvitationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Writes the per-child invitation rows of a conference round.
 *
 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
 */
class ConferenceInvitations implements ConferenceInvitationsInterface {

	public const SCHEMA = 'conference-invitation';

	private const REGISTER = 'learniq';

	private const SLOT_SCHEMA = 'conference-slot';

	/**
	 * The rounds' schema.
	 */
	private const ROUND_SCHEMA = 'conference-round';

	/**
	 * Slot states that mean the child has a conversation time.
	 */
	public const TIME_TAKEN = ['booked', 'acknowledged', 'proposed', 'confirmed', 'completed'];

	/**
	 * The words on the button under the pupil's invitation message.
	 */
	public const NOTICE_ACTION_LABEL = 'Kies een tijd';

	/**
	 * The pupil's page with the times; the invitation's id follows it.
	 */
	public const NOTICE_ACTION_PAGE = '/mijn/learniq/studentPickATime/';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads the round's slots and invitations; writes the invitations.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * Bring the invitation rows of one round in step with the round and its
	 * conversation times.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return int How many rows were written.
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
	 */
	#[\Override]
	public function syncRound(array $round): int {
		$roundId = (string)($round['id'] ?? '');
		if ($roundId === '') {
			return 0;
		}

		$writes = self::writesFor(
			round: $round,
			takenRefs: $this->takenRefs(roundId: $roundId),
			existing: $this->rows(schema: self::SCHEMA, roundId: $roundId)
		);
		foreach ($writes as $write) {
			// A new row takes its id now, so the button under the pupil's
			// message can open the page with this invitation chosen.
			$uuid = ($write['uuid'] ?? self::newUuid());
			$this->objectService->saveObject(
				object: self::withNoticeAction(object: $write['object'], uuid: $uuid),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
					uuid: $uuid
				),
				_rbac: false,
				_multitenancy: false
			);
		}

		return count($writes);
	}//end syncRound()

	/**
	 * Bring the invitation rows of every round in step. A bulk load (an
	 * example set) writes its rounds without the create events that
	 * ConferenceInvitationSync answers, so the load calls this once after it.
	 *
	 * @return int How many rows were written.
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-loading-a-set-writes-the-invitations-of-its-rounds
	 */
	public function syncAllRounds(): int {
		$objects = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => self::ROUND_SCHEMA],
				'limit' => 5000,
			],
			_rbac: false,
			_multitenancy: false
		);

		$written = 0;
		foreach ($objects as $round) {
			if (is_array($round) === false) {
				$round = $round->jsonSerialize();
			}

			$round['id'] = (string) ($round['id'] ?? ($round['uuid'] ?? ($round['@self']['id'] ?? '')));
			$written += $this->syncRound(round: $round);
		}

		return $written;
	}//end syncAllRounds()

	/**
	 * The rows to write for a round: a new or changed row per invited child,
	 * and `closed` for a child no longer invited. Unchanged rows are left out.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param array<int, string> $takenRefs The children who have a time in the round.
	 * @param array<int, array<string, mixed>> $existing The round's current invitation rows.
	 *
	 * @return array<int, array{uuid: string|null, object: array<string, mixed>}>
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
	 */
	public static function writesFor(array $round, array $takenRefs, array $existing): array {
		$byChild = [];
		foreach ($existing as $row) {
			$byChild[(string)($row['learnerRef'] ?? '')] = $row;
		}

		$invited = array_values(array_unique(array_filter((array)($round['invitedLearnerRefs'] ?? []), 'is_string')));
		$writes = [];
		foreach ($invited as $learnerRef) {
			$write = self::writeFor(
				round: $round,
				learnerRef: $learnerRef,
				taken: in_array($learnerRef, $takenRefs, true),
				row: ($byChild[$learnerRef] ?? null)
			);
			if ($write !== null) {
				$writes[] = $write;
			}
		}

		// A child no longer invited is asked nothing any more.
		foreach ($byChild as $learnerRef => $row) {
			if (in_array($learnerRef, $invited, true) === false && ($row['status'] ?? '') !== 'closed') {
				$writes[] = ['uuid' => self::uuidOf(row: $row), 'object' => array_merge($row, ['status' => 'closed'])];
			}
		}

		return $writes;
	}//end writesFor()

	/**
	 * The write for one invited child, or null when the row is in step or
	 * would be a new closed row.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string $learnerRef The child.
	 * @param bool $taken Whether the child has a time in the round.
	 * @param array<string, mixed>|null $row The child's current row, or null.
	 *
	 * @return array{uuid: string|null, object: array<string, mixed>}|null
	 */
	private static function writeFor(array $round, string $learnerRef, bool $taken, ?array $row): ?array {
		$status = self::statusFor(round: $round, taken: $taken);
		if ($row === null && $status === 'closed') {
			return null;
		}

		$object = self::objectFor(round: $round, learnerRef: $learnerRef, status: $status, row: $row);
		if ($row !== null && $object === $row) {
			return null;
		}

		return ['uuid' => self::uuidOf(row: $row), 'object' => $object];
	}//end writeFor()

	/**
	 * The invitation as it would be written: the row, the round's fields, the status and the task notice.
	 *
	 * @param array<string, mixed>      $round      The round.
	 * @param string                    $learnerRef The child.
	 * @param string                    $status     The status for the round.
	 * @param array<string, mixed>|null $row        The child's current row, or null.
	 *
	 * @return array<string, mixed> The invitation object.
	 */
	private static function objectFor(array $round, string $learnerRef, string $status, ?array $row): array {
		$object = array_merge(($row ?? []), (new ConferenceInvitationFields())->forRound(round: $round, learnerRef: $learnerRef), ['status' => $status]);
		$object = self::withBookingFollowingRound(object: $object, round: $round);

		$uuid = self::uuidOf(row: $row);
		if ($uuid !== null) {
			$object = self::withNoticeAction(object: $object, uuid: $uuid);
		}

		return $object;
	}//end objectFor()

	/**
	 * A round that no longer lets pupils book takes it back from her task.
	 *
	 * @param array<string, mixed> $object The invitation as it would be written.
	 * @param array<string, mixed> $round  The round.
	 *
	 * @return array<string, mixed>
	 */
	private static function withBookingFollowingRound(array $object, array $round): array {
		if (($object['pupilMayBook'] ?? false) === true && ($round['pupilMayBook'] ?? false) !== true) {
			$object['pupilMayBook'] = false;
		}

		return $object;
	}//end withBookingFollowingRound()

	/**
	 * A child's status in a round.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param bool $taken Whether the child has a time in the round.
	 *
	 * @return string `booked`, `open` or `closed`.
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
	 */
	public static function statusFor(array $round, bool $taken): string {
		if ($taken === true) {
			return 'booked';
		}

		if (($round['lifecycle'] ?? '') === 'booking-open') {
			return 'open';
		}

		return 'closed';
	}//end statusFor()

	/**
	 * The invitation with the button under the pupil's message ("Kies een
	 * tijd", her page with the times and this invitation chosen), or
	 * without it when she does not book herself or the id is not plain.
	 *
	 * @param array<string, mixed> $object The invitation.
	 * @param string $uuid Its id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-her-mentor-talk-invitation-in-her-messages
	 */
	public static function withNoticeAction(array $object, string $uuid): array {
		if (($object['pupilMayBook'] ?? false) !== true || preg_match('/^[A-Za-z0-9-]+\z/', $uuid) !== 1) {
			unset($object['noticeAction']);
			return $object;
		}

		$object['noticeAction'] = ['label' => self::NOTICE_ACTION_LABEL, 'href' => self::NOTICE_ACTION_PAGE . $uuid];
		return $object;
	}//end withNoticeAction()

	/**
	 * A new random uuid (version 4).
	 *
	 * @return string
	 */
	private static function newUuid(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUuid()

	/**
	 * The uuid of a stored row, or null for a new one.
	 *
	 * @param array<string, mixed>|null $row The row.
	 *
	 * @return string|null
	 */
	private static function uuidOf(?array $row): ?string {
		$uuid = ($row['id'] ?? ($row['uuid'] ?? null));
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return null;
	}//end uuidOf()

	/**
	 * The children who have a conversation time in the round.
	 *
	 * @param string $roundId The round.
	 *
	 * @return array<int, string>
	 */
	private function takenRefs(string $roundId): array {
		$refs = [];
		foreach ($this->rows(schema: self::SLOT_SCHEMA, roundId: $roundId) as $slot) {
			$learnerRef = ($slot['learnerRef'] ?? null);
			if (is_string($learnerRef) === true && $learnerRef !== ''
				&& in_array(($slot['lifecycle'] ?? ''), self::TIME_TAKEN, true) === true
			) {
				$refs[] = $learnerRef;
			}
		}

		return array_values(array_unique($refs));
	}//end takenRefs()

	/**
	 * The rows of one schema in one round, as arrays.
	 *
	 * @param string $schema The schema slug.
	 * @param string $roundId The round.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, string $roundId): array {
		$objects = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => $schema, 'conferenceRoundId' => $roundId],
				'limit' => 5000,
			],
			_rbac: false,
			_multitenancy: false
		);

		$rows = [];
		foreach ($objects as $object) {
			if (is_array($object) === false) {
				$object = $object->jsonSerialize();
			}

			$rows[] = $object;
		}

		return $rows;
	}//end rows()
}//end class
