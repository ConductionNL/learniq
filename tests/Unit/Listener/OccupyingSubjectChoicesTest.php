<?php

/**
 * The seat-holding SubjectChoice rows of a plan are read per occupying state, minus the choice being validated.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use JsonSerializable;
use OCA\Learniq\Listener\OccupyingSubjectChoices;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * OccupyingSubjectChoices queries the approved and locked states of one plan and drops the choice itself.
 */
#[CoversClass(OccupyingSubjectChoices::class)]
class OccupyingSubjectChoicesTest extends TestCase {

	/**
	 * Build the reader over an ObjectService that records its queries and answers per lifecycle.
	 *
	 * @param array<string,array<int,mixed>> $rowsByLifecycle Rows returned per lifecycle filter.
	 * @param array<int,array<string,mixed>> $queries         Filled with every query made.
	 *
	 * @return OccupyingSubjectChoices The reader.
	 */
	private function reader(array $rowsByLifecycle, array &$queries): OccupyingSubjectChoices {
		$service = $this->createMock(originalClassName: ObjectService::class);
		$service->method('findAll')->willReturnCallback(
			function (array $query) use ($rowsByLifecycle, &$queries): array {
				$queries[] = $query;

				return $rowsByLifecycle[$query['filters']['lifecycle']] ?? [];
			}
		);

		return new OccupyingSubjectChoices(objectService: $service);
	}//end reader()

	/**
	 * Both occupying states are read in turn, scoped to the plan, the tenant and the register source.
	 *
	 * @return void
	 */
	public function testReadsApprovedThenLockedWithPlanTenantAndSourceFilters(): void {
		$queries = [];
		$reader  = $this->reader(rowsByLifecycle: [], queries: $queries);

		$result = $reader->forChoice(choice: ['curriculumPlanId' => 'plan-1', 'tenantId' => 't-9', 'choiceId' => 'c-1']);

		$this->assertSame([], $result);
		$this->assertCount(2, $queries);
		$this->assertSame(5000, $queries[0]['limit']);
		$this->assertSame(
			['curriculumPlanId' => 'plan-1', 'lifecycle' => 'approved', 'tenant_id' => 't-9', 'register' => 'learniq', 'schema' => 'subject-choice'],
			$queries[0]['filters']
		);
		$this->assertSame('locked', $queries[1]['filters']['lifecycle']);
	}//end testReadsApprovedThenLockedWithPlanTenantAndSourceFilters()

	/**
	 * An unknown tenant leaves the tenant filter out instead of filtering on an empty string.
	 *
	 * @return void
	 */
	public function testOmitsTenantFilterWhenTenantUnknown(): void {
		$queries = [];
		$reader  = $this->reader(rowsByLifecycle: [], queries: $queries);

		$reader->forChoice(choice: ['curriculumPlanId' => 'plan-1', 'tenantId' => '', 'choiceId' => 'c-1']);

		foreach ($queries as $query) {
			$this->assertArrayNotHasKey('tenant_id', $query['filters']);
		}
	}//end testOmitsTenantFilterWhenTenantUnknown()

	/**
	 * Rows of both states are merged, the choice being validated is dropped by id or uuid, other rows stay.
	 *
	 * @return void
	 */
	public function testMergesStatesAndExcludesTheChoiceBeingValidated(): void {
		$queries = [];
		$object  = new class (['uuid' => 'c-1', 'courseId' => 'x']) implements JsonSerializable {

			/**
			 * Hold the row.
			 *
			 * @param array<string,mixed> $row The row.
			 */
			public function __construct(private array $row) {
			}

			/**
			 * The row as an array.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}
		};
		$reader = $this->reader(
			rowsByLifecycle: [
				'approved' => [['id' => 'c-1'], ['id' => 'c-2'], $object],
				'locked'   => [['id' => 'c-3'], ['courseId' => 'no-id']],
			],
			queries: $queries
		);

		$result = $reader->forChoice(choice: ['curriculumPlanId' => 'p', 'tenantId' => '', 'choiceId' => 'c-1']);

		$this->assertSame([['id' => 'c-2'], ['id' => 'c-3'], ['courseId' => 'no-id']], $result);
	}//end testMergesStatesAndExcludesTheChoiceBeingValidated()
}//end class
