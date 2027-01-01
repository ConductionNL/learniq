<?php

/**
 * Learniq Mentor Talks Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads a mentor's talks of next week for her Today (board vaartveld/LqRoleB,
 * "Mentorgesprekken volgende week") and sends "Herinnering sturen": every
 * pupil of her mentor groups who chose no time yet gets a reminder on the
 * open invitation she reads in her Berichten.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The mentor talks card and its reminder.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */
class MentorTalksService {

	/**
	 * Constructor.
	 *
	 * @param FirstTodayReader $reader        Reads with the caller's own rights.
	 * @param ObjectService    $objectService Writes the reminder on the invitation.
	 * @param LoggerInterface  $logger        Logs a failed read or write.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FirstTodayReader $reader,
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The card of the signed-in mentor, or null when it could not be read.
	 *
	 * @param IUser $user The mentor.
	 * @param IL10N $l10n Her language.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 */
	public function talksFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$talks   = new MentorTalks(l10n: $l10n);
			[$groups, $rounds, $slots] = $this->read(context: $context, talks: $talks);
			$pupils   = array_map('strval', array_keys((new MentorGroupFacts())->pupils(groups: $groups)));
			$profiles = $this->reader->profilesOf(learnerIds: $pupils);
			$parents  = (new MentorTalkPeople())->parentIdsOf(slots: $slots, profiles: $profiles);
			if ($parents !== []) {
				$profiles += $this->reader->profilesOf(learnerIds: $parents);
			}

			return $talks->card(groups: $groups, rounds: $rounds, slots: $slots, profiles: $profiles, now: $context->now);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[MentorTalksService] The mentor talks could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}//end try
	}//end talksFor()

	/**
	 * The mentor talks over the school for a head's Today (board vaartveld/LqRoleC, Mentorgesprekken), over the
	 * groups the reader may open, or null when it could not be read.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n Her language.
	 *
	 * @return array{rows: list<array<string, mixed>>, planned: int, total: int, days: string, closing: string}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 */
	public function schoolFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);

			return (new SchoolTalks(l10n: $l10n))->card(
				groups: $this->reader->groupsToday(context: $context, own: false, withCancelled: false, withMarks: true),
				rounds: $this->reader->rows(schema: 'conference-round'),
				slots: $this->reader->rows(schema: 'conference-slot'),
				now: $context->now
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[MentorTalksService] The mentor talks over the school could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end schoolFor()

	/**
	 * "Herinnering sturen": remind every pupil of her mentor groups without a time,
	 * on the open invitation of a round that is still open for booking.
	 *
	 * @param IUser $user The mentor.
	 * @param IL10N $l10n Her language.
	 *
	 * @return array{status: int, reminded: int, skipped: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
	 */
	public function remind(IUser $user, IL10N $l10n): array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$talks   = new MentorTalks(l10n: $l10n);
			[$groups, $rounds, $slots] = $this->read(context: $context, talks: $talks);
			$open = array_values(
				array_filter(
					$rounds,
					static fn (array $round): bool => $talks->openUntil(rounds: [$round], now: $context->now) !== null
				)
			);
			$reminders = new MentorTalkReminders(objectService: $this->objectService);
			$waiting   = $reminders->withoutTime(groups: $groups, slots: $slots);
			if ($open === [] || $waiting === []) {
				return ['status' => 404, 'reminded' => 0, 'skipped' => 0];
			}

			return $reminders->send(
				invitations: $this->invitationsOf(rounds: $open, learnerIds: $waiting),
				now: $context->now
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[MentorTalksService] The mentor talk reminder could not be sent: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return ['status' => 503, 'reminded' => 0, 'skipped' => 0];
		}//end try
	}//end remind()

	/**
	 * Her mentor groups, her talk rounds and her slots in them.
	 *
	 * @param TodayContext $context The caller and now.
	 * @param MentorTalks  $talks   The card.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
	 */
	private function read(TodayContext $context, MentorTalks $talks): array {
		$uid    = $context->uid();
		$today  = $this->reader->groupsToday(context: $context, own: false, withCancelled: false, withMarks: true);
		$groups = (new MentorGroupFacts())->mentored(groups: $today, uid: $uid);
		if ($groups === []) {
			return [[], [], []];
		}

		$rounds = $talks->roundsOf(groups: $groups, rounds: $this->reader->rows(schema: 'conference-round'), uid: $uid);

		return [$groups, $rounds, $this->slotsOf(rounds: $rounds, uid: $uid)];
	}//end read()

	/**
	 * Her slots in the given rounds.
	 *
	 * @param list<array<string, mixed>> $rounds The rounds.
	 * @param string                     $uid    The mentor.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function slotsOf(array $rounds, string $uid): array {
		$roundIds = array_flip(array_map(static fn (array $round): string => self::idOf(row: $round), $rounds));

		return array_values(
			array_filter(
				$this->reader->rows(schema: 'conference-slot', filters: ['teacherId' => $uid]),
				static fn (array $slot): bool => isset($roundIds[(string)($slot['conferenceRoundId'] ?? '')]) === true
			)
		);
	}//end slotsOf()

	/**
	 * The open invitations of the rounds for the pupils who still have to choose.
	 *
	 * @param list<array<string, mixed>> $rounds     The rounds open for booking.
	 * @param list<string>               $learnerIds The pupils without a time.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function invitationsOf(array $rounds, array $learnerIds): array {
		$refs = [];
		foreach ($this->reader->profilesOf(learnerIds: $learnerIds) as $profile) {
			$ref = self::idOf(row: $profile);
			if ($ref !== '') {
				$refs[$ref] = true;
			}
		}

		$invitations = [];
		foreach ($rounds as $round) {
			$rows = $this->reader->rows(schema: 'conference-invitation', filters: ['conferenceRoundId' => self::idOf(row: $round)]);
			foreach ($rows as $row) {
				if (($row['status'] ?? '') === 'open' && isset($refs[(string)($row['learnerRef'] ?? '')]) === true) {
					$invitations[] = $row;
				}
			}
		}

		return $invitations;
	}//end invitationsOf()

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
