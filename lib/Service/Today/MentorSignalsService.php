<?php

/**
 * Learniq Mentor Signals Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Signals in my class on a mentor's Today (board vaartveld/LqRoleB): reads the
 * groups the signed-in user mentors and the rows their signals are made of,
 * with her own rights, and answers one worded row per pupil with a signal.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers Signals in my class for a user.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */
class MentorSignalsService {

	/**
	 * The role tiles on Today, whose Pupils with a signal counts the same signals.
	 *
	 * @var TodayTiles
	 */
	private readonly TodayTiles $tiles;

	/**
	 * Constructor.
	 *
	 * @param FirstTodayReader $reader The reads, and the clock.
	 * @param LoggerInterface  $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FirstTodayReader $reader,
		private readonly LoggerInterface $logger,
	) {
		$this->tiles = new TodayTiles(reader: $reader, probe: new FirstTodayProbe(reader: $reader));
	}//end __construct()

	/**
	 * Signals in my class: one row per pupil of the groups the signed-in mentor mentors who has a signal, with
	 * its kind (attendance, grades, illness, care) and a line on what it is.
	 *
	 * Null when the read failed, so the page says so instead of showing a class without signals.
	 *
	 * @param IUser $user The mentor.
	 * @param IL10N $l10n The mentor's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, groupName: string}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function signalsFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$facts   = new MentorGroupFacts();
			$today   = $this->reader->groupsToday(context: $context, own: false, withCancelled: false, withMarks: true);
			$groups  = $facts->mentored(groups: $today, uid: $context->uid());
			$signals = $this->tiles->signalsOf(groups: $groups, context: $context);
			$names   = array_map(static fn (array $group): string => (string)(((array)($group['cohort'] ?? []))['name'] ?? ''), $groups);

			return [
				'rows'      => $this->rowsOf(signals: $signals, l10n: $l10n),
				'groupName' => implode(', ', array_filter($names, static fn (string $name): bool => $name !== '')),
			];
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] Signals in my class could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end signalsFor()

	/**
	 * The card's rows for the signals; no signals, no reads.
	 *
	 * @param list<array<string, mixed>> $signals The signals of her groups.
	 * @param IL10N                      $l10n    The reader's language.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rowsOf(array $signals, IL10N $l10n): array {
		if ($signals === []) {
			return [];
		}

		return (new MentorSignalRows())->rows(
			signals: $signals,
			profiles: $this->reader->profilesOf(learnerIds: array_map(static fn (array $signal): string => (string)$signal['learnerId'], $signals)),
			staff: $this->reader->staffByUser(),
			l10n: $l10n
		);
	}//end rowsOf()
}//end class
