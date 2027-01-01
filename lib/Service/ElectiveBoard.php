<?php

/**
 * Learniq Elective Board
 *
 * What the learner's "Optional lessons" page and the coordinator's roster
 * show: per lesson its times, free places and window, the learner's own
 * sign-up, and for staff who signed up and which eligible learners did not.
 * Reads only, through ElectiveService.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-for-an-optional-lesson-inside-the-window
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Learniq\Kernel\Contracts\ElectiveBoardInterface;
use OCP\IUserManager;

/**
 * The learner's offers and the coordinator's roster.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-for-an-optional-lesson-inside-the-window
 */
class ElectiveBoard implements ElectiveBoardInterface {

	/**
	 * Constructor.
	 *
	 * @param ElectiveService   $electives Offers, lessons and places.
	 * @param IUserManager|null $users     Display names on the roster; the uid without it.
	 */
	public function __construct(
		private readonly ElectiveService $electives,
		private readonly ?IUserManager $users=null,
	) {
	}//end __construct()

	/**
	 * The open offers a learner may sign up for, with their lessons.
	 *
	 * @param string            $learnerId The learner.
	 * @param DateTimeImmutable|null $now       Now; the current time when null.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-for-an-optional-lesson-inside-the-window
	 */
	#[\Override]
	public function forLearner(string $learnerId, ?DateTimeImmutable $now=null): array {
		$now = ($now ?? new DateTimeImmutable('now'));
		$offers = [];
		foreach ($this->electives->openOffers() as $offer) {
			$eligible = $this->electives->eligibleLearners(offer: $offer);
			if ($eligible !== null && in_array($learnerId, $eligible, true) === false) {
				continue;
			}

			$signUps = $this->electives->activeSignUps(offerId: (string)$offer['id']);
			$lessons = [];
			foreach ($this->electives->lessons(offer: $offer) as $key => $lesson) {
				$lessons[] = array_merge(
					$this->lessonState(offer: $offer, lesson: $lesson, signUps: $signUps, now: $now),
					['mySignUpId' => $this->mine(signUps: $signUps, key: $key, learnerId: $learnerId)]
				);
			}

			$offers[] = [
				'id' => (string)$offer['id'],
				'name' => (string)($offer['name'] ?? ''),
				'description' => (string)($offer['description'] ?? ''),
				'lessons' => $lessons,
			];
		}//end foreach

		return $offers;
	}//end forLearner()

	/**
	 * Per lesson who signed up and which eligible learners did not, each with
	 * the learner's display name.
	 *
	 * @param string            $offerId The offer.
	 * @param DateTimeImmutable|null $now     Now; the current time when null.
	 *
	 * @return array<string, mixed>|null The roster, or null for an unknown offer.
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-coordinator-places-learners-who-missed-the-window
	 */
	#[\Override]
	public function roster(string $offerId, ?DateTimeImmutable $now=null): ?array {
		$now = ($now ?? new DateTimeImmutable('now'));
		$offer = $this->electives->offer(offerId: $offerId);
		if ($offer === null) {
			return null;
		}

		$eligible = ($this->electives->eligibleLearners(offer: $offer) ?? []);
		$signUps = $this->electives->activeSignUps(offerId: $offerId);
		$lessons = [];
		foreach ($this->electives->lessons(offer: $offer) as $key => $lesson) {
			$here = array_values(array_filter($signUps, fn (array $row): bool => $this->electives->lessonKey(row: $row) === $key));
			$missing = array_values(array_diff($eligible, array_column($here, 'learnerId')));
			$lessons[] = array_merge(
				$this->lessonState(offer: $offer, lesson: $lesson, signUps: $signUps, now: $now),
				[
					'offerId' => $offerId,
					'signUps' => array_map(fn (array $row): array => $this->signUpRow(row: $row), $here),
					'notSignedUp' => $missing,
					'notSignedUpLearners' => array_map(
						fn (string $uid): array => ['learnerId' => $uid, 'learnerName' => $this->displayName(uid: $uid)],
						$missing
					),
				]
			);
		}

		return [
			'id' => $offerId,
			'name' => (string)($offer['name'] ?? ''),
			'capacityPerLesson' => (int)($offer['capacityPerLesson'] ?? 0),
			'lessons' => $lessons,
		];
	}//end roster()

