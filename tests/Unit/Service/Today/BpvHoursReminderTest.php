<?php

/**
 * Tests for BpvHoursReminder.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\BpvHoursReminder;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * "Herinneren" marks only her waiting placements at the company, at most once a day.
 */
class BpvHoursReminderTest extends TestCase {

	private const NOW = '2026-10-05T09:00:00+02:00';

	/**
	 * The saves, as [uuid, hoursReminder].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $saves = [];

	/**
	 * The reminder over these placements and submitted weeks.
	 *
	 * @param array<int, array<string, mixed>> $placements The placements her read answers.
	 * @param array<int, string>               $waiting    The placements with a submitted week.
	 * @param bool                             $fails      Whether OpenRegister fails.
	 *
	 * @return BpvHoursReminder
	 */
	private function reminder(array $placements, array $waiting, bool $fails=false): BpvHoursReminder {
		$this->saves = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($placements, $waiting, $fails): array {
				if ($fails === true) {
					throw new RuntimeException('database gone');
				}

				$filters = $config['filters'];
				if ($filters['schema'] === 'bpv-placement') {
					return $placements;
				}

				if (in_array($filters['bpvPlacementId'], $waiting, true) === false) {
					return [];
				}

				return [['id' => 'week-of-' . $filters['bpvPlacementId']]];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saves[] = [(string)$options->uuid, (string)($object['hoursReminder'] ?? '')];
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		return new BpvHoursReminder(objectService: $objects, logger: new NullLogger());
	}//end reminder()

	/**
	 * The school coach Ruud.
	 *
	 * @return IUser
	 */
	private function ruud(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('mbo-bpv-ruud');
		return $user;
	}//end ruud()

	/**
	 * A placement Ruud coaches.
	 *
	 * @param string               $id      Its uuid.
	 * @param string               $company The company.
	 * @param array<string, mixed> $extra   More fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function placement(string $id, string $company='Van Dijk Machinebouw', array $extra=[]): array {
		return array_merge(
			[
				'id' => $id,
				'schoolCoachId' => 'mbo-bpv-ruud',
				'practicalTrainerId' => 'trainer-ilse',
				'trainingCompanyName' => $company,
				'@self' => ['id' => $id],
			],
			$extra
		);
	}//end placement()

	/**
	 * Only her placements at that company with hours waiting are reminded.
	 *
	 * @return void
	 */
	public function testOnlyHerWaitingPlacementsAtTheCompanyAreReminded(): void {
		$reminder = $this->reminder(
			placements: [
				self::placement(id: 'p-milan'),
				self::placement(id: 'p-aylin'),
				self::placement(id: 'p-elsewhere', company: 'Bakkerij De Korenaar'),
				self::placement(id: 'p-not-hers', extra: ['schoolCoachId' => 'another-coach']),
			],
			waiting: ['p-milan', 'p-elsewhere', 'p-not-hers']
		);

		$result = $reminder->remind(user: $this->ruud(), company: ' Van Dijk Machinebouw ', now: new DateTimeImmutable(self::NOW));

		self::assertSame(expected: ['status' => 200, 'reminded' => 1, 'skipped' => 0], actual: $result);
		self::assertSame(expected: [['p-milan', BpvHoursReminder::SENT]], actual: $this->saves);
	}//end testOnlyHerWaitingPlacementsAtTheCompanyAreReminded()

	/**
	 * A placement reminded before is set back first, so the trainer's rule sees the change again.
	 *
	 * @return void
	 */
	public function testASecondReminderChangesTheFieldAgain(): void {
		$reminder = $this->reminder(
			placements: [self::placement(id: 'p-milan', extra: ['hoursReminder' => 'sent', 'hoursReminderAt' => '2026-10-01T09:00:00+02:00'])],
			waiting: ['p-milan']
		);

		$result = $reminder->remind(user: $this->ruud(), company: 'Van Dijk Machinebouw', now: new DateTimeImmutable(self::NOW));

		self::assertSame(expected: 1, actual: $result['reminded']);
		self::assertSame(expected: [['p-milan', ''], ['p-milan', BpvHoursReminder::SENT]], actual: $this->saves);
	}//end testASecondReminderChangesTheFieldAgain()

	/**
	 * A placement reminded less than a day ago is left alone.
	 *
	 * @return void
	 */
	public function testAtMostOneReminderADay(): void {
		$reminder = $this->reminder(
			placements: [self::placement(id: 'p-milan', extra: ['hoursReminder' => 'sent', 'hoursReminderAt' => '2026-10-04T18:00:00+02:00'])],
			waiting: ['p-milan']
		);

		$result = $reminder->remind(user: $this->ruud(), company: 'Van Dijk Machinebouw', now: new DateTimeImmutable(self::NOW));

		self::assertSame(expected: ['status' => 200, 'reminded' => 0, 'skipped' => 1], actual: $result);
		self::assertSame(expected: [], actual: $this->saves);
	}//end testAtMostOneReminderADay()

	/**
	 * A company where none of her students has hours waiting answers 404; a failing read answers 503.
	 *
	 * @return void
	 */
	public function testNothingWaitingIs404AndAFailureIs503(): void {
		$none = $this->reminder(placements: [self::placement(id: 'p-milan')], waiting: [])
			->remind(user: $this->ruud(), company: 'Van Dijk Machinebouw');
		$failed = $this->reminder(placements: [], waiting: [], fails: true)
			->remind(user: $this->ruud(), company: 'Van Dijk Machinebouw');

		self::assertSame(expected: 404, actual: $none['status']);
		self::assertSame(expected: 503, actual: $failed['status']);
	}//end testNothingWaitingIs404AndAFailureIs503()

	/**
	 * A blank company answers 404 without reading; placements OpenRegister answers as entities are read too.
	 *
	 * @return void
	 */
	public function testABlankCompanyIs404AndEntityPlacementsAreRead(): void {
		$blank = $this->reminder(placements: [], waiting: [], fails: true)->remind(user: $this->ruud(), company: '  ');
		$entity = $this->reminder(
			placements: [\OCA\Learniq\Tests\Support\OrEntityFactory::make(self::placement(id: 'p-milan'), 'bpv-placement')],
			waiting: ['p-milan']
		)->remind(user: $this->ruud(), company: 'Van Dijk Machinebouw', now: new DateTimeImmutable(self::NOW));

		self::assertSame(expected: ['status' => 404, 'reminded' => 0, 'skipped' => 0], actual: $blank);
		self::assertSame(expected: ['status' => 200, 'reminded' => 1, 'skipped' => 0], actual: $entity);
		self::assertSame(expected: [['p-milan', BpvHoursReminder::SENT]], actual: $this->saves);
	}//end testABlankCompanyIs404AndEntityPlacementsAreRead()
}//end class
