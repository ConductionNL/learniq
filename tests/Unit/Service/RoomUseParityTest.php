<?php

/**
 * Parity of the `room-use` report template against the room use report code.
 *
 * The engine is not available to a unit test, so the template's `use-per-room`
 * section is evaluated here by a small stand-in: group the sessions by the
 * section's `groupBy`, add the section's metrics. The fixture holds lessons
 * that sit inside the opening hours, so clipping plays no part and the two
 * sides must agree; further cases pin the lesson clipped to the opening hours
 * (a deliberate difference) and the cancelled lesson (left out on both sides).
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/room-use-engine-template/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\OpeningHoursSettings;
use OCA\Learniq\Service\RoomUtilisationService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Timetabling\Source\TimetableSource;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The hours in use per room: the old service against the template's section.
 */
#[CoversNothing]
class RoomUseParityTest extends TestCase {

	/**
	 * The rooms the fixture reads.
	 *
	 * @var list<array<string,mixed>>
	 */
	private const ROOMS = [
		['id' => 'r-a', 'name' => 'A', 'code' => 'A1', 'kind' => 'classroom', 'capacity' => 30, 'buildingCode' => 'B1'],
		['id' => 'r-b', 'name' => 'B', 'code' => 'B1', 'kind' => 'lab', 'capacity' => 20, 'buildingCode' => 'B1'],
	];

	/**
	 * Lessons inside the default opening hours (Monday to Thursday, 08:00 to 17:00).
	 *
	 * @var list<array<string,mixed>>
	 */
	private const SESSIONS = [
		['id' => 's-1', 'startsAt' => '2026-04-20T09:00:00+02:00', 'endsAt' => '2026-04-20T10:30:00+02:00', 'roomId' => 'r-a'],
		['id' => 's-2', 'startsAt' => '2026-04-21T13:00:00+02:00', 'endsAt' => '2026-04-21T14:00:00+02:00', 'roomId' => 'r-a'],
		['id' => 's-3', 'startsAt' => '2026-04-21T10:00:00+02:00', 'endsAt' => '2026-04-21T12:15:00+02:00', 'roomId' => 'r-b'],
	];

	/**
	 * Every room's hours in use are the same from the service and from the template.
	 *
	 * @return void
	 */
	public function testHoursInUseEqualTheTemplateFiguresForLessonsInsideOpeningHours(): void {
		$old = $this->oldHoursPerRoom(sessions: self::SESSIONS);
		$new = $this->templateHoursPerRoom(sessions: self::SESSIONS);

		$this->assertSame(['r-a' => 2.5, 'r-b' => 2.3], $old);
		$this->assertEqualsWithDelta($old, $new, 0.05, 'Same hours per room, to the template\'s one decimal.');
	}//end testHoursInUseEqualTheTemplateFiguresForLessonsInsideOpeningHours()

	/**
	 * The template counts a lesson whole; the old code clips it to the opening hours.
	 *
	 * This is the deliberate difference named in the proposal, pinned so it is
	 * not lost when the template gains open hours.
	 *
	 * @return void
	 */
	public function testALessonOutsideOpeningHoursIsCountedWholeByTheTemplate(): void {
		$sessions = [
			['id' => 's-9', 'startsAt' => '2026-04-20T07:00:00+02:00', 'endsAt' => '2026-04-20T09:00:00+02:00', 'roomId' => 'r-a'],
		];

		$this->assertSame(['r-a' => 1.0], $this->oldHoursPerRoom(sessions: $sessions));
		$this->assertSame(['r-a' => 2.0], $this->templateHoursPerRoom(sessions: $sessions));
	}//end testALessonOutsideOpeningHoursIsCountedWholeByTheTemplate()

	/**
	 * A cancelled lesson is not use: the service and the template both leave it out.
	 *
	 * @return void
	 */
	public function testACancelledLessonIsLeftOutByTheServiceAndTheTemplate(): void {
		$sessions = [
			['id' => 's-1', 'startsAt' => '2026-04-20T09:00:00+02:00', 'endsAt' => '2026-04-20T10:00:00+02:00', 'roomId' => 'r-a', 'lifecycle' => 'scheduled'],
			['id' => 's-2', 'startsAt' => '2026-04-21T09:00:00+02:00', 'endsAt' => '2026-04-21T10:00:00+02:00', 'roomId' => 'r-a', 'lifecycle' => 'cancelled'],
		];

		$this->assertSame(['r-a' => 1.0], $this->oldHoursPerRoom(sessions: $sessions));
		$this->assertSame(['r-a' => 1.0], $this->templateHoursPerRoom(sessions: $sessions));
	}//end testACancelledLessonIsLeftOutByTheServiceAndTheTemplate()

	/**
	 * A lesson without a room is counted once by the service and by the template's `lessons-without-room` section.
	 *
	 * @return void
	 */
	public function testLessonsWithoutARoomAreCountedTheSame(): void {
		$sessions = [
			['id' => 's-1', 'startsAt' => '2026-04-20T09:00:00+02:00', 'endsAt' => '2026-04-20T10:00:00+02:00', 'roomId' => 'r-a'],
			['id' => 's-2', 'startsAt' => '2026-04-21T09:00:00+02:00', 'endsAt' => '2026-04-21T10:00:00+02:00'],
			['id' => 's-3', 'startsAt' => '2026-04-22T09:00:00+02:00', 'endsAt' => '2026-04-22T10:00:00+02:00', 'roomId' => null],
		];

		$old = $this->service(sessions: $sessions)->forPeriod(from: '2026-04-20', to: '2026-04-27');
		$this->assertSame(2, $old['unassigned']['count']);
		$this->assertSame(2, $this->templateCount(key: 'lessons-without-room', sessions: $sessions));
	}//end testLessonsWithoutARoomAreCountedTheSame()

