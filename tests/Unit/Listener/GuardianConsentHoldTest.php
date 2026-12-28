<?php

/**
 * Tests for GuardianConsentHold: whose profile decides whether a choice waits for consent.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-guardian-consent-gates-a-minor-s-subject-choice-submission
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\GuardianConsentHold;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for GuardianConsentHold.
 */
#[CoversClass(\OCA\Learniq\Listener\GuardianConsentHold::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
class GuardianConsentHoldTest extends TestCase {

	/**
	 * An object without a learner reads no profile and holds nothing.
	 *
	 * @return void
	 */
	public function testWithoutALearnerNothingIsReadOrHeld(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');
		$hold = new GuardianConsentHold($objects, $this->createMock(ITimeFactory::class));

		self::assertFalse($hold->isMinor(['learnerId' => '']));
		self::assertFalse($hold->holds(['learnerId' => 42, 'guardianConsentGiven' => false]));
	}//end testWithoutALearnerNothingIsReadOrHeld()

	/**
	 * Only the profile of the learner herself counts: a row of somebody else
	 * the store answers with is no profile.
	 *
	 * @return void
	 */
	public function testOnlyTheLearnersOwnProfileCounts(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'learner-profile', 'ncUserId' => 'noor'], 'limit' => 5], false, false)
			->willReturn([['ncUserId' => 'sem', 'ageYears' => 15]]);
		$hold = new GuardianConsentHold($objects, $this->createMock(ITimeFactory::class));

		self::assertFalse($hold->holds(['learnerId' => 'noor', 'tenant_id' => '', 'guardianConsentGiven' => false]));
	}//end testOnlyTheLearnersOwnProfileCounts()
}//end class
