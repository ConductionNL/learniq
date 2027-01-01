<?php

/**
 * Learniq ElectiveLessonRows unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\ElectiveLessonRows;
use OCA\Learniq\Service\ElectiveOfferCopies;
use OCA\Learniq\Service\ElectiveService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The lesson rows of the steunles of board vaartveld/Detail: Tuesday with
 * six places left, Thursday's extra lesson full.
 */
#[CoversClass(ElectiveLessonRows::class)]
#[UsesClass(ElectiveService::class)]
#[UsesClass(ElectiveOfferCopies::class)]
class ElectiveLessonRowsTest extends TestCase {

	/**
	 * The stored lesson rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $stored = [];

	/**
	 * The rows saved, with the uuid they were saved under.
	 *
	 * @var array<int, array{object: array<string, mixed>, uuid: ?string}>
	 */
	private array $saved = [];

	/**
	 * The uuids removed.
	 *
	 * @var array<int, string>
	 */
	private array $deleted = [];

	/**
	 * The open offers the store holds.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $openOffers = [];

	/**
	 * The offer: Tuesday's steunles, Thursday's extra one, the Tuesday after.
	 *
	 * @return array<string, mixed>
	 */
	private function offer(): array {
		return [
			'id' => 'offer-1',
			'name' => 'Steunles wiskunde',
			'lifecycle' => 'open',
			'courseId' => 'course-wa',
			'teacherName' => 'Meneer Bos',
			'sessionIds' => ['tue-6', 'thu-8', 'tue-13'],
			'capacityPerLesson' => 12,
			'windowMode' => 'relative',
			'opensDaysBefore' => 7,
			'closesHoursBefore' => 12,
			'eligibleCohortIds' => ['h4b'],
			'tenant_id' => 'vaartveld',
		];
	}//end offer()

