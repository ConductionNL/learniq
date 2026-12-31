<?php
/**
 * Unit tests for BackfillGradeEntryLearnerRef's failure path: a save OpenRegister refuses is
 * logged by row and counted as failed, and the walk goes on.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use OCA\Learniq\Repair\BackfillGradeEntryLearnerRef;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

#[CoversClass(\OCA\Learniq\Repair\BackfillGradeEntryLearnerRef::class)]
#[UsesClass(\OCA\Learniq\Service\LearnerRefResolver::class)]
#[UsesClass(\OCA\Learniq\Repair\Support\MissingLearnerRef::class)]
#[UsesClass(\OCA\Learniq\Repair\Support\RepairRowWalk::class)]
#[UsesClass(\OCA\Learniq\Repair\Support\RepairTally::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Repair\Support\RepairRowSave::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Support\ResultArrays::class)]
class BackfillGradeEntryLearnerRefFailuresTest extends TestCase {

	/**
	 * The step over a register-faithful store whose saves of the given uuid fail.
	 *
	 * @param RegisterFaithfulStore $store   The store.
	 * @param array<int, string>    $failing Uuids whose save throws.
	 * @param LoggerInterface       $logger  The logger.
	 *
	 * @return BackfillGradeEntryLearnerRef
	 */
	private function step(RegisterFaithfulStore $store, array $failing, LoggerInterface $logger): BackfillGradeEntryLearnerRef {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $store->findAll($config, $_rbac, $_multitenancy)
		);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use ($store, $failing) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if (in_array($uuid, $failing, true) === true) {
					throw new \RuntimeException('save refused');
				}

				return $store->save((string)$schema, $object, $uuid);
			}
		);

		return new BackfillGradeEntryLearnerRef(
			objectService: $objectService,
			learnerRefs: new LearnerRefResolver(objectService: $objectService),
			logger: $logger,
		);
	}//end step()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		self::assertSame(
			'Stamp the learner profile on existing grades so the portal can show them',
			$this->step(store: new RegisterFaithfulStore(), failing: [], logger: $this->createMock(LoggerInterface::class))->getName()
		);
	}//end testName()

	/**
	 * A refused save is logged with its row and counted as failed; the next row is still stamped.
	 *
	 * @return void
	 */
	public function testARefusedSaveIsLoggedAndCountedAsFailed(): void {
		$store = new RegisterFaithfulStore();
		$store->rows['learner-profile'] = [['id' => 'lp-1', 'ncUserId' => 'pupil-1']];
		$store->rows['grade-entry'] = [
			['id' => 'ge-1', 'learnerId' => 'pupil-1'],
			['id' => 'ge-2', 'learnerId' => 'pupil-1'],
		];

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('warning')
			->with('[BackfillGradeEntryLearnerRef] Could not stamp grade {id}: {msg}', ['id' => 'ge-1', 'msg' => 'save refused']);

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())
			->method('info')
			->with('BackfillGradeEntryLearnerRef: 1 stamped, 0 without a learner profile, 1 failed, of 2 scanned.');

		$this->step(store: $store, failing: ['ge-1'], logger: $logger)->run($output);

		self::assertSame(['ge-2'], array_column($store->saves, 'uuid'));
		self::assertSame('lp-1', $store->saves[0]['object']['learnerRef']);
	}//end testARefusedSaveIsLoggedAndCountedAsFailed()
}//end class
