<?php

/**
 * Learniq ContributionBeneficiaryResolver tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payments/spec.md#requirement-an-entitlement-is-granted-only-once-shillinq-reports-its-payment-request-settled
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ContributionBeneficiaryResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which beneficiaries name a learniq learner, and which do not.
 */
#[CoversClass(\OCA\Learniq\Service\ContributionBeneficiaryResolver::class)]
class ContributionBeneficiaryResolverTest extends TestCase {

	/**
	 * A beneficiary without an id, or one in another register or schema, names no learner and reads nothing.
	 *
	 * @return void
	 */
	public function testABeneficiaryOutsideLearniqNamesNoLearner(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');
		$resolver = new ContributionBeneficiaryResolver(objectService: $objects);

		self::assertNull($resolver->learnerIdOf(request: ['beneficiary' => ['id' => '']]));
		self::assertNull($resolver->learnerIdOf(request: ['beneficiary' => ['id' => 42]]));
		self::assertNull($resolver->learnerIdOf(request: ['beneficiary' => ['id' => 'p-1', 'register' => 'shillinq', 'schema' => 'LearnerProfile']]));
		self::assertNull($resolver->learnerIdOf(request: ['beneficiary' => ['id' => 'p-1', 'schema' => 'Employee']]));
		self::assertSame('vera', $resolver->learnerIdOf(request: ['beneficiary' => ['id' => 'vera']]));
	}//end testABeneficiaryOutsideLearniqNamesNoLearner()

	/**
	 * A learniq learner profile is read for its Nextcloud user id.
	 *
	 * @return void
	 */
	public function testALearnerProfileIsReadForItsUser(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->with('p-1')->willReturn(OrEntityFactory::make(['id' => 'p-1', 'ncUserId' => 'vera'], 'learner-profile'));

		self::assertSame('vera', (new ContributionBeneficiaryResolver(objectService: $objects))->learnerIdOf(request: ['beneficiary' => ['id' => 'p-1', 'register' => 'learniq', 'schema' => 'Learner-Profile']]));
	}//end testALearnerProfileIsReadForItsUser()

	/**
	 * A profile without a user id (missing or empty) names no learner.
	 *
	 * @return void
	 */
	public function testAProfileWithoutAUserNamesNoLearner(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnOnConsecutiveCalls(
			OrEntityFactory::make(['id' => 'p-1', 'ncUserId' => ''], 'learner-profile'),
			OrEntityFactory::make(['id' => 'p-2'], 'learner-profile'),
			null
		);
		$resolver = new ContributionBeneficiaryResolver(objectService: $objects);

		foreach (['p-1', 'p-2', 'p-3'] as $id) {
			self::assertNull($resolver->learnerIdOf(request: ['beneficiary' => ['id' => $id, 'schema' => 'LearnerProfile']]), $id);
		}
	}//end testAProfileWithoutAUserNamesNoLearner()
}//end class
