<?php

/**
 * Learniq Guardian Conversation
 *
 * The rules of the conversation with a pupil's guardians on the pupil's
 * page: which of portaliq's threads are about this pupil, their newest
 * messages oldest first, each on the school's side or the guardians', and
 * the thread a reply goes to.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-conversation-with-the-guardians-is-on-the-pupils-page
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

/**
 * Pure rules over portaliq's thread and message rows.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-conversation-with-the-guardians-is-on-the-pupils-page
 */
final class GuardianConversation {

	/**
	 * How many of the newest messages the page shows.
	 */
	public const LIMIT = 20;

	/**
	 * The side of a message the school sent.
	 */
	public const SIDE_SCHOOL = 'us';

	/**
	 * The side of a message a guardian sent.
	 */
	public const SIDE_GUARDIAN = 'them';

	/**
	 * The threads about this pupil: those whose `recordRef` is one of the pupil's references.
	 *
	 * @param array<int, array<string, mixed>> $threads    Portaliq thread rows.
	 * @param array<int, string>               $pupilRefs  The pupil's user id and profile ids.
	 *
	 * @return array<int, array<string, mixed>> The threads about the pupil.
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T5
	 */
	public function aboutPupil(array $threads, array $pupilRefs): array {
		$refs = array_values(array_filter(array_map('strval', $pupilRefs), static fn (string $ref): bool => $ref !== ''));
		if ($refs === []) {
			return [];
		}

		return array_values(
			array_filter(
				$threads,
				fn (array $thread): bool => in_array((string)($thread['recordRef'] ?? ''), $refs, true) && $this->idOf(row: $thread) !== ''
			)
		);
	}//end aboutPupil()

	/**
	 * The newest messages of the threads, oldest first, mapped for the page.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byThread Messages per thread id.
	 * @param callable(string): ?string                        $staffName The display name of a sender who is a member
	 *                                                                    of staff, null for anyone else.
	 *
	 * @return array<int, array{id: string, threadId: string, text: string, time: string, side: string, author: string}>
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T5
	 */
	public function messages(array $byThread, callable $staffName): array {
		$rows = [];
		foreach ($byThread as $threadId => $messages) {
			foreach ($messages as $message) {
				if (trim((string)($message['body'] ?? '')) !== '') {
					$rows[] = $this->rowOf(message: ['threadId' => (string)$threadId] + $message, staffName: $staffName);
				}
			}
		}

		usort($rows, fn (array $left, array $right): int => $this->timeOf(value: $left['time']) <=> $this->timeOf(value: $right['time']));

		return array_slice($rows, max(0, (count($rows) - self::LIMIT)));
	}//end messages()

	/**
	 * One message as the page shows it: a member of staff speaks for the school, anyone else is the guardian.
	 *
	 * @param array<string, mixed>      $message   The message, with the id of the thread it belongs to as `threadId`.
	 * @param callable(string): ?string $staffName The display name of a sender who is a member of staff, null for anyone else.
	 *
	 * @return array{id: string, threadId: string, text: string, time: string, side: string, author: string}
	 */
	private function rowOf(array $message, callable $staffName): array {
		$author = self::authorOf(message: $message, staffName: $staffName);
		$side   = self::SIDE_SCHOOL;
		if ($author === null) {
			$side = self::SIDE_GUARDIAN;
		}

		return [
			'id'       => $this->idOf(row: $message),
			'threadId' => (string)$message['threadId'],
			'text'     => trim((string)($message['body'] ?? '')),
			'time'     => (string)($message['sentAt'] ?? ''),
			'side'     => $side,
			'author'   => (string)$author,
		];
	}//end rowOf()

	/**
	 * The display name of a message's sender when a member of staff sent it, null for anyone else.
	 *
	 * @param array<string, mixed>      $message   The message.
	 * @param callable(string): ?string $staffName The display name of a sender who is a member of staff, null for anyone else.
	 *
	 * @return string|null
	 */
	private static function authorOf(array $message, callable $staffName): ?string {
		$sender = (string)($message['senderRef'] ?? '');
		if ($sender === '') {
			return null;
		}

		return $staffName($sender);
	}//end authorOf()

	/**
	 * The thread a reply goes to: the one with the newest message, else the first.
	 *
	 * @param array<int, array<string, mixed>>                $threads  The threads about the pupil.
	 * @param array<int, array{threadId: string, time: string}> $messages The mapped messages, oldest first.
	 *
	 * @return string|null The thread id, or null when there is no thread.
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T5
	 */
	public function replyThread(array $threads, array $messages): ?string {
		$last = end($messages);
		if (is_array($last) === true && $last['threadId'] !== '') {
			return $last['threadId'];
		}

		foreach ($threads as $thread) {
			$id = $this->idOf(row: $thread);
			if ($id !== '') {
				return $id;
			}
		}

		return null;
	}//end replyThread()

	/**
	 * A row's id: `id`, else `uuid`, else `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T5
	 */
	public function idOf(array $row): string {
		$self = [];
		if (is_array($row['@self'] ?? null) === true) {
			$self = $row['@self'];
		}

		return (string)($row['id'] ?? ($row['uuid'] ?? ($self['id'] ?? '')));
	}//end idOf()

	/**
	 * A timestamp for sorting; an unreadable one sorts first.
	 *
	 * @param string $value The ISO time.
	 *
	 * @return int
	 */
	private function timeOf(string $value): int {
		$time = strtotime($value);
		if ($time === false) {
			return 0;
		}

		return $time;
	}//end timeOf()
}//end class
