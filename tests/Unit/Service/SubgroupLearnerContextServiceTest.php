<?php

/**
 * Learniq Subgroup Learner Context Service Tests
 *
 * Reads a subgroup and pairs its learners with their active learning plans.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SubgroupLearnerContextService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Tests for SubgroupLearnerContextService.
 */
class SubgroupLearnerContextServiceTest extends TestCase {

	/**
	 * The service over a store that holds one subgroup and the given active plans.
	 *
	 * @param array<string, mixed>|null      $subgroup The subgroup, or null for none.
	 * @param array<int, array<string,mixed>> $plans    The active learning plans.
	 * @param bool                           $throws   Whether the subgroup read throws.
	 *
	 * @return SubgroupLearnerContextService
	 */
	private function service(?array $subgroup, array $plans = [], bool $throws = false): SubgroupLearnerContextService {
		$store = $this->createMock(ObjectService::class);
		if ($throws === true) {
			$store->method('find')->willThrowException(new DoesNotExistException('gone'));
		} else {
			$store->method('find')->willReturn($subgroup === null ? null : OrEntityFactory::make($subgroup, 'group-plan-subgroup'));
		}

		$store->method('findAll')->willReturn(OrEntityFactory::makeMany($plans, 'learning-plan'));

		return new SubgroupLearnerContextService(objectService: $store);
	}//end service()

	/**
	 * Each member is paired with their own active plan and nobody else's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
	 */
	public function testMembersAreMatchedToTheirActivePlan(): void {
		$service = $this->service(
			subgroup: ['name' => 'Intensive', 'learnerIds' => ['anna', 'bram', 'cas']],
			plans: [
				['id' => 'p-1', 'learnerId' => 'bram', 'kind' => 'opp'],
				['id' => 'p-2', 'learnerId' => 'zoe', 'kind' => 'opp'],
			],
		);

		$answer = $service->read(subgroupId: 'sg-1');

		self::assertSame('sg-1', $answer['id']);
		self::assertSame('Intensive', $answer['name']);
		self::assertSame(
			[
				['learnerId' => 'anna', 'hasActivePlan' => false, 'planKind' => '', 'planId' => ''],
				['learnerId' => 'bram', 'hasActivePlan' => true, 'planKind' => 'opp', 'planId' => 'p-1'],
				['learnerId' => 'cas', 'hasActivePlan' => false, 'planKind' => '', 'planId' => ''],
			],
			$answer['members']
		);
	}//end testMembersAreMatchedToTheirActivePlan()

	/**
	 * A subgroup without learners answers an empty member list, and the first plan of a learner wins.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
	 */
	public function testAnEmptySubgroupAndTheFirstPlanWins(): void {
		self::assertSame([], $this->service(subgroup: ['name' => 'Empty'])->read(subgroupId: 'sg-2')['members']);

		$twice = $this->service(
			subgroup: ['name' => 'Two', 'learnerIds' => ['anna']],
			plans: [['uuid' => 'first', 'learnerId' => 'anna', 'kind' => 'opp'], ['uuid' => 'second', 'learnerId' => 'anna', 'kind' => 'other']],
		);
		self::assertSame('first', $twice->read(subgroupId: 'sg-3')['members'][0]['planId']);
	}//end testAnEmptySubgroupAndTheFirstPlanWins()

	/**
	 * An unknown, empty or unreadable subgroup answers null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
	 */
	public function testAnUnknownSubgroupAnswersNull(): void {
		self::assertNull($this->service(subgroup: null)->read(subgroupId: 'sg-gone'));
		self::assertNull($this->service(subgroup: ['name' => 'x'])->read(subgroupId: ''));
		self::assertNull($this->service(subgroup: null, throws: true)->read(subgroupId: 'sg-1'));
	}//end testAnUnknownSubgroupAnswersNull()
}//end class
