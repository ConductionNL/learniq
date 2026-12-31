<?php

/**
 * Unit tests for CatalogueFlowActions: the student portal's catalogue actions.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\CatalogueFlowActions;
use PHPUnit\Framework\TestCase;

/**
 * The browse, sign-up and withdraw actions a learner gets in the portal catalogue.
 */
class CatalogueFlowActionsTest extends TestCase {

	/**
	 * The actions come in the order the portal lists them.
	 *
	 * @return void
	 */
	public function testTheActionsAreListedInPortalOrder(): void {
		$ids = array_column((new CatalogueFlowActions())->actions(), 'id');

		self::assertSame(['listCatalogue', 'signUpForCourse', 'withdrawSignUp'], $ids);
	}//end testTheActionsAreListedInPortalOrder()

	/**
	 * Each action forwards to its own catalogue endpoint by POST.
	 *
	 * @return void
	 */
	public function testEachActionForwardsToItsCatalogueEndpoint(): void {
		$actions = array_column((new CatalogueFlowActions())->actions(), null, 'id');

		self::assertSame('/apps/learniq/api/portal/catalogue', $actions['listCatalogue']['endpoint']);
		self::assertSame('/apps/learniq/api/portal/catalogue/sign-up', $actions['signUpForCourse']['endpoint']);
		self::assertSame('/apps/learniq/api/portal/catalogue/withdraw', $actions['withdrawSignUp']['endpoint']);
		foreach ($actions as $action) {
			self::assertSame('endpoint-forward', $action['type']);
			self::assertSame('POST', $action['method']);
		}
	}//end testEachActionForwardsToItsCatalogueEndpoint()

	/**
	 * A learner may send only the fields each step needs.
	 *
	 * @return void
	 */
	public function testEachActionAcceptsOnlyItsOwnFields(): void {
		$actions = array_column((new CatalogueFlowActions())->actions(), null, 'id');

		self::assertSame(['search'], $actions['listCatalogue']['fields']);
		self::assertSame(['courseId', 'programmeId'], $actions['signUpForCourse']['fields']);
		self::assertSame(['enrolmentId'], $actions['withdrawSignUp']['fields']);
	}//end testEachActionAcceptsOnlyItsOwnFields()

	/**
	 * Every action is scoped to the calling learner, so a sign-up is for the caller only.
	 *
	 * @return void
	 */
	public function testEveryActionIsScopedToTheCallingLearner(): void {
		foreach ((new CatalogueFlowActions())->actions() as $action) {
			self::assertSame('learnerRef', $action['subjectField']);
			self::assertSame('learnerRef', $action['scopeClaim']);
			self::assertSame('low', $action['minTrust']);
		}
	}//end testEveryActionIsScopedToTheCallingLearner()
}//end class
