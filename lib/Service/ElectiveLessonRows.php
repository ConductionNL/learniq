<?php

/**
 * Learniq Elective Lesson Rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One readable row per coming lesson of an optional-lesson offer, so that a
 * pupil's portal can list the lessons one by one and she signs up for the
 * date she wants (board vaartveld/Detail: "Dinsdag 6 oktober, 8e uur ...
 * Inschrijven voor dinsdag 6 oktober"; "Donderdag 8 oktober ... Deze
 * steunles is vol"). A row carries copies only: when and where, the subject
 * and the groups of its offer, the places left as a number and as a line,
 * whether it takes sign-ups now, and a note for a full lesson. The lessons
 * and the sign-ups stay where they are; the rows follow them on every write
 * of the offer or of one of its sign-ups.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\ElectiveServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\L10N\IFactory;
use Throwable;

/**
 * Writes and reads the lesson rows of an offer.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
 */
class ElectiveLessonRows {

	/**
	 * The schema of a lesson row.
	 *
	 * @var string
	 */
	public const SCHEMA = 'elective-lesson';

	/**
	 * A lesson that takes sign-ups now and has a place left.
	 *
	 * @var string
	 */
	public const OPEN = 'open';

	/**
	 * A lesson whose places are all taken.
	 *
	 * @var string
	 */
	public const FULL = 'full';

	/**
	 * A lesson whose sign-up window is not open now.
	 *
	 * @var string
	 */
	public const CLOSED = 'closed';

	/**
	 * The fields compared to tell whether a stored row is stale.
	 *
	 * @var array<int, string>
	 */
	private const COMPARED = [
		'offerId',
		'lessonKey',
		'sessionId',
		'timetableSessionRef',
		'title',
		'startsAt',
		'endsAt',
		'location',
		'courseId',
		'eligibleCohortIds',
		'offerName',
		'teacherName',
		'capacity',
		'placesLeft',
		'placesLeftLine',
		'lifecycle',
		'note',
	];

