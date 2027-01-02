<?php

/**
 * Tests for SchoolActivityPlanning.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\SchoolActivity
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
 * @spec openspec/specs/school-activities/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\SchoolActivity;

use OCA\Learniq\Service\SchoolActivity\ActivityDraft;
use OCA\Learniq\Service\SchoolActivity\ActivityPlaces;
use OCA\Learniq\Service\SchoolActivity\ActivityRecords;
use OCA\Learniq\Service\SchoolActivity\SchoolActivityPlanning;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for SchoolActivityPlanning over a register-like ObjectService double.
 */
class SchoolActivityPlanningTest extends TestCase {

	/**
	 * Rows per schema slug of the portaliq register.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Every saveObject: [schema, object, uuid, rbac].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: ?string, 3: bool}>
	 */
	private array $saves = [];

	/**
	 * When set, every save throws.
	 *
	 * @var bool
	 */
	private bool $failSaves = false;

	/**
	 * When set, reading the sign-ups throws.
	 *
	 * @var bool
	 */
	private bool $failSignupReads = false;

	/**
	 * The open chess club: capacity 20, 8 children per supervisor, 2 supervisors,
	 * 16 children confirmed and 2 waiting.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$signups = [];
		for ($i = 1; $i <= 16; $i++) {
			$signups[] = self::signup(id: 's-' . $i, childRef: 'kind-' . $i, status: 'confirmed', signedUpAt: '2026-09-01T08:00:00Z');
		}

		$signups[] = self::signup(id: 's-later', childRef: 'kind-18', status: 'waitlisted', signedUpAt: '2026-09-03T08:00:00Z');
		$signups[] = self::signup(id: 's-first', childRef: 'kind-17', status: 'waitlisted', signedUpAt: '2026-09-02T08:00:00Z');
		$this->rows = [
			ActivityRecords::OFFER => [
				[
					'id' => 'act-1',
					'title' => 'Schaakclub',
					'status' => 'open',
					'capacity' => 20,
					'childrenPerSupervisor' => 8,
					'supervisorRefs' => ['juf-a', 'meester-b'],
				],
			],
			ActivityRecords::SIGNUP => $signups,
		];
	}//end setUp()

	/**
	 * One sign-up for the chess club.
	 *
	 * @param string $id         The sign-up id.
	 * @param string $childRef   The child.
	 * @param string $status     confirmed or waitlisted.
	 * @param string $signedUpAt When the guardian signed up.
	 *
	 * @return array<string, string>
	 */
	private static function signup(string $id, string $childRef, string $status, string $signedUpAt): array {
		return ['id' => $id, 'activityRef' => 'act-1', 'childRef' => $childRef, 'status' => $status, 'signedUpAt' => $signedUpAt];
	}//end signup()