	/**
	 * The service over a real ElectiveService.
	 *
	 * @return ElectiveLessonRows
	 */
	private function rows(): ElectiveLessonRows {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$schema = $config['filters']['schema'] ?? '';
				if ($schema === 'session') {
					return [
						['id' => 'tue-6', 'title' => 'Steunles wiskunde', 'startsAt' => '2026-10-06T15:20:00+02:00', 'endsAt' => '2026-10-06T16:10:00+02:00', 'location' => 'Lokaal 2.14'],
						['id' => 'thu-8', 'title' => 'Extra steunles voor de toets', 'startsAt' => '2026-10-08T15:20:00+02:00', 'endsAt' => '2026-10-08T16:10:00+02:00', 'location' => 'Lokaal 2.14'],
						['id' => 'tue-13', 'title' => 'Steunles wiskunde', 'startsAt' => '2026-10-13T15:20:00+02:00', 'endsAt' => '2026-10-13T16:10:00+02:00', 'location' => 'Lokaal 2.14'],
					];
				}

				if ($schema === 'elective-sign-up') {
					$signUps = [];
					for ($i = 0; $i < 6; $i++) {
						$signUps[] = ['offerId' => 'offer-1', 'sessionId' => 'tue-6', 'status' => 'signed-up'];
					}

					for ($i = 0; $i < 12; $i++) {
						$signUps[] = ['offerId' => 'offer-1', 'sessionId' => 'thu-8', 'status' => 'signed-up'];
					}

					$signUps[] = ['offerId' => 'offer-1', 'sessionId' => 'tue-6', 'status' => 'withdrawn'];

					return $signUps;
				}

				if ($schema === ElectiveLessonRows::SCHEMA) {
					return $this->stored;
				}

				if ($schema === 'elective-offer') {
					return $this->openOffers;
				}

				return [];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) {
				$this->saved[] = ['object' => $object, 'uuid' => $options->uuid];
				return OrEntityFactory::make($object, ElectiveLessonRows::SCHEMA);
			}
		);
		$objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion): bool {
				$this->deleted[] = $deletion->uuid;
				return true;
			}
		);
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => 'nl:' . vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $many, int $count): string => 'nl:' . str_replace('%n', (string)$count, ($count === 1 ? $one : $many))
		);
		$factory = $this->createMock(type: IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$factory->method('findGenericLanguage')->willReturn('nl');
		$electives = new ElectiveService(objectService: $objects);

		return new ElectiveLessonRows(
			electives: $electives,
			copies: new ElectiveOfferCopies(electives: $electives, l10nFactory: $factory),
			objects: $objects,
			l10nFactory: $factory
		);
	}//end rows()

	/**
	 * On Monday 5 October at noon: Tuesday takes sign-ups with six places
	 * left; Thursday's extra lesson is full and says so; the Tuesday after
	 * has all its places but its window opens on the 6th.
	 *
	 * @return void
	 */
	public function testEachComingLessonIsARowWithItsPlaces(): void {
		$rows = $this->rows()->rows(offer: $this->offer(), now: new DateTimeImmutable('2026-10-05T12:00:00+02:00'));

		self::assertSame(expected: ['tue-6', 'thu-8', 'tue-13'], actual: array_keys($rows));
		self::assertSame(
			expected: ['open', 6, 'nl:6 places left', null, null],
			actual: [$rows['tue-6']['lifecycle'], $rows['tue-6']['placesLeft'], $rows['tue-6']['placesLeftLine'], $rows['tue-6']['note'], $rows['tue-6']['title']]
		);
		self::assertSame(
			expected: ['full', 0, 'nl:No places left', 'Extra steunles voor de toets'],
			actual: [$rows['thu-8']['lifecycle'], $rows['thu-8']['placesLeft'], $rows['thu-8']['placesLeftLine'], $rows['thu-8']['title']]
		);
		self::assertSame(
			expected: 'nl:This lesson is full. Another lesson may still have places, or ask Meneer Bos whether an extra lesson is coming.',
			actual: $rows['thu-8']['note']
		);
		self::assertSame(expected: ['closed', 12], actual: [$rows['tue-13']['lifecycle'], $rows['tue-13']['placesLeft']]);
		self::assertSame(
			expected: ['offer-1', 'course-wa', ['h4b'], 'Steunles wiskunde', 12, 'Lokaal 2.14', 'vaartveld'],
			actual: [
				$rows['tue-6']['offerId'], $rows['tue-6']['courseId'], $rows['tue-6']['eligibleCohortIds'], $rows['tue-6']['offerName'],
				$rows['tue-6']['capacity'], $rows['tue-6']['location'], $rows['tue-6']['tenant_id'],
			]
		);
	}//end testEachComingLessonIsARowWithItsPlaces()

	/**
	 * A lesson that starts in ten hours, with its window closing twelve hours
	 * before the start, reads closed and keeps its six free places; the full
	 * lesson two days later still reads full.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-the-window-has-closed
	 *
	 * @return void
	 */
	public function testALessonStartingWithinTheClosingHoursReadsClosed(): void {
		$rows = $this->rows()->rows(offer: $this->offer(), now: new DateTimeImmutable('2026-10-06T05:20:00+02:00'));

		self::assertSame(expected: 'closed', actual: $rows['tue-6']['lifecycle']);
		self::assertSame(expected: 6, actual: $rows['tue-6']['placesLeft']);
		self::assertSame(expected: 'full', actual: $rows['thu-8']['lifecycle']);
	}//end testALessonStartingWithinTheClosingHoursReadsClosed()

	/**
	 * A lesson that has started is no longer a row, and an offer that is
	 * not open has none.
	 *
	 * @return void
	 */
	public function testAStartedLessonAndAClosedOfferHaveNoRow(): void {
		$service = $this->rows();
		$rows = $service->rows(offer: $this->offer(), now: new DateTimeImmutable('2026-10-07T09:00:00+02:00'));
		self::assertSame(expected: ['thu-8', 'tue-13'], actual: array_keys($rows));
		self::assertSame(expected: 'open', actual: $rows['tue-13']['lifecycle']);

		$closed = array_merge($this->offer(), ['lifecycle' => 'closed']);
		self::assertSame(expected: [], actual: $service->rows(offer: $closed, now: new DateTimeImmutable('2026-10-05T12:00:00+02:00')));
	}//end testAStartedLessonAndAClosedOfferHaveNoRow()

	/**
	 * Sync writes a new row, rewrites a changed one under its own uuid,
	 * leaves an unchanged one alone and removes the row of a lesson that
	 * started.
	 *
	 * @return void
	 */
	public function testSyncWritesChangedRowsAndRemovesStartedOnes(): void {
		$now = new DateTimeImmutable('2026-10-05T12:00:00+02:00');
		$fresh = $this->rows()->rows(offer: $this->offer(), now: $now);
		$this->stored = [
			array_merge($fresh['tue-6'], ['id' => 'row-tue-6', 'placesLeft' => 7, 'placesLeftLine' => 'nl:7 places left']),
			array_merge($fresh['thu-8'], ['id' => 'row-thu-8']),
			['id' => 'row-tue-29-sep', 'offerId' => 'offer-1', 'lessonKey' => 'tue-29-sep'],
		];
		$this->saved = [];

		$changes = $this->rows()->sync(offer: $this->offer(), now: $now);

		self::assertSame(expected: 3, actual: $changes);
		self::assertSame(expected: ['row-tue-6', null], actual: array_column($this->saved, 'uuid'));
		self::assertSame(expected: [6, 'tue-13'], actual: [$this->saved[0]['object']['placesLeft'], $this->saved[1]['object']['lessonKey']]);
		self::assertSame(expected: ['row-tue-29-sep'], actual: $this->deleted);
	}//end testSyncWritesChangedRowsAndRemovesStartedOnes()

	/**
	 * An offer without an id syncs nothing and touches no row.
	 *
	 * @return void
	 */
	public function testSyncOfAnOfferWithoutIdChangesNothing(): void {
		$this->stored = [['id' => 'row-x', 'offerId' => '', 'lessonKey' => 'x']];

		$offer = $this->offer();
		unset($offer['id']);
		self::assertSame(expected: 0, actual: $this->rows()->sync(offer: $offer, now: new DateTimeImmutable('2026-10-05T12:00:00+02:00')));
		self::assertSame(expected: [], actual: $this->saved);
		self::assertSame(expected: [], actual: $this->deleted);
	}//end testSyncOfAnOfferWithoutIdChangesNothing()

	/**
	 * Every open offer is synced under the id its metadata carries, and the
	 * changes add up.
	 *
	 * @return void
	 */
	public function testSyncOpenOffersSyncsEachOfferUnderItsId(): void {
		$offer = $this->offer();
		unset($offer['id']);
		$offer['@self'] = ['id' => 'offer-1'];
		$this->openOffers = [$offer];

		$changes = $this->rows()->syncOpenOffers(now: new DateTimeImmutable('2026-10-05T12:00:00+02:00'));

		self::assertSame(expected: 3, actual: $changes);
		self::assertSame(
			expected: ['offer-1', 'offer-1', 'offer-1'],
			actual: array_map(static fn (array $saved): string => $saved['object']['offerId'], $this->saved)
		);

		$this->saved = [];
		$this->openOffers = [];
		self::assertSame(expected: 0, actual: $this->rows()->syncOpenOffers(now: new DateTimeImmutable('2026-10-05T12:00:00+02:00')));
	}//end testSyncOpenOffersSyncsEachOfferUnderItsId()

	/**
	 * Find returns the row whose id matches, read from an array or an
	 * entity; an empty or unknown id finds nothing.
	 *
	 * @return void
	 */
	public function testFindReturnsTheRowWithThatId(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * The serialised row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'row-b', 'lessonKey' => 'thu-8'];
			}
		};
		$this->stored = [['id' => 'row-a', 'lessonKey' => 'tue-6'], new \stdClass(), $entity];
		$service = $this->rows();

		self::assertSame(expected: ['id' => 'row-a', 'lessonKey' => 'tue-6'], actual: $service->find(lessonId: 'row-a'));
		self::assertSame(expected: ['uuid' => 'row-b', 'lessonKey' => 'thu-8'], actual: $service->find(lessonId: 'row-b'));
		self::assertNull(actual: $service->find(lessonId: 'row-c'));
		self::assertNull(actual: $service->find(lessonId: ''));
	}//end testFindReturnsTheRowWithThatId()

	/**
	 * A full lesson of an offer without a teacher gets the note without a
	 * name; a lesson without a start or with an unreadable one is no row.
	 *
	 * @return void
	 */
	public function testFullNoteWithoutTeacherAndLessonsWithoutAStart(): void {
		$offer = array_merge(
			$this->offer(),
			[
				'teacherName' => '  ',
				'timetableSessionRefs' => [
					['sourceSystem' => 'zermelo', 'externalRef' => 'no-start'],
					['sourceSystem' => 'zermelo', 'externalRef' => 'bad-start', 'startsAt' => 'not a moment'],
				],
			]
		);

		$rows = $this->rows()->rows(offer: $offer, now: new DateTimeImmutable('2026-10-05T12:00:00+02:00'));

		self::assertSame(expected: ['tue-6', 'thu-8', 'tue-13'], actual: array_keys($rows));
		self::assertSame(expected: 'nl:This lesson is full. Another lesson may still have places.', actual: $rows['thu-8']['note']);
		self::assertNull(actual: $rows['thu-8']['teacherName']);
	}//end testFullNoteWithoutTeacherAndLessonsWithoutAStart()
}//end class