	/**
	 * Constructor.
	 *
	 * @param ElectiveServiceInterface $electives   Lessons, windows and sign-ups.
	 * @param ElectiveOfferCopies      $copies      The places-left line.
	 * @param ObjectService            $objects     The rows' store.
	 * @param IFactory                 $l10nFactory Translations for the note.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ElectiveServiceInterface $electives,
		private readonly ElectiveOfferCopies $copies,
		private readonly ObjectService $objects,
		private readonly IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * The rows of an offer's lessons that have not started, first lesson first.
	 *
	 * An offer that is not open lists none: no lesson of it takes a sign-up.
	 *
	 * @param array<string, mixed> $offer The offer, with its `id`.
	 * @param DateTimeImmutable    $now   Now.
	 *
	 * @return array<string, array<string, mixed>> Keyed by lesson key.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	public function rows(array $offer, DateTimeImmutable $now): array {
		$offerId = (string)($offer['id'] ?? '');
		if ($offerId === '' || ($offer['lifecycle'] ?? '') !== 'open') {
			return [];
		}

		$rows = [];
		foreach ($this->electives->lessons(offer: $offer) as $key => $lesson) {
			$start = $this->moment(value: (string)($lesson['startsAt'] ?? ''));
			if ($start === null || $start <= $now) {
				continue;
			}

			$rows[(string)$key] = $this->row(offer: $offer, lesson: $lesson, now: $now);
		}

		return $rows;
	}//end rows()

	/**
	 * Bring the stored rows of an offer in line with its lessons: write a
	 * new or changed row, remove the row of a lesson that has started or
	 * left the offer.
	 *
	 * @param array<string, mixed> $offer The offer, with its `id`.
	 * @param DateTimeImmutable    $now   Now.
	 *
	 * @return int The rows written or removed.
	 *
	 * @throws Throwable When OpenRegister refuses a read or a write.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	public function sync(array $offer, DateTimeImmutable $now): int {
		$offerId = (string)($offer['id'] ?? '');
		if ($offerId === '') {
			return 0;
		}

		$stored = $this->storedByKey(offerId: $offerId);
		$changes = 0;
		foreach ($this->rows(offer: $offer, now: $now) as $key => $row) {
			$old = null;
			if (isset($stored[$key]) === true) {
				$old = array_shift($stored[$key]);
			}

			$changes += $this->writeRow(row: $row, old: $old);
		}

		// What is still stored belongs to a lesson that started or left the offer.
		return $changes + $this->deleteRows(rows: array_merge([], ...array_values($stored)));
	}//end sync()

	/**
	 * The stored rows of an offer, grouped by lesson key.
	 *
	 * @param string $offerId The offer's id.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 *
	 * @throws Throwable When OpenRegister refuses the read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	private function storedByKey(string $offerId): array {
		$stored = [];
		foreach ($this->storedRows(offerId: $offerId) as $row) {
			$stored[(string)($row['lessonKey'] ?? '')][] = $row;
		}

		return $stored;
	}//end storedByKey()

	/**
	 * Write a fresh row over its stored one, unless nothing changed.
	 *
	 * @param array<string, mixed>      $row The fresh row.
	 * @param array<string, mixed>|null $old The stored row of the same lesson, or null.
	 *
	 * @return int 1 when the row was written, 0 when it was already up to date.
	 *
	 * @throws Throwable When OpenRegister refuses the write.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	private function writeRow(array $row, ?array $old): int {
		if ($old !== null && $this->same(stored: $old, fresh: $row) === true) {
			return 0;
		}

		$uuid = null;
		if ($old !== null) {
			$uuid = $this->idOf(row: $old);
		}

		$target = new ObjectFindTarget(register: ElectiveServiceInterface::REGISTER, schema: self::SCHEMA);
		$this->objects->saveObject(object: $row, options: new ObjectSaveOptions(target: $target, uuid: $uuid), _rbac: false, _multitenancy: false);
		return 1;
	}//end writeRow()

	/**
	 * Remove stored rows.
	 *
	 * @param list<array<string, mixed>> $rows The rows to remove.
	 *
	 * @return int The rows removed.
	 *
	 * @throws Throwable When OpenRegister refuses a delete.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	private function deleteRows(array $rows): int {
		$target = new ObjectFindTarget(register: ElectiveServiceInterface::REGISTER, schema: self::SCHEMA);
		foreach ($rows as $old) {
			$this->objects->deleteObject(new ObjectDeletion(uuid: $this->idOf(row: $old), target: $target), _rbac: false, _multitenancy: false);
		}

		return count($rows);
	}//end deleteRows()

	/**
	 * Bring the lesson rows of every open offer in line, as after a load of
	 * an example set, whose dates the load moves without a write of the
	 * offers' own.
	 *
	 * @param DateTimeImmutable $now Now.
	 *
	 * @return int The rows written or removed.
	 *
	 * @throws Throwable When OpenRegister refuses a read or a write.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	public function syncOpenOffers(DateTimeImmutable $now): int {
		$changes = 0;
		foreach ($this->electives->openOffers() as $offer) {
			$offer['id'] = $this->idOf(row: $offer);
			$changes += $this->sync(offer: $offer, now: $now);
		}

		return $changes;
	}//end syncOpenOffers()

	/**
	 * One lesson row of an offer, by its id.
	 *
	 * @param string $lessonId The row's id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	public function find(string $lessonId): ?array {
		if ($lessonId === '') {
			return null;
		}

		$config = ['ids' => [$lessonId], 'filters' => ['register' => ElectiveServiceInterface::REGISTER, 'schema' => self::SCHEMA]];
		foreach ($this->read(config: $config) as $row) {
			if ($this->idOf(row: $row) === $lessonId) {
				return $row;
			}
		}

		return null;
	}//end find()

	/**
	 * The row of one lesson.
	 *
	 * @param array<string, mixed> $offer  The offer.
	 * @param array<string, mixed> $lesson The lesson, as ElectiveService::lessons() gives it.
	 * @param DateTimeImmutable    $now    Now.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $offer, array $lesson, DateTimeImmutable $now): array {
		$offerId = (string)$offer['id'];
		$key = (string)$lesson['key'];
		$capacity = (int)($offer['capacityPerLesson'] ?? 0);
		$left = max(0, $capacity - count($this->electives->activeSignUps(offerId: $offerId, key: $key)));
		$window = $this->electives->window(offer: $offer, startsAt: (string)$lesson['startsAt']);
		$offerName = (string)($offer['name'] ?? '');
		$teacher = trim((string)($offer['teacherName'] ?? ''));

		$lifecycle = $this->lifecycleOf(left: $left, isOpen: $this->electives->isOpen(window: $window, now: $now));
		$note = null;
		if ($lifecycle === self::FULL) {
			$note = $this->fullNote(teacher: $teacher);
		}

		return [
			'offerId' => $offerId,
			'lessonKey' => $key,
			'sessionId' => $lesson['sessionId'] ?? null,
			'timetableSessionRef' => $lesson['timetableSessionRef'] ?? null,
			'title' => $this->orNull(value: $this->lessonTitle(lesson: $lesson, offerName: $offerName)),
			'startsAt' => (string)$lesson['startsAt'],
			'endsAt' => $this->orNull(value: (string)($lesson['endsAt'] ?? '')),
			'location' => $this->orNull(value: trim((string)($lesson['location'] ?? ''))),
			'courseId' => $this->orNull(value: (string)($offer['courseId'] ?? '')),
			'eligibleCohortIds' => array_values(array_filter((array)($offer['eligibleCohortIds'] ?? []), 'is_string')),
			'offerName' => $offerName,
			'teacherName' => $this->orNull(value: $teacher),
			'capacity' => $capacity,
			'placesLeft' => $left,
			'placesLeftLine' => $this->copies->placesLeftLine(left: $left),
			'lifecycle' => $lifecycle,
			'note' => $note,
			'tenant_id' => (string)($offer['tenant_id'] ?? ''),
		];
	}//end row()

	/**
	 * Full when no place is left, else open or closed by the sign-up window.
	 *
	 * @param int  $left   The places left.
	 * @param bool $isOpen Whether the sign-up window is open.
	 *
	 * @return string
	 */
	private function lifecycleOf(int $left, bool $isOpen): string {
		if ($left === 0) {
			return self::FULL;
		}

		if ($isOpen === true) {
			return self::OPEN;
		}

		return self::CLOSED;
	}//end lifecycleOf()

