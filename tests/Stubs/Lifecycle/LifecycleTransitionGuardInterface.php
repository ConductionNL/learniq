<?php

/**
 * Test stub for OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface.
 *
 * A guard that implements it is called with the stored object as well as the
 * payload. The real one lives in
 * openregister/lib/Lifecycle/LifecycleTransitionGuardInterface.php.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

/**
 * Stub for LifecycleTransitionGuardInterface.
 */
interface LifecycleTransitionGuardInterface extends LifecycleGuardInterface {

	/**
	 * Authorise (or deny) a transition with the stored object in hand.
	 *
	 * @param LifecycleGuardContext $context Payload, stored object, action and caller.
	 *
	 * @return GuardResult
	 */
	public function checkTransition(LifecycleGuardContext $context): GuardResult;
}//end interface
