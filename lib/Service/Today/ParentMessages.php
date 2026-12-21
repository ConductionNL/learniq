<?php

/**
 * Learniq Parent Messages
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rule behind the "Messages from parents" card on Today: of the
 * conversations portaliq's staff messaging hands the teacher (only those she
 * takes part in), the newest three by their last message, each with its title,
 * the pupil it is about, the last line and whether something in it is unread
 * by her. The Mentor view narrows the conversations to the pupils of her
 * mentor class. Rows already read go in, so every case is a unit test.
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
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * The newest conversations with parents for Today.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T5
 */
final class ParentMessages {
	use RowValues;

	/**
	 * How many conversations the card lists.
	 *
	 * @var int
	 */
	public const LIMIT = 3;

	/**
	 * How many characters of the last message the card shows.
	 *
	 * @var int
	 */
	public const LINE_LENGTH = 140;

	/**
	 * The threads about one of the pupils, or all threads without pupils.
	 *
	 * The Mentor view narrows the conversations to the pupils of her mentor
	 * class: a thread counts when its `recordRef` is one of their references.
	 *
	 * @param list<array<string, mixed>> $threads   The caller's threads.
	 * @param list<string>|null          $pupilRefs The pupils to narrow to, or null for all.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-switches-today-to-her-mentor-class
	 */
	public function about(array $threads, ?array $pupilRefs): array {
		if ($pupilRefs === null) {
			return array_values($threads);
		}

		return array_values(
			array_filter($threads, static fn (array $thread): bool => in_array((string)($thread['recordRef'] ?? ''), $pupilRefs, true) === true)
		);
	}//end about()

	/**
	 * The newest conversations of the caller, newest first.
	 *
	 * A conversation's moment is its last message (`sentAt`), else the moment
	 * it was opened (`createdAt`). A message is unread when someone else sent
	 * it and the caller is not in its `readBy`. The card lists LIMIT of them.
	 *
	 * @param list<array<string, mixed>>                $threads  The caller's threads, as portaliq lists them.
	 * @param array<string, list<array<string, mixed>>> $byThread The messages per thread id.
	 * @param string                                    $staffRef The caller's own reference (her user id).
	 * @param list<array<string, mixed>>                $others   Rows of the same shape from elsewhere (a colleague's note), ranked with them.
	 *
	 * @return array<string, mixed> threads (threadId, kind, title, about, line, sentAt, fromMe, unread), unreadCount, total.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/proposal.md
	 */
	public function newest(array $threads, array $byThread, string $staffRef, array $others=[]): array {
		$rows = [];
		foreach ($threads as $thread) {
			$threadId = self::idOf(row: $thread);
			if ($threadId !== '') {
				$rows[] = $this->row(thread: $thread, threadId: $threadId, messages: ($byThread[$threadId] ?? []), staffRef: $staffRef);
			}
		}

		$rows = array_merge($rows, $others);
		usort($rows, static fn (array $one, array $two): int => strcmp((string)$two['sentAt'], (string)$one['sentAt']));

		return [
			'threads' => array_slice($rows, 0, self::LIMIT),
			'unreadCount' => count(array_filter($rows, static fn (array $row): bool => $row['unread'] === true)),
			'total' => count($rows),
		];
	}//end newest()

	/**
	 * One conversation as the card reads it.
	 *
	 * @param array<string, mixed>       $thread   The thread.
	 * @param string                     $threadId Its id.
	 * @param list<array<string, mixed>> $messages Its messages.
	 * @param string                     $staffRef The caller.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $thread, string $threadId, array $messages, string $staffRef): array {
		$last = $this->lastOf(messages: $messages);
		$unread = $this->hasUnread(messages: $messages, staffRef: $staffRef);

		return [
			'threadId' => $threadId,
			'kind' => 'parent',
			'title' => (string)($thread['title'] ?? ''),
			'about' => (string)($thread['recordLabel'] ?? ''),
			'line' => $this->line(body: (string)($last['body'] ?? '')),
			'sentAt' => (string)($last['sentAt'] ?? ($thread['createdAt'] ?? '')),
			'fromMe' => ($last !== null && (string)($last['senderRef'] ?? '') === $staffRef),
			'unread' => $unread,
		];
	}//end row()

	/**
	 * The newest message of a thread.
	 *
	 * @param list<array<string, mixed>> $messages Its messages.
	 *
	 * @return array<string, mixed>|null
	 */
	private function lastOf(array $messages): ?array {
		$last = null;
		foreach ($messages as $message) {
			if ($last === null || strcmp((string)($message['sentAt'] ?? ''), (string)($last['sentAt'] ?? '')) > 0) {
				$last = $message;
			}
		}

		return $last;
	}//end lastOf()

	/**
	 * Whether the caller has not read a message somebody else sent.
	 *
	 * @param list<array<string, mixed>> $messages Its messages.
	 * @param string                     $staffRef The caller.
	 *
	 * @return bool
	 */
	private function hasUnread(array $messages, string $staffRef): bool {
		foreach ($messages as $message) {
			$sender = (string)($message['senderRef'] ?? '');
			if ($sender !== $staffRef && in_array($staffRef, (array)($message['readBy'] ?? []), true) === false) {
				return true;
			}
		}

		return false;
	}//end hasUnread()

	/**
	 * The last message on one line, cut at a word.
	 *
	 * @param string $body The message.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-parents-and-colleagues-wrote-about-her-class
	 */
	public function line(string $body): string {
		$line = trim((string)preg_replace('/\s+/u', ' ', $body));
		if (mb_strlen($line) <= self::LINE_LENGTH) {
			return $line;
		}

		$cut = mb_substr($line, 0, self::LINE_LENGTH);
		$space = mb_strrpos($cut, ' ');
		if ($space !== false && $space > (self::LINE_LENGTH / 2)) {
			$cut = mb_substr($cut, 0, $space);
		}

		return rtrim($cut, " ,.;:") . '…';
	}//end line()
}//end class