	/**
	 * One sign-up on the roster, with the learner's display name.
	 *
	 * @param array<string, mixed> $row The sign-up.
	 *
	 * @return array{id: string, learnerId: string, learnerName: string, status: string, madeVia: mixed}
	 */
	private function signUpRow(array $row): array {
		return [
			'id' => (string)($row['id'] ?? ''),
			'learnerId' => (string)($row['learnerId'] ?? ''),
			'learnerName' => $this->displayName(uid: (string)($row['learnerId'] ?? '')),
			'status' => (string)($row['status'] ?? ''),
			'madeVia' => $row['madeVia'] ?? null,
		];
	}//end signUpRow()

	/**
	 * A lesson's times, window and free places; `opensLater` while its window
	 * has yet to open (else a closed window has closed).
	 *
	 * @param array<string, mixed>             $offer   The offer.
	 * @param array<string, mixed>             $lesson  The lesson.
	 * @param array<int, array<string, mixed>> $signUps The offer's active sign-ups.
	 * @param DateTimeImmutable                $now     Now.
	 *
	 * @return array<string, mixed>
	 */
	private function lessonState(array $offer, array $lesson, array $signUps, DateTimeImmutable $now): array {
		$window = $this->electives->window(offer: $offer, startsAt: (string)$lesson['startsAt']);

		return [
			'key' => $lesson['key'],
			'sessionId' => $lesson['sessionId'],
			'timetableSessionRef' => $lesson['timetableSessionRef'],
			'title' => $lesson['title'],
			'startsAt' => $lesson['startsAt'],
			'endsAt' => $lesson['endsAt'],
			'freePlaces' => $this->freePlaces(offer: $offer, taken: $this->taken(signUps: $signUps, lessonKey: $lesson['key'])),
			...$this->windowFields(window: $window, now: $now),
		];
	}//end lessonState()

	/**
	 * How many places of a lesson are still free.
	 *
	 * @param array<string, mixed> $offer The offer.
	 * @param int                  $taken How many of the lesson's places are taken.
	 *
	 * @return int
	 */
	private function freePlaces(array $offer, int $taken): int {
		return max(0, (int)($offer['capacityPerLesson'] ?? 0) - $taken);
	}//end freePlaces()

	/**
	 * How many of the offer's active sign-ups are on a lesson.
	 *
	 * @param array<int, array<string, mixed>> $signUps   The offer's active sign-ups.
	 * @param string                           $lessonKey The lesson's key.
	 *
	 * @return int
	 */
	private function taken(array $signUps, string $lessonKey): int {
		return count(array_filter($signUps, fn (array $row): bool => $this->electives->lessonKey(row: $row) === $lessonKey));
	}//end taken()

	/**
	 * When a lesson's sign-up window opens and closes, and whether it is open now.
	 *
	 * @param array<string, mixed> $window The lesson's window.
	 * @param DateTimeImmutable    $now    Now.
	 *
	 * @return array<string, mixed>
	 */
	private function windowFields(array $window, DateTimeImmutable $now): array {
		return [
			'opensAt' => $window['opensAt']?->format(DateTimeInterface::ATOM),
			'closesAt' => $window['closesAt']?->format(DateTimeInterface::ATOM),
			'windowOpen' => $this->electives->isOpen(window: $window, now: $now),
			'opensLater' => ($window['opensAt'] !== null && $window['opensAt'] > $now),
		];
	}//end windowFields()

	/**
	 * A learner's display name, or the uid when the account is unknown.
	 *
	 * @param string $uid The learner.
	 *
	 * @return string
	 */
	private function displayName(string $uid): string {
		return (string)($this->users?->getDisplayName($uid) ?? $uid);
	}//end displayName()

	/**
	 * The learner's own active sign-up on a lesson.
	 *
	 * @param array<int, array<string, mixed>> $signUps   The offer's active sign-ups.
	 * @param string                           $key       The lesson key.
	 * @param string                           $learnerId The learner.
	 *
	 * @return string|null The sign-up's uuid.
	 */
	private function mine(array $signUps, string $key, string $learnerId): ?string {
		foreach ($signUps as $row) {
			if ((string)($row['learnerId'] ?? '') === $learnerId && $this->electives->lessonKey(row: $row) === $key) {
				return (string)($row['id'] ?? '');
			}
		}

		return null;
	}//end mine()
}//end class
