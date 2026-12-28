<?php

/**
 * Learniq EmployerBookingProjection unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\EmployerBookingProjection;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The projection over an in-memory row set: what it reads, what it names
 * and what it stores.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\EmployerBookingProjection::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\EmployerBookingFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\CourseDayLines::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Portal\EmployerBookingStatusNote::class)]
class EmployerBookingProjectionTest extends TestCase {

	/**
	 * The rows by schema.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Rows the store answers without applying the filters.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $unfiltered = [];

	/**
	 * Every findAll() config.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * Every save: schema and object.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $saves = [];

	/**
	 * Display names by uid.
	 *
	 * @var array<string, string>
	 */
	private array $names = [];

	/**
	 * The projection over the rows.
	 *
	 * @param boolean $clock Whether to read today from the clock instead of a time factory.
	 *
	 * @return EmployerBookingProjection
	 */
	private function projection(bool $clock = false): EmployerBookingProjection {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->queries[] = $config;
				$filters = $config['filters'];
				$schema = $filters['schema'];
				unset($filters['register'], $filters['schema']);
				$found = $this->unfiltered[$schema] ?? [];
				foreach ($this->rows[$schema] ?? [] as $row) {
					if (isset($config['ids']) === true && in_array($row['id'], $config['ids'], true) === false) {
						continue;
					}

					foreach ($filters as $field => $value) {
						if (($row[$field] ?? null) !== $value) {
							continue 2;
						}
					}

					$found[] = $row;
				}

				if (isset($config['offset']) === true) {
					return array_slice(array: $found, offset: (int)$config['offset'], length: (int)($config['limit'] ?? 500));
				}

				return $found;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saves[] = [(string)$options->target->schema, $object];
				return OrEntityFactory::make($object + ['saved' => true], (string)$options->target->schema);
			}
		);

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(fn (string $uid): ?string => $this->names[$uid] ?? null);

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-10-01T09:00:00+00:00'));

		if ($clock === true) {
			return new EmployerBookingProjection(objectService: $objects, users: $users);
		}

		return new EmployerBookingProjection(objectService: $objects, users: $users, time: $time);
	}//end projection()

	/**
	 * A booking, its edition, course, day, one participant with a renewed
	 * certificate, a trainer and a location.
	 *
	 * @return void
	 */
	private function seed(): void {
		$this->rows = [
			'course-booking' => [['id' => 'b-1', 'cohortId' => 'ed-1', 'lifecycle' => 'confirmed', 'participantCount' => 1]],
			'cohort' => [['id' => 'ed-1', 'courseId' => 'course-1', 'teacherIds' => ['u-trainer'], 'locationId' => 'loc-1']],
			'course' => [['id' => 'course-1', 'name' => 'F-gassen']],
			'session' => [['id' => 's-1', 'cohortId' => 'ed-1', 'startsAt' => '2026-10-22T09:00:00+02:00', 'endsAt' => '2026-10-22T16:00:00+02:00']],
			'enrolment' => [['id' => 'en-1', 'bookingRef' => 'b-1', 'learnerRef' => 'lp-1', 'lifecycle' => 'enrolled']],
			'learner-profile' => [['id' => 'lp-1', 'firstName' => 'Piet', 'lastName' => 'Smit']],
			'credential' => [['id' => 'cr-1', 'renewalEnrolmentId' => 'en-1', 'expiresAt' => '2031-10-22T00:00:00+00:00', 'lifecycle' => 'issued']],
			'vestiging' => [['id' => 'loc-1', 'name' => ' Praktijkhal Zuiddrecht ', 'street' => 'Energieweg 8']],
		];
		$this->names = ['u-trainer' => ' Kees de Trainer '];
	}//end seed()

	/**
	 * A booking that does not exist answers null and stores nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownBookingAnswersNull(): void {
		$this->seed();

		self::assertNull(actual: $this->projection()->project(bookingId: 'b-unknown'));
		self::assertSame(expected: [], actual: $this->saves);
	}//end testAnUnknownBookingAnswersNull()

	/**
	 * The booking is stored with the course of its edition, the trainer's
	 * display name and the place, and the participant with the renewed
	 * certificate's expiry.
	 *
	 * @return void
	 */
	public function testABookingIsStoredWithTrainerPlaceAndCertificate(): void {
		$this->seed();

		$stored = $this->projection()->project(bookingId: 'b-1');

		self::assertNotNull(actual: $stored);
		self::assertTrue(condition: $stored['saved']);
		self::assertSame(expected: ['enrolment', 'course-booking'], actual: array_column($this->saves, 0));
		$enrolment = $this->saves[0][1];
		$booking = $this->saves[1][1];
		self::assertSame(expected: '2031-10-22', actual: $enrolment['certificateValidUntil']);
		self::assertSame(expected: 'Kees de Trainer', actual: $booking['trainerName']);
		self::assertSame(expected: 'Praktijkhal Zuiddrecht, Energieweg 8', actual: $booking['placeLabel']);
		self::assertSame(expected: 'course-1', actual: $booking['courseId']);
		self::assertSame(expected: 'F-gassen', actual: $booking['courseName']);
		self::assertSame(expected: ['lp-1'], actual: $booking['participantRefs']);
		self::assertTrue(condition: $booking['upcoming']);
	}//end testABookingIsStoredWithTrainerPlaceAndCertificate()

	/**
	 * Without a time factory today is the clock's: a course day in the past
	 * is no longer upcoming, where the fixed
	 * today before it still has it upcoming.
	 *
	 * @return void
	 */
	public function testWithoutATimeFactoryTodayIsTheClock(): void {
		$this->seed();
		$this->rows['session'][0]['startsAt'] = '2026-11-15T09:00:00+01:00';
		$this->rows['session'][0]['endsAt'] = '2026-11-15T16:00:00+01:00';

		$this->projection(clock: true)->project(bookingId: 'b-1');
		self::assertFalse(condition: $this->saves[1][1]['upcoming']);

		$this->saves = [];
		$this->projection()->project(bookingId: 'b-1');
		self::assertTrue(condition: $this->saves[1][1]['upcoming']);
	}//end testWithoutATimeFactoryTodayIsTheClock()

	/**
	 * A booking whose derived fields did not move is answered as it is
	 * stored, without a save.
	 *
	 * @return void
	 */
	public function testABookingThatDidNotMoveIsNotSaved(): void {
		$this->seed();
		$this->projection()->project(bookingId: 'b-1');
		$this->rows['course-booking'] = [$this->saves[1][1]];
		$this->rows['enrolment'] = [$this->saves[0][1]];
		$this->saves = [];

		$stored = $this->projection()->project(bookingId: 'b-1');

		self::assertSame(expected: [], actual: $this->saves);
		self::assertSame(expected: $this->rows['course-booking'][0], actual: $stored);
	}//end testABookingThatDidNotMoveIsNotSaved()

	/**
	 * A trainer whose display name is empty or only the uid is not named,
	 * nor a location without name and street, nor an edition without them.
	 *
	 * @return void
	 */
	public function testATrainerAndPlaceWithoutANameAreLeftOut(): void {
		foreach ([' ', 'u-trainer'] as $name) {
			$this->seed();
			$this->names = ['u-trainer' => $name];
			$this->rows['vestiging'] = [['id' => 'loc-1', 'name' => ' ', 'street' => '']];
			$this->saves = [];

			$this->projection()->project(bookingId: 'b-1');

			self::assertNull(actual: $this->saves[1][1]['trainerName']);
			self::assertNull(actual: $this->saves[1][1]['placeLabel']);
		}

		$this->seed();
		$this->rows['cohort'] = [['id' => 'ed-1', 'courseId' => 'course-1']];
		$this->saves = [];
		$this->projection()->project(bookingId: 'b-1');
		self::assertNull(actual: $this->saves[1][1]['trainerName']);
		self::assertNull(actual: $this->saves[1][1]['placeLabel']);
	}//end testATrainerAndPlaceWithoutANameAreLeftOut()

	/**
	 * A booking without a course anywhere is stored without a courseId.
	 *
	 * @return void
	 */
	public function testABookingWithoutACourseGetsNoCourseId(): void {
		$this->seed();
		$this->rows['cohort'] = [];

		$this->projection()->project(bookingId: 'b-1');

		self::assertArrayNotHasKey(key: 'courseId', array: $this->saves[1][1]);
	}//end testABookingWithoutACourseGetsNoCourseId()

	/**
	 * one() asks for the id across tenants, and answers null for an empty
	 * id without asking, or when the store answers another row.
	 *
	 * @return void
	 */
	public function testOneReadsByIdAndTrustsOnlyAMatchingRow(): void {
		$this->seed();
		$projection = $this->projection();

		self::assertSame(expected: 'F-gassen', actual: $projection->one(schema: 'course', id: 'course-1')['name']);
		$asked = [['filters' => ['register' => 'learniq', 'schema' => 'course'], 'ids' => ['course-1'], 'limit' => 1]];
		self::assertSame(expected: $asked, actual: $this->queries);

		$this->queries = [];
		self::assertNull(actual: $projection->one(schema: 'course', id: ''));
		self::assertSame(expected: [], actual: $this->queries);

		$this->unfiltered['course'] = [['id' => 'course-other']];
		self::assertNull(actual: $projection->one(schema: 'course', id: 'course-x'));
	}//end testOneReadsByIdAndTrustsOnlyAMatchingRow()

	/**
	 * many() does not ask with an empty filter value, and drops rows the
	 * store answered that do not match the filters.
	 *
	 * @return void
	 */
	public function testManyRefusesAnEmptyFilterAndRechecksTheRows(): void {
		$this->seed();
		$projection = $this->projection();

		self::assertSame(expected: [], actual: $projection->many(schema: 'session', filters: ['cohortId' => '']));
		self::assertSame(expected: [], actual: $this->queries);

		$this->unfiltered['session'] = [['id' => 's-x', 'cohortId' => 'ed-2']];
		self::assertSame(expected: ['s-1'], actual: array_column($projection->many(schema: 'session', filters: ['cohortId' => 'ed-1']), 'id'));
		$asked = [['filters' => ['register' => 'learniq', 'schema' => 'session', 'cohortId' => 'ed-1'], 'limit' => 500, 'offset' => 0]];
		self::assertSame(expected: $asked, actual: $this->queries);
	}//end testManyRefusesAnEmptyFilterAndRechecksTheRows()

	/**
	 * many() reads on while a page comes back full, so rows past the first 500 are kept.
	 *
	 * @return void
	 */
	public function testManyPagesPastTheFirstFiveHundred(): void {
		$this->seed();
		$full = [];
		for ($i = 0; $i < 500; $i++) {
			$full[] = ['id' => 's-'.$i, 'cohortId' => 'ed-9'];
		}

		$full[0]['id']               = 's-first';
		$this->unfiltered['session'] = $full;
		$projection                  = $this->projection();
		$rows                        = $projection->many(schema: 'session', filters: ['cohortId' => 'ed-9']);

		self::assertCount(expectedCount: 500, haystack: $rows);
		self::assertSame(expected: [0, 500], actual: array_column(array: $this->queries, column_key: 'offset'));
	}//end testManyPagesPastTheFirstFiveHundred()
}//end class
