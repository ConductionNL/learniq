<?php

/**
 * Learniq ProgrammePublishGuard unit tests.
 *
 * Regression coverage for delegate-ooapi-to-opencatalogi tasks.md#task-4.1: the
 * OOAPI publication-contract spec sync does not alter Programme's existing
 * `publish` transition guard behavior — it only changes what downstream
 * consumers (opencatalogi/openconnector) are told to expect once a Programme
 * is published. This test asserts ProgrammePublishGuard::check() still
 * behaves exactly as before this change: a Programme may only publish once
 * it has an assigned, published CurriculumPlan with at least one required
 * course.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 * @spec openspec/changes/archive/2026-07-13-delegate-ooapi-to-opencatalogi/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Tests\Support\GuardVerdicts;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Lifecycle\ProgrammePublishGuard;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ProgrammePublishGuard::check() — the Programme `draft -> published` transition.
 */
class ProgrammePublishGuardTest extends TestCase {

	use GuardVerdicts;

	/**
	 * A Programme with a published CurriculumPlan carrying required courses
	 * is allowed to publish — unchanged by the OOAPI publication-contract
	 * spec sync.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-delegate-ooapi-to-opencatalogi/tasks.md#task-4.1
	 */
	public function testProgrammeWithPublishedPlanAndRequiredCoursesIsAllowedToPublish(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn(
			[
				[
					'id' => 'plan-1',
					'lifecycle' => 'published',
					'requiredCourseIds' => ['course-1', 'course-2'],
				],
			]
		);

		$guard = new ProgrammePublishGuard($objectService, $this->createMock(LoggerInterface::class));
		$object = ['id' => 'programme-1', 'curriculumPlanId' => 'plan-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		self::assertAllowed($guard->check($object, 'publish', ''));

	}//end testProgrammeWithPublishedPlanAndRequiredCoursesIsAllowedToPublish()

	/**
	 * ObjectService answers ObjectEntity rows: the guard reads the plan's
	 * required courses from one, instead of failing with a 500 (found live).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-delegate-ooapi-to-opencatalogi/tasks.md#task-4.1
	 */
	public function testAPlanReadAsAnObjectEntityIsAllowedToPublish(): void {
		$plan = new ObjectEntity();
		$plan->setUuid('plan-1');
		$plan->setObject(['id' => 'plan-1', 'lifecycle' => 'published', 'requiredCourseIds' => ['course-1']]);
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturn(value: [$plan]);

		$guard = new ProgrammePublishGuard(objectService: $objectService, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$object = ['id' => 'programme-1', 'curriculumPlanId' => 'plan-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		self::assertAllowed(verdict: $guard->check(object: $object, action: 'publish', userId: ''));
	}//end testAPlanReadAsAnObjectEntityIsAllowedToPublish()

	/**
	 * The plan is looked up by id among the published plans of the Programme's own tenant.
	 *
	 * @return void
	 */
	public function testThePlanIsLookedUpPublishedInTheProgrammesTenant(): void {
		$queries = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use (&$queries): array {
				$queries[] = $config;
				return [];
			}
		);

		$guard = new ProgrammePublishGuard($objectService, $this->createMock(LoggerInterface::class));
		$guard->check(['id' => 'programme-1', 'curriculumPlanId' => 'plan-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'], 'publish', '');
		$guard->check(['id' => 'programme-2', 'curriculumPlanId' => 'plan-2', 'lifecycle' => 'published'], 'publish', '');

		self::assertCount(2, $queries);
		self::assertSame(['plan-1'], $queries[0]['ids']);
		self::assertSame('published', $queries[0]['filters']['lifecycle']);
		self::assertSame('tenant-a', $queries[0]['filters']['tenant_id']);
		self::assertSame('curriculum-plan', $queries[0]['filters']['schema']);
		self::assertArrayNotHasKey('tenant_id', $queries[1]['filters']);
	}//end testThePlanIsLookedUpPublishedInTheProgrammesTenant()

	/**
	 * A Programme with no CurriculumPlan assigned is blocked from publishing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-delegate-ooapi-to-opencatalogi/tasks.md#task-4.1
	 */
	public function testProgrammeWithoutCurriculumPlanIsBlocked(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');

		$guard = new ProgrammePublishGuard($objectService, $this->createMock(LoggerInterface::class));
		$object = ['id' => 'programme-2', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		self::assertDenied($guard->check($object, 'publish', ''));

	}//end testProgrammeWithoutCurriculumPlanIsBlocked()

	/**
	 * A Programme whose CurriculumPlan is not (yet) published is blocked.
	 *
	 * @return void
	 */
	public function testProgrammeWithUnpublishedPlanIsBlocked(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$guard = new ProgrammePublishGuard($objectService, $this->createMock(LoggerInterface::class));
		$object = ['id' => 'programme-3', 'curriculumPlanId' => 'plan-3', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		self::assertDenied($guard->check($object, 'publish', ''));

	}//end testProgrammeWithUnpublishedPlanIsBlocked()

	/**
	 * A published CurriculumPlan with zero required courses still blocks
	 * publish — unchanged by the OOAPI publication-contract spec sync.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-delegate-ooapi-to-opencatalogi/tasks.md#task-4.1
	 */
	public function testProgrammeWithPublishedPlanButNoRequiredCoursesIsBlocked(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn(
			[['id' => 'plan-4', 'lifecycle' => 'published', 'requiredCourseIds' => []]]
		);

		$guard = new ProgrammePublishGuard($objectService, $this->createMock(LoggerInterface::class));
		$object = ['id' => 'programme-4', 'curriculumPlanId' => 'plan-4', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		self::assertDenied($guard->check($object, 'publish', ''));

	}//end testProgrammeWithPublishedPlanButNoRequiredCoursesIsBlocked()
}//end class