	/**
	 * The service with a register-like ObjectService double.
	 *
	 * @return SchoolActivityPlanning
	 */
	private function planning(): SchoolActivityPlanning {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$filters = ($config['filters'] ?? []);
				if (($filters['register'] ?? null) !== ActivityRecords::REGISTER) {
					return [];
				}

				$schema = (string)$filters['schema'];
				if ($schema === ActivityRecords::SIGNUP && $this->failSignupReads === true) {
					throw new RuntimeException('signups unreadable');
				}

				return array_map(
					static fn (array $row): ObjectEntity => OrEntityFactory::make($row, $schema, ActivityRecords::REGISTER),
					($this->rows[$schema] ?? [])
				);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true): ObjectEntity {
				if ($this->failSaves === true) {
					throw new RuntimeException('database gone');
				}

				$schema = (string)$options->target->schema;
				$uuid   = $options->uuid;
				$this->saves[] = [$schema, $object, $uuid, $_rbac];
				$object['id'] = ($uuid ?? ('new-' . count($this->saves)));
				foreach (($this->rows[$schema] ?? []) as $index => $row) {
					if ($row['id'] === $object['id']) {
						$this->rows[$schema][$index] = $object;
						return OrEntityFactory::make($object, $schema, ActivityRecords::REGISTER);
					}
				}

				$this->rows[$schema][] = $object;
				return OrEntityFactory::make($object, $schema, ActivityRecords::REGISTER);
			}
		);

		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getTime')->willReturn(1789000000);

		return new SchoolActivityPlanning(
			records: new ActivityRecords(objectService: $objects, logger: $this->createMock(type: LoggerInterface::class)),
			places: new ActivityPlaces(),
			drafts: new ActivityDraft(),
			time: $time
		);
	}//end planning()

	/**
	 * The signups of the chess club by id.
	 *
	 * @return array<string, string> Status per sign-up id.
	 */
	private function statuses(): array {
		$statuses = [];
		foreach ($this->rows[ActivityRecords::SIGNUP] as $row) {
			$statuses[(string)$row['id']] = (string)$row['status'];
		}

		return $statuses;
	}//end statuses()

	/**
	 * A new activity is saved in portaliq's register as a draft with its author.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-a-teacher-creates-the-chess-club
	 */
	public function testCreateSavesADraft(): void {
		$saved = $this->planning()->create(
			params: ['title' => 'Knutselen', 'kind' => 'club', 'target' => ['schoolRef' => 'school-1'], 'termStart' => '2026-09-07', 'capacity' => 15],
			authorRef: 'juf-a'
		);

		self::assertSame(expected: 'draft', actual: $saved['status']);
		self::assertSame(expected: 'juf-a', actual: $saved['authorRef']);
		self::assertSame(expected: ActivityRecords::OFFER, actual: $this->saves[0][0]);
		self::assertNull(actual: $this->saves[0][2]);
		self::assertFalse(condition: $this->saves[0][3]);
	}//end testCreateSavesADraft()

	/**
	 * A draft without a capacity is refused and nothing is saved.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-an-activity-without-a-capacity-is-refused
	 */
	public function testAnInvalidDraftSavesNothing(): void {
		$answer = $this->planning()->create(
			params: ['title' => 'Knutselen', 'kind' => 'club', 'target' => ['schoolRef' => 'school-1'], 'termStart' => '2026-09-07', 'capacity' => 0],
			authorRef: 'juf-a'
		);

		self::assertSame(expected: ['error' => 'invalid_activity'], actual: $answer);
		self::assertSame(expected: [], actual: $this->saves);
	}//end testAnInvalidDraftSavesNothing()

	/**
	 * Closing writes status closed over the activity and keeps the rest of it.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-the-chess-club-closes
	 */
	public function testCloseWritesClosed(): void {
		$saved = $this->planning()->close(activityId: 'act-1');

		self::assertSame(expected: 'closed', actual: $saved['status']);
		self::assertSame(expected: 'act-1', actual: $this->saves[0][2]);
		self::assertSame(expected: 'Schaakclub', actual: $this->rows[ActivityRecords::OFFER][0]['title']);
		self::assertSame(expected: ['error' => 'not_found'], actual: $this->planning()->close(activityId: 'nope'));
	}//end testCloseWritesClosed()

	/**
	 * A failed write is reported as unavailable.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 *
	 * @return void
	 */
	public function testAFailedWriteIsUnavailable(): void {
		$this->failSaves = true;

		self::assertSame(expected: ['error' => 'unavailable'], actual: $this->planning()->close(activityId: 'act-1'));
		self::assertSame(expected: ['error' => 'unavailable'], actual: $this->planning()->setSupervisors(activityId: 'act-1', supervisorRefs: ['juf-a']));
	}//end testAFailedWriteIsUnavailable()

	/**
	 * A third supervisor confirms both waiting children, the first signed up first.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-a-third-supervisor-confirms-the-first-child-waiting
	 */
	public function testAThirdSupervisorConfirmsTheChildrenWhoWaitedLongest(): void {
		$answer = $this->planning()->setSupervisors(activityId: 'act-1', supervisorRefs: ['juf-a', 'meester-b', 'juf-c', 'juf-c', '']);

		self::assertSame(expected: 2, actual: $answer['promoted']);
		self::assertSame(expected: ['juf-a', 'meester-b', 'juf-c'], actual: $answer['activity']['supervisorRefs']);
		self::assertSame(expected: 's-first', actual: $this->saves[1][2]);
		self::assertSame(expected: 's-later', actual: $this->saves[2][2]);
		self::assertSame(expected: 'confirmed', actual: $this->statuses()['s-first']);
		self::assertSame(expected: 'confirmed', actual: $this->statuses()['s-later']);
		self::assertSame(expected: gmdate('c', 1789000000), actual: $this->saves[1][1]['confirmedAt']);
	}//end testAThirdSupervisorConfirmsTheChildrenWhoWaitedLongest()

	/**
	 * One free place confirms only the child who waited longest.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 *
	 * @return void
	 */
	public function testOneFreePlaceGoesToTheFirstWaiting(): void {
		$this->rows[ActivityRecords::OFFER][0]['capacity'] = 17;
		$answer = $this->planning()->setSupervisors(activityId: 'act-1', supervisorRefs: ['juf-a', 'meester-b', 'juf-c']);

		self::assertSame(expected: 1, actual: $answer['promoted']);
		self::assertSame(expected: 'confirmed', actual: $this->statuses()['s-first']);
		self::assertSame(expected: 'waitlisted', actual: $this->statuses()['s-later']);
	}//end testOneFreePlaceGoesToTheFirstWaiting()

	/**
	 * One supervisor less keeps every place and promotes nobody.
	 *
	 * @spec openspec/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-one-supervisor-less-keeps-every-place
	 */
	public function testOneSupervisorLessKeepsEveryPlace(): void {
		$answer = $this->planning()->setSupervisors(activityId: 'act-1', supervisorRefs: ['juf-a']);

		self::assertSame(expected: 0, actual: $answer['promoted']);
		self::assertCount(expectedCount: 1, haystack: $this->saves);
		self::assertCount(expectedCount: 16, haystack: array_filter($this->statuses(), static fn (string $status): bool => $status === 'confirmed'));
		self::assertSame(expected: ['error' => 'not_found'], actual: $this->planning()->setSupervisors(activityId: 'nope', supervisorRefs: []));
	}//end testOneSupervisorLessKeepsEveryPlace()

	/**
	 * When the sign-ups cannot be read, the new supervisors are saved and
	 * nobody is promoted.
	 *
	 * @return void
	 */
	public function testUnreadableSignupsPromoteNobody(): void {
		$this->failSignupReads = true;

		$answer = $this->planning()->setSupervisors(activityId: 'act-1', supervisorRefs: ['juf-a', 'meester-b', 'juf-c']);

		self::assertSame(expected: 0, actual: $answer['promoted']);
		self::assertSame(expected: ['juf-a', 'meester-b', 'juf-c'], actual: $answer['activity']['supervisorRefs']);
		self::assertCount(expectedCount: 1, haystack: $this->saves);
	}//end testUnreadableSignupsPromoteNobody()
}//end class