	/**
	 * The lesson's own name, only when it says something the offer does not
	 * ("Extra steunles voor de toets" under "Steunles wiskunde").
	 *
	 * @param array<string, mixed> $lesson    The lesson.
	 * @param string               $offerName The offer's name.
	 *
	 * @return string
	 */
	private function lessonTitle(array $lesson, string $offerName): string {
		$title = trim((string)($lesson['title'] ?? ''));
		if ($title === $offerName) {
			return '';
		}

		return $title;
	}//end lessonTitle()

	/**
	 * What a pupil reads under a full lesson, in the instance's language
	 * (the row is read by every pupil, as the places-left line is).
	 *
	 * @param string $teacher The offer's teacher, or empty.
	 *
	 * @return string
	 */
	private function fullNote(string $teacher): string {
		$l10n = $this->l10nFactory->get(AppIdentity::APP_ID, $this->l10nFactory->findGenericLanguage(AppIdentity::APP_ID));
		if ($teacher === '') {
			return $l10n->t('This lesson is full. Another lesson may still have places.');
		}

		return $l10n->t('This lesson is full. Another lesson may still have places, or ask %s whether an extra lesson is coming.', [$teacher]);
	}//end fullNote()

	/**
	 * Whether a stored row already says what a fresh one says.
	 *
	 * @param array<string, mixed> $stored The stored row.
	 * @param array<string, mixed> $fresh  The fresh row.
	 *
	 * @return bool
	 */
	private function same(array $stored, array $fresh): bool {
		foreach (self::COMPARED as $field) {
			if (($stored[$field] ?? null) !== ($fresh[$field] ?? null)) {
				return false;
			}
		}

		return true;
	}//end same()

	/**
	 * The stored rows of an offer.
	 *
	 * @param string $offerId The offer.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function storedRows(string $offerId): array {
		return array_values(
			array_filter(
				$this->read(
					config: ['filters' => ['register' => ElectiveServiceInterface::REGISTER, 'schema' => self::SCHEMA, 'offerId' => $offerId], 'limit' => 500]
				),
				static fn (array $row): bool => (string)($row['offerId'] ?? '') === $offerId
			)
		);
	}//end storedRows()

	/**
	 * Rows as arrays.
	 *
	 * @param array<string, mixed> $config The findAll configuration.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function read(array $config): array {
		$out = [];
		foreach ($this->objects->findAll($config, _rbac: false, _multitenancy: false) as $row) {
			if (is_array($row) === true) {
				$out[] = $row;
				continue;
			}

			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$out[] = (array)$row->jsonSerialize();
			}
		}

		return $out;
	}//end read()

	/**
	 * A row's id.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? '')));
	}//end idOf()

	/**
	 * A moment, or null when the value is not one.
	 *
	 * @param string $value An ISO 8601 date-time.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function moment(string $value): ?DateTimeImmutable {
		if ($value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $exception) {
			return null;
		}
	}//end moment()

	/**
	 * A string, or null when it is empty.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	private function orNull(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end orNull()
}//end class
