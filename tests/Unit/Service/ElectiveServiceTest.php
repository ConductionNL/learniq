<?php

/**
 * Learniq ElectiveService unit tests.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\ElectiveService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The offers, lessons, windows, sign-ups and callers of the electives.
 */
#[CoversClass(ElectiveService::class)]
class ElectiveServiceTest extends TestCase {

	/**
	 * The findAll configs read.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * The service over rows per schema.
	 *
	 * @param array<string, array<int, mixed>> $bySchema Rows findAll returns per schema.
	 *
	 * @return ElectiveService
	 */
	private function service(array $bySchema): ElectiveService {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config, bool $_rbac = true, bool $_multitenancy = true) use ($bySchema): array {
				$this->queries[] = [$config, $_rbac, $_multitenancy];
				return ($bySchema[$config['filters']['schema']] ?? []);
			}
		);

		return new ElectiveService(objectService: $objects);
	}//end service()

	/**
	 * An entity whose serialisation is the given data.
	 *
	 * @param array<string, mixed> $data The serialised data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);

		return $entity;
	}//end entity()

	/**
	 * One offer or sign-up is read as the system, gets its id, and is null
	 * when missing or refused.
	 *
	 * @return void
	 */
	public function testOneRowIsReadAsTheSystem(): void {
		$calls = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$calls): ?ObjectEntity {
				$calls[] = [$id, $options?->schema, $options?->register, $_rbac, $_multitenancy];
				return match ($id) {
					'offer-1' => $this->entity(data: ['name' => 'Steunles']),
					'sign-1' => $this->entity(data: ['id' => 'own-id', 'status' => 'signed-up']),
					'boom' => throw new RuntimeException('refused'),
					default => null,
				};
			}
		);
		$service = new ElectiveService(objectService: $objects);

		self::assertSame(expected: ['name' => 'Steunles', 'id' => 'offer-1'], actual: $service->offer(offerId: 'offer-1'));
		self::assertSame(expected: ['id' => 'own-id', 'status' => 'signed-up'], actual: $service->signUp(signUpId: 'sign-1'));
		self::assertNull(actual: $service->offer(offerId: 'missing'));
		self::assertNull(actual: $service->signUp(signUpId: 'boom'));
		self::assertSame(
			expected: [
				['offer-1', 'elective-offer', 'learniq', false, false],
				['sign-1', 'elective-sign-up', 'learniq', false, false],
				['missing', 'elective-offer', 'learniq', false, false],
				['boom', 'elective-sign-up', 'learniq', false, false],
			],
			actual: $calls
		);
	}//end testOneRowIsReadAsTheSystem()

	/**
	 * The lesson key is the session id, else source:externalRef, else empty.
	 *
	 * @return void
	 */
	public function testLessonKey(): void {
		$service = $this->service(bySchema: []);

		self::assertSame(expected: 'tue-6', actual: $service->lessonKey(row: ['sessionId' => 'tue-6', 'timetableSessionRef' => ['externalRef' => 'x']]));
		$ref = ['sourceSystem' => 'zermelo', 'externalRef' => '42'];
		self::assertSame(expected: 'zermelo:42', actual: $service->lessonKey(row: ['sessionId' => '', 'timetableSessionRef' => $ref]));
		self::assertSame(expected: ':42', actual: $service->lessonKey(row: ['sessionId' => 7, 'timetableSessionRef' => ['externalRef' => '42']]));
		self::assertSame(expected: '', actual: $service->lessonKey(row: ['timetableSessionRef' => ['sourceSystem' => 'zermelo']]));
		self::assertSame(expected: '', actual: $service->lessonKey(row: ['timetableSessionRef' => 'zermelo:42']));
		self::assertSame(expected: '', actual: $service->lessonKey(row: []));
	}//end testLessonKey()

	/**
	 * Lessons come from the offer's sessions and timetable refs, keyed, by start.
	 *
	 * @return void
	 */
	public function testLessonsMergeSessionsAndRefsByStart(): void {
		$service = $this->service(
			bySchema: [
				'session' => [
					['id' => 'thu-8', 'title' => 'Extra', 'startsAt' => '2026-10-08T15:20:00+02:00', 'endsAt' => '2026-10-08T16:10:00+02:00', 'location' => '2.14'],
					$this->entity(data: ['id' => 'tue-6', 'startsAt' => '2026-10-06T15:20:00+02:00']),
					['title' => 'no id'],
					'not a row',
				],
			]
		);

		$lessons = $service->lessons(
			offer: [
				'sessionIds' => ['thu-8', 'tue-6', 3],
				'timetableSessionRefs' => [
					[
						'sourceSystem' => 'zermelo', 'externalRef' => '42', 'title' => 'Ref',
						'startsAt' => '2026-10-07T09:00:00+02:00', 'endsAt' => 'e', 'location' => 'l',
					],
					['sourceSystem' => 'zermelo'],
				],
			]
		);

		self::assertSame(expected: ['tue-6', 'zermelo:42', 'thu-8'], actual: array_keys($lessons));
		self::assertSame(
			expected: [
				'key' => 'tue-6', 'sessionId' => 'tue-6', 'timetableSessionRef' => null, 'title' => '',
				'startsAt' => '2026-10-06T15:20:00+02:00', 'endsAt' => '', 'location' => '',
			],
			actual: $lessons['tue-6']
		);
		self::assertSame(
			expected: [
				'key' => 'zermelo:42',
				'sessionId' => null,
				'timetableSessionRef' => ['sourceSystem' => 'zermelo', 'externalRef' => '42'],
				'title' => 'Ref',
				'startsAt' => '2026-10-07T09:00:00+02:00',
				'endsAt' => 'e',
				'location' => 'l',
			],
			actual: $lessons['zermelo:42']
		);
		self::assertSame(expected: ['Extra', '2.14'], actual: [$lessons['thu-8']['title'], $lessons['thu-8']['location']]);
		self::assertSame(
			expected: [[['ids' => ['thu-8', 'tue-6'], 'filters' => ['register' => 'learniq', 'schema' => 'session']], false, false]],
			actual: $this->queries
		);
	}//end testLessonsMergeSessionsAndRefsByStart()

	/**
	 * An offer without session ids reads no sessions.
	 *
	 * @return void
	 */
	public function testLessonsWithoutSessionIdsReadNothing(): void {
		self::assertSame(expected: [], actual: $this->service(bySchema: [])->lessons(offer: ['sessionIds' => [1, 2]]));
		self::assertSame(expected: [], actual: $this->queries);
	}//end testLessonsWithoutSessionIdsReadNothing()

	/**
	 * A fixed window takes the offer's dates; a relative one counts back from the lesson.
	 *
	 * @return void
	 */
	public function testWindow(): void {
		$service = $this->service(bySchema: []);

		$fixed = $service->window(offer: ['opensAt' => '2026-09-01T00:00:00+00:00', 'closesAt' => 'not a date'], startsAt: '2026-10-06T15:20:00+00:00');
		self::assertSame(expected: '2026-09-01T00:00:00+00:00', actual: $fixed['opensAt']?->format(DATE_ATOM));
		self::assertNull(actual: $fixed['closesAt']);

		$unset = $service->window(offer: ['windowMode' => 'fixed', 'opensAt' => 5], startsAt: '');
		self::assertSame(expected: ['opensAt' => null, 'closesAt' => null], actual: $unset);

		$relative = $service->window(
			offer: ['windowMode' => 'relative', 'opensDaysBefore' => 7, 'closesHoursBefore' => 12],
			startsAt: '2026-10-06T15:20:00+00:00'
		);
		self::assertSame(
			expected: ['2026-09-29T15:20:00+00:00', '2026-10-06T03:20:00+00:00'],
			actual: [$relative['opensAt']?->format(DATE_ATOM), $relative['closesAt']?->format(DATE_ATOM)]
		);

		$bare = $service->window(offer: ['windowMode' => 'relative'], startsAt: '2026-10-06T15:20:00+00:00');
		self::assertSame(
			expected: ['2026-10-06T15:20:00+00:00', '2026-10-06T15:20:00+00:00'],
			actual: [$bare['opensAt']?->format(DATE_ATOM), $bare['closesAt']?->format(DATE_ATOM)]
		);

		self::assertSame(expected: ['opensAt' => null, 'closesAt' => null], actual: $service->window(offer: ['windowMode' => 'relative'], startsAt: ''));
	}//end testWindow()

	/**
	 * The window is open from its opening up to, not at, its closing; unset edges do not close it.
	 *
	 * @return void
	 */
	public function testIsOpen(): void {
		$service = $this->service(bySchema: []);
		$opens = new DateTimeImmutable('2026-10-01T00:00:00Z');
		$closes = new DateTimeImmutable('2026-10-05T00:00:00Z');

		$before = new DateTimeImmutable('2026-09-30T23:59:59Z');
		self::assertFalse(condition: $service->isOpen(window: ['opensAt' => $opens, 'closesAt' => $closes], now: $before));
		self::assertTrue(condition: $service->isOpen(window: ['opensAt' => $opens, 'closesAt' => $closes], now: $opens));
		self::assertFalse(condition: $service->isOpen(window: ['opensAt' => $opens, 'closesAt' => $closes], now: $closes));
		self::assertTrue(condition: $service->isOpen(window: ['opensAt' => null, 'closesAt' => null], now: $closes));
		self::assertTrue(condition: $service->isOpen(window: ['opensAt' => $opens, 'closesAt' => null], now: $closes));
	}//end testIsOpen()

	/**
	 * A lesson that starts in 10 hours, with sign-up closing 12 hours before it, is closed to the learner.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-the-window-has-closed
	 */
	public function testTheWindowHasClosedTenHoursBeforeALesson(): void {
		$service = $this->service(bySchema: []);
		$now = new DateTimeImmutable('2026-10-06T05:20:00Z');
		$window = $service->window(
			offer: ['windowMode' => 'relative', 'opensDaysBefore' => 7, 'closesHoursBefore' => 12],
			startsAt: '2026-10-06T15:20:00+00:00'
		);

		self::assertFalse(condition: $service->isOpen(window: $window, now: $now));
		self::assertTrue(condition: $service->isOpen(window: $window, now: new DateTimeImmutable('2026-10-06T03:19:59Z')));
	}//end testTheWindowHasClosedTenHoursBeforeALesson()

	/**
	 * Active sign-ups exclude withdrawn ones, other offers and, with a key, other lessons.
	 *
	 * @return void
	 */
	public function testActiveSignUps(): void {
		$signUps = [
			['id' => 'a', 'offerId' => 'offer-1', 'sessionId' => 'tue-6', 'status' => 'signed-up'],
			['id' => 'b', 'offerId' => 'offer-1', 'sessionId' => 'thu-8'],
			['id' => 'c', 'offerId' => 'offer-1', 'sessionId' => 'tue-6', 'status' => 'withdrawn'],
			['id' => 'd', 'offerId' => 'offer-2', 'sessionId' => 'tue-6', 'status' => 'signed-up'],
		];
		$service = $this->service(bySchema: ['elective-sign-up' => $signUps]);

		self::assertSame(expected: ['a', 'b'], actual: array_column($service->activeSignUps(offerId: 'offer-1'), 'id'));
		self::assertSame(expected: ['a'], actual: array_column($service->activeSignUps(offerId: 'offer-1', key: 'tue-6'), 'id'));
		self::assertSame(
			expected: ['filters' => ['register' => 'learniq', 'schema' => 'elective-sign-up', 'offerId' => 'offer-1']],
			actual: $this->queries[0][0]
		);
	}//end testActiveSignUps()

	/**
	 * Eligible learners are the unique learners of the eligible cohorts; no cohorts means everyone.
	 *
	 * @return void
	 */
	public function testEligibleLearners(): void {
		$service = $this->service(
			bySchema: [
				'cohort' => [
					['id' => 'h4b', 'learnerIds' => ['lea', 'bo', '', 7]],
					['id' => 'h4c', 'learnerIds' => ['bo', 'kim']],
					['id' => 'h4d'],
				],
			]
		);

		self::assertNull(actual: $service->eligibleLearners(offer: ['eligibleCohortIds' => [1]]));
		self::assertNull(actual: $service->eligibleLearners(offer: []));
		self::assertSame(expected: [], actual: $this->queries);
		self::assertSame(expected: ['lea', 'bo', 'kim'], actual: $service->eligibleLearners(offer: ['eligibleCohortIds' => ['h4b', 'h4c', 'h4d']]));
		self::assertSame(
			expected: ['ids' => ['h4b', 'h4c', 'h4d'], 'filters' => ['register' => 'learniq', 'schema' => 'cohort']],
			actual: $this->queries[0][0]
		);
	}//end testEligibleLearners()

	/**
	 * The open offers are read by lifecycle; a refused read is no offers.
	 *
	 * @return void
	 */
	public function testOpenOffers(): void {
		$service = $this->service(bySchema: ['elective-offer' => [['id' => 'offer-1']]]);
		self::assertSame(expected: [['id' => 'offer-1']], actual: $service->openOffers());
		self::assertSame(
			expected: [[['filters' => ['register' => 'learniq', 'schema' => 'elective-offer', 'lifecycle' => 'open']], false, false]],
			actual: $this->queries
		);

		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('refused'));
		self::assertSame(expected: [], actual: (new ElectiveService(objectService: $objects))->openOffers());
	}//end testOpenOffers()

	/**
	 * The caller is staff through admin or a staff group, else an integration, else a learner.
	 *
	 * @return void
	 */
	public function testCaller(): void {
		$service = $this->service(bySchema: []);

		self::assertSame(
			expected: ['uid' => 'root', 'admin' => true, 'staff' => true, 'integration' => false, 'via' => 'coordinator'],
			actual: $service->caller(uid: 'root', groups: ['admin'])
		);
		self::assertSame(
			expected: ['uid' => 't', 'admin' => false, 'staff' => true, 'integration' => true, 'via' => 'coordinator'],
			actual: $service->caller(uid: 't', groups: ['team-leads', 'elective-integrations'])
		);
		self::assertSame(
			expected: ['uid' => 'sys', 'admin' => false, 'staff' => false, 'integration' => true, 'via' => 'integration'],
			actual: $service->caller(uid: 'sys', groups: ['elective-integrations'])
		);
		self::assertSame(
			expected: ['uid' => 'lea', 'admin' => false, 'staff' => false, 'integration' => false, 'via' => 'learner'],
			actual: $service->caller(uid: 'lea', groups: ['learners'])
		);
	}//end testCaller()
}//end class
