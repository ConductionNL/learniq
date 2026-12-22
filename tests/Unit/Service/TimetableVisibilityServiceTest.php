<?php

/**
 * Tests for TimetableVisibilityService.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-user-opens-another-timetable-the-school-allows
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Tests\Support\OrFilterMatch;
use OCA\Learniq\Service\TimetableDirectory;
use OCA\Learniq\Service\TimetableVisibilityService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Timetabling\Source\LocalSessionTimetableSource;
use OCA\Learniq\Timetabling\Source\PlanninqTimetableSource;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Each policy value for each role.
 */
class TimetableVisibilityServiceTest extends TestCase {

	/**
	 * The stored objects per schema.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private array $store = [];

	/**
	 * Groups per user.
	 *
	 * @var array<string,array<int,string>>
	 */
	private array $groups = ['jan' => ['instructors'], 'lead' => ['team-leads']];

	/**
	 * The directory the last service() call built.
	 *
	 * @var TimetableDirectory|null
	 */
	private ?TimetableDirectory $directory = null;

	/**
	 * Admin user ids.
	 *
	 * @var array<int,string>
	 */
	private array $admins = [];

	/**
	 * Display names of the users the user manager knows.
	 *
	 * @var array<string,string>
	 */
	private array $displayNames = [];

	/**
	 * The service over the store.
	 *
	 * @return TimetableVisibilityService
	 */
	private function service(): TimetableVisibilityService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$filters = $config['filters'];
				$schema = $filters['schema'];
				unset($filters['register'], $filters['schema']);
				$rows = array_filter(
					($this->store[$schema] ?? []),
					static function (array $row) use ($filters): bool {
						foreach ($filters as $key => $value) {
							if (OrFilterMatch::matches(row: $row, key: $key, value: $value) === false) {
								return false;
							}
						}

						return true;
					}
				);
				return OrEntityFactory::makeMany(array_values($rows), $schema);
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('auto');
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(false);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (string $u): bool => in_array($u, $this->admins, true));
		$groups->method('isInGroup')->willReturnCallback(fn (string $u, string $g): bool => in_array($g, ($this->groups[$u] ?? []), true));

		$sources = new TimetableSourceResolver($config, new LocalSessionTimetableSource($objects), new PlanninqTimetableSource($appManager, $this->createMock(IEventDispatcher::class)));
		$this->directory = new TimetableDirectory($objects, $sources);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				if (isset($this->displayNames[$uid]) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getDisplayName')->willReturn($this->displayNames[$uid]);
				return $user;
			}
		);

		return new TimetableVisibilityService($this->directory, $groups, $users);
	}//end service()

	/**
	 * Learner m.yilmaz in 4 havo A (taught by jan in room r-1); 5 vwo B taught by piet in r-2.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$soon = gmdate(DATE_ATOM, (time() + 86400));
		$later = gmdate(DATE_ATOM, (time() + 90000));
		$this->store = [
			'cohort' => [
				['id' => 'c-4a', 'name' => '4 havo A', 'learnerIds' => ['m.yilmaz'], 'teacherIds' => ['jan']],
				['id' => 'c-5b', 'name' => '5 vwo B', 'learnerIds' => ['other'], 'teacherIds' => ['piet']],
			],
			'room' => [
				['id' => 'r-1', 'name' => 'Lokaal 1', 'code' => 'L1'],
				['id' => 'r-2', 'name' => 'Lokaal 2', 'code' => 'L2'],
			],
			'session' => [
				['id' => 's-1', 'cohortId' => 'c-4a', 'title' => 'Wiskunde B', 'startsAt' => $soon, 'endsAt' => $later, 'roomId' => 'r-1'],
				['id' => 's-2', 'cohortId' => 'c-5b', 'title' => 'Engels', 'startsAt' => $soon, 'endsAt' => $later, 'roomId' => 'r-2'],
			],
		];
	}//end setUp()

	/**
	 * Under the defaults a learner opens their own group only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#scenario-a-learner-cannot-open-another-group
	 */
	public function testLearnerOwnGroupsOnly(): void {
		$service = $this->service();

		self::assertTrue($service->mayOpen(uid: 'm.yilmaz', kind: 'cohort', id: 'c-4a'));
		self::assertFalse($service->mayOpen(uid: 'm.yilmaz', kind: 'cohort', id: 'c-5b'));
		self::assertSame(['c-4a'], array_column($service->options(uid: 'm.yilmaz', kind: 'cohort'), 'id'));
	}//end testLearnerOwnGroupsOnly()

	/**
	 * Related means the teachers and rooms of the learner's own lessons.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#scenario-a-learner-looks-up-their-maths-teacher
	 */
	public function testLearnerRelatedTeachersAndRooms(): void {
		$service = $this->service();

		self::assertTrue($service->mayOpen(uid: 'm.yilmaz', kind: 'teacher', id: 'jan'));
		self::assertFalse($service->mayOpen(uid: 'm.yilmaz', kind: 'teacher', id: 'piet'));
		self::assertTrue($service->mayOpen(uid: 'm.yilmaz', kind: 'room', id: 'r-1'));
		self::assertFalse($service->mayOpen(uid: 'm.yilmaz', kind: 'room', id: 'r-2'));

		$lessons = $this->directory->lessonsOf(kind: 'teacher', id: 'jan', from: gmdate(DATE_ATOM, time()), to: gmdate(DATE_ATOM, (time() + (7 * 86400))));
		self::assertSame(['s-1'], array_column($lessons['sessions'], 'id'));
	}//end testLearnerRelatedTeachersAndRooms()

	/**
	 * A school that lets learners see all rooms and no teachers.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#scenario-a-school-lets-learners-see-every-room
	 */
	public function testSchoolPolicyOverridesTheDefaults(): void {
		$this->store['timetable-visibility-policy'] = [['id' => 'p-1', 'learnerSeesRooms' => 'all', 'learnerSeesTeachers' => 'none', 'instructorSeesGroups' => 'own']];
		$service = $this->service();

		self::assertSame(['r-1', 'r-2'], array_column($service->options(uid: 'm.yilmaz', kind: 'room'), 'id'));
		self::assertFalse($service->mayOpen(uid: 'm.yilmaz', kind: 'teacher', id: 'jan'));
		// A teacher limited to their own groups.
		self::assertTrue($service->mayOpen(uid: 'jan', kind: 'cohort', id: 'c-4a'));
		self::assertFalse($service->mayOpen(uid: 'jan', kind: 'cohort', id: 'c-5b'));
	}//end testSchoolPolicyOverridesTheDefaults()

	/**
	 * Teachers see all by default; team leads always see all; an unknown kind is refused.
	 *
	 * @return void
	 */
	public function testInstructorAndStaffDefaults(): void {
		$service = $this->service();

		self::assertTrue($service->mayOpen(uid: 'jan', kind: 'cohort', id: 'c-5b'));
		self::assertTrue($service->mayOpen(uid: 'jan', kind: 'teacher', id: 'piet'));
		self::assertSame('all', $service->scope(uid: 'lead', kind: 'teacher'));
		self::assertFalse($service->mayOpen(uid: 'lead', kind: 'building', id: 'x'));

		$room = $this->directory->lessonsOf(kind: 'room', id: 'r-2', from: gmdate(DATE_ATOM, time()), to: gmdate(DATE_ATOM, (time() + (7 * 86400))));
		self::assertSame(['s-2'], array_column($room['sessions'], 'id'));
	}//end testInstructorAndStaffDefaults()
	/**
	 * Every scope answers its own id list: all, none, own groups, own teacher,
	 * related teachers and related rooms.
	 *
	 * @return void
	 */
	public function testAllowedIdsForEveryScope(): void {
		$this->groups['nina'] = ['instructors'];
		$this->store['cohort'][] = ['id' => 'c-6c', 'name' => '6 vwo C', 'learnerIds' => ['m.yilmaz'], 'teacherIds' => ['jan', 'anna']];
		$this->store['cohort'][] = ['name' => 'Zonder id', 'learnerIds' => ['m.yilmaz'], 'teacherIds' => ['zed']];
		$this->store['enrolment'] = [
			['id' => 'e-1', 'learnerId' => 'k.devries', 'cohortId' => 'c-5b'],
			['id' => 'e-2', 'learnerId' => 'k.devries', 'cohortId' => ''],
		];
		$this->store['session'][] = ['id' => 's-3', 'cohortId' => 'c-4a', 'title' => 'Biologie', 'startsAt' => gmdate(DATE_ATOM, (time() + 86400)), 'endsAt' => gmdate(DATE_ATOM, (time() + 90000)), 'roomId' => 'r-9'];
		$service = $this->service();

		self::assertNull($service->allowedIds(uid: 'lead', kind: 'cohort'));
		self::assertNull($service->allowedIds(uid: 'jan', kind: 'teacher'));
		self::assertSame(['c-4a', 'c-6c'], $service->allowedIds(uid: 'm.yilmaz', kind: 'cohort'));
		self::assertSame(['c-5b'], $service->allowedIds(uid: 'k.devries', kind: 'cohort'));
		self::assertSame([], $service->allowedIds(uid: 'nobody', kind: 'cohort'));
		self::assertSame(['jan', 'anna'], $service->allowedIds(uid: 'm.yilmaz', kind: 'teacher'));
		self::assertSame(['r-1', 'r-9'], $service->allowedIds(uid: 'm.yilmaz', kind: 'room'));
		self::assertSame([], $service->allowedIds(uid: 'nobody', kind: 'room'));

		$this->store['timetable-visibility-policy'] = [['id' => 'p-1', 'learnerSeesTeachers' => 'none', 'instructorSeesGroups' => 'own', 'instructorSeesTeachers' => 'own']];
		$service = $this->service();

		self::assertSame([], $service->allowedIds(uid: 'm.yilmaz', kind: 'teacher'));
		self::assertSame(['c-4a', 'c-6c'], $service->allowedIds(uid: 'jan', kind: 'cohort'));
		self::assertSame(['jan'], $service->allowedIds(uid: 'jan', kind: 'teacher'));
		self::assertSame(['nina'], $service->allowedIds(uid: 'nina', kind: 'teacher'));
		self::assertSame([], $service->allowedIds(uid: 'nina', kind: 'cohort'));
	}//end testAllowedIdsForEveryScope()

	/**
	 * Options list only allowed ids, sorted by label; a teacher outside every
	 * cohort keeps a row under their own name, a room without a row does not.
	 *
	 * @return void
	 */
	public function testOptionsFollowTheAllowedIds(): void {
		$this->groups['nina'] = ['instructors'];
		$this->store['session'][] = ['id' => 's-3', 'cohortId' => 'c-4a', 'title' => 'Biologie', 'startsAt' => gmdate(DATE_ATOM, (time() + 86400)), 'endsAt' => gmdate(DATE_ATOM, (time() + 90000)), 'roomId' => 'r-9'];
		$this->store['room'] = [
			['id' => 'r-2', 'name' => 'Aula', 'code' => 'AU'],
			['id' => 'r-1', 'name' => 'Lokaal 1', 'code' => 'L1'],
		];
		$service = $this->service();

		self::assertSame(
			[['id' => 'r-2', 'label' => 'Aula'], ['id' => 'r-1', 'label' => 'Lokaal 1']],
			$service->options(uid: 'lead', kind: 'room')
		);
		self::assertSame([['id' => 'r-1', 'label' => 'Lokaal 1']], $service->options(uid: 'm.yilmaz', kind: 'room'));
		self::assertSame(
			[['id' => 'jan', 'label' => 'jan'], ['id' => 'piet', 'label' => 'piet']],
			$service->options(uid: 'lead', kind: 'teacher')
		);
		self::assertSame([['id' => 'jan', 'label' => 'jan']], $service->options(uid: 'm.yilmaz', kind: 'teacher'));

		$this->store['timetable-visibility-policy'] = [['id' => 'p-1', 'instructorSeesTeachers' => 'own']];
		$service = $this->service();

		self::assertSame([['id' => 'nina', 'label' => 'nina']], $service->options(uid: 'nina', kind: 'teacher'));
		self::assertSame([['id' => 'jan', 'label' => 'jan']], $service->options(uid: 'jan', kind: 'teacher'));
	}//end testOptionsFollowTheAllowedIds()

	/**
	 * The policy id is the stored policy's id, or null under the defaults.
	 *
	 * @return void
	 */
	public function testThePolicyId(): void {
		self::assertNull($this->service()->policyId());

		$this->store['timetable-visibility-policy'] = [['id' => 'p-1', 'learnerSeesRooms' => 'all']];
		self::assertSame('p-1', $this->service()->policyId());
	}//end testThePolicyId()

	/**
	 * An admin sees everything; a known teacher is labelled with their display name.
	 *
	 * @return void
	 */
	public function testAdminsSeeAllAndTeachersCarryTheirDisplayName(): void {
		$this->admins = ['root'];
		$this->displayNames = ['jan' => 'Jan de Vries'];
		$service = $this->service();

		self::assertSame('all', $service->role(uid: 'root'));
		self::assertSame('all', $service->scope(uid: 'root', kind: 'room'));
		self::assertSame(
			[['id' => 'jan', 'label' => 'Jan de Vries'], ['id' => 'piet', 'label' => 'piet']],
			$service->options(uid: 'root', kind: 'teacher')
		);
	}//end testAdminsSeeAllAndTeachersCarryTheirDisplayName()
}//end class