	/**
	 * The hours in use per room id that the old service reports for the fixture week.
	 *
	 * @param list<array<string,mixed>> $sessions The lessons.
	 *
	 * @return array<string,float>
	 */
	private function oldHoursPerRoom(array $sessions): array {
		$report = $this->service(sessions: $sessions)->forPeriod(from: '2026-04-20', to: '2026-04-27');
		$hours  = [];
		foreach ($report['rooms'] as $room) {
			if ($room['hoursInUse'] > 0) {
				$hours[$room['roomId']] = $room['hoursInUse'];
			}
		}

		return $hours;
	}//end oldHoursPerRoom()

	/**
	 * The hours in use per room id that the template's `use-per-room` section gives.
	 *
	 * Stand-in for the engine: group by the section's `groupBy`, add the
	 * `durationMinutes` the way the section's `SUM(durationMinutes) / 60`
	 * expression does, rounded to its declared decimals. OpenRegister writes
	 * `durationMinutes` on save; here it is derived from the two timestamps.
	 *
	 * @param list<array<string,mixed>> $sessions The lessons.
	 *
	 * @return array<string,float>
	 */
	private function templateHoursPerRoom(array $sessions): array {
		$section = $this->section(key: 'use-per-room');
		$hours   = array_values(array_filter($section['metrics'], static fn (array $metric): bool => ($metric['as'] ?? '') === 'hoursInUse'));
		$this->assertSame('SUM(durationMinutes) / 60', $hours[0]['expression']);

		$minutes = [];
		foreach ($sessions as $session) {
			if ($this->passesFixedFilters(session: $session) === false) {
				continue;
			}

			$key = (string) ($session[$section['groupBy']] ?? '');
			$minutes[$key] = ($minutes[$key] ?? 0) + $this->durationMinutes(session: $session);
		}

		return array_map(static fn (int $sum): float => round(($sum / 60), (int) $hours[0]['decimals']), $minutes);
	}//end templateHoursPerRoom()

	/**
	 * The count a template `total` section gives: the sessions that pass its own filters and the template's.
	 *
	 * Stand-in for the engine's `isnull` filter: `true` keeps a session whose
	 * field is absent or null.
	 *
	 * @param string                    $key      The section key.
	 * @param list<array<string,mixed>> $sessions The lessons.
	 *
	 * @return int
	 */
	private function templateCount(string $key, array $sessions): int {
		$section = $this->section(key: $key);
		$this->assertSame('total', $section['type']);
		$this->assertSame('count', $section['metric']);

		$count = 0;
		foreach ($sessions as $session) {
			if ($this->passesFixedFilters(session: $session) === false) {
				continue;
			}

			foreach ($section['filters'] as $field => $filter) {
				$isNull = (($session[$field] ?? null) === null);
				if ($isNull !== (bool) $filter['isnull']) {
					continue 2;
				}
			}

			$count++;
		}

		return $count;
	}//end templateCount()

	/**
	 * Whether a session passes the template's data-source filters that take no parameter.
	 *
	 * Stand-in for the engine's filter: a scalar is an equality and `ne` a
	 * difference; a `$param` marker is left out because the fixture binds none.
	 *
	 * @param array<string,mixed> $session The lesson.
	 *
	 * @return bool
	 */
	private function passesFixedFilters(array $session): bool {
		$fragment = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/31-room-use-template.json'), true);
		foreach ($fragment['components']['objects'][0]['dataSource']['filters'] as $field => $filter) {
			if (is_array($filter) === true && array_key_exists('$param', $filter) === true) {
				continue;
			}

			$value = ($session[$field] ?? null);
			if (is_array($filter) === true && array_key_exists('ne', $filter) === true) {
				if ($value === $filter['ne']) {
					return false;
				}

				continue;
			}

			if ($value !== $filter) {
				return false;
			}
		}//end foreach

		return true;
	}//end passesFixedFilters()

	/**
	 * A section of the shipped template.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string,mixed>
	 */
	private function section(string $key): array {
		$fragment = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/31-room-use-template.json'), true);
		foreach ($fragment['components']['objects'][0]['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		$this->fail('No section ' . $key);
	}//end section()

	/**
	 * The minutes between a session's two timestamps.
	 *
	 * @param array<string,mixed> $session The lesson.
	 *
	 * @return int
	 */
	private function durationMinutes(array $session): int {
		$start = new DateTimeImmutable((string) $session['startsAt']);
		$end   = new DateTimeImmutable((string) $session['endsAt']);

		return (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
	}//end durationMinutes()

	/**
	 * The old service over the fixture rooms and the given lessons, default opening hours.
	 *
	 * @param list<array<string,mixed>> $sessions The lessons.
	 *
	 * @return RoomUtilisationService
	 */
	private function service(array $sessions): RoomUtilisationService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				$schema = $config['filters']['schema'];
				if ($schema === 'room') {
					return OrEntityFactory::makeMany(self::ROOMS, 'room');
				}

				return [];
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');

		$source = $this->createMock(TimetableSource::class);
		$source->method('name')->willReturn('fake');
		$source->method('sessionsForCohorts')->willReturn($sessions);
		$resolver = $this->createMock(TimetableSourceResolver::class);
		$resolver->method('current')->willReturn($source);

		return new RoomUtilisationService($objects, $resolver, new OpeningHoursSettings($config));
	}//end service()
}//end class
