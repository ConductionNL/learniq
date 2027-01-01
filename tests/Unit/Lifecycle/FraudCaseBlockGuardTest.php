<?php

/**
 * Learniq FraudCaseBlockGuard unit tests.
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
 * @spec openspec/changes/archive/2026-07-13-exam-board-case-handling/specs/grading/spec.md#scenario-a-linked-fraudcase-blocks-publish-and-republish
 * @spec openspec/changes/archive/2026-07-13-exam-board-case-handling/specs/grading/spec.md#scenario-a-permanently-fraud-proven-link-blocks-publish-even-after-decision
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Tests\Support\GuardVerdicts;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Lifecycle\FraudCaseBlockGuard;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the FraudCaseBlockGuard (GradeEntry publish/republish).
 */
class FraudCaseBlockGuardTest extends TestCase {

	use GuardVerdicts;

	/**
	 * Build a guard whose ObjectService::find() returns the given FraudCase (or null).
	 *
	 * @param array<string,mixed>|null $fraudCase FraudCase data, or null (not found).
	 *
	 * @return FraudCaseBlockGuard
	 */
	private function makeGuard(?array $fraudCase): FraudCaseBlockGuard {
		$objectService = $this->createMock(ObjectService::class);
		// OpenRegister's find() returns ?ObjectEntity, never an array.
		$objectService->method('find')->willReturn(
			$fraudCase === null ? null : OrEntityFactory::make($fraudCase, 'fraud-case')
		);

		return new FraudCaseBlockGuard($objectService, $this->createMock(LoggerInterface::class));
	}//end makeGuard()

	/**
	 * No fraudCaseId set → allowed unconditionally.
	 *
	 * @return void
	 */
	public function testNoFraudCaseIdAllowsUnconditionally(): void {
		$guard = $this->makeGuard(fraudCase: null);
		$object = ['id' => 'entry-1', 'lifecycle' => 'published'];

		self::assertAllowed($guard->check($object, 'publish', ''));

	}//end testNoFraudCaseIdAllowsUnconditionally()

	/**
	 * A linked FraudCase in an open state (reported/hearing-scheduled/heard) blocks publish.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-exam-board-case-handling/specs/grading/spec.md#scenario-a-linked-fraudcase-blocks-publish-and-republish
	 * @spec   openspec/specs/exam-board/spec.md#scenario-a-fraud-proven-decision-invalidates-the-blocked-still-concept-entry
	 */
	public function testOpenFraudCaseBlocksPublish(): void {
		foreach (['reported', 'hearing-scheduled', 'heard'] as $state) {
			$guard = $this->makeGuard(fraudCase: ['id' => 'case-1', 'lifecycle' => $state]);
			$object = ['id' => 'entry-1', 'fraudCaseId' => 'case-1', 'lifecycle' => 'published'];

			self::assertDenied($guard->check($object, 'publish', ''), "state '{$state}' should block publish");
		}

	}//end testOpenFraudCaseBlocksPublish()

	/**
	 * A FraudCase decided fraud-proven blocks publish permanently.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-exam-board-case-handling/specs/grading/spec.md#scenario-a-permanently-fraud-proven-link-blocks-publish-even-after-decision
	 */
	public function testDecidedFraudProvenBlocksPublishPermanently(): void {
		$guard = $this->makeGuard(fraudCase: ['id' => 'case-1', 'lifecycle' => 'decided', 'verdict' => 'fraud-proven']);
		$object = ['id' => 'entry-1', 'fraudCaseId' => 'case-1', 'lifecycle' => 'published'];

		self::assertDenied($guard->check($object, 'publish', ''));

	}//end testDecidedFraudProvenBlocksPublishPermanently()

	/**
	 * A FraudCase decided unfounded allows publish.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-exam-board-case-handling/specs/grading/spec.md#scenario-a-linked-fraudcase-blocks-publish-and-republish
	 */
	public function testDecidedUnfoundedAllowsPublish(): void {
		$guard = $this->makeGuard(fraudCase: ['id' => 'case-1', 'lifecycle' => 'decided', 'verdict' => 'unfounded']);
		$object = ['id' => 'entry-1', 'fraudCaseId' => 'case-1', 'lifecycle' => 'published'];

		self::assertAllowed($guard->check($object, 'publish', ''));

	}//end testDecidedUnfoundedAllowsPublish()

	/**
	 * A dismissed FraudCase allows publish.
	 *
	 * @return void
	 */
	public function testDismissedFraudCaseAllowsPublish(): void {
		$guard = $this->makeGuard(fraudCase: ['id' => 'case-1', 'lifecycle' => 'dismissed']);
		$object = ['id' => 'entry-1', 'fraudCaseId' => 'case-1', 'lifecycle' => 'published'];

		self::assertAllowed($guard->check($object, 'publish', ''));

	}//end testDismissedFraudCaseAllowsPublish()

	/**
	 * A fraudCaseId that resolves to no FraudCase (deleted/bad link) fails closed.
	 *
	 * @return void
	 */
	public function testUnresolvableFraudCaseFailsClosed(): void {
		$guard = $this->makeGuard(fraudCase: null);
		$object = ['id' => 'entry-1', 'fraudCaseId' => 'case-missing', 'lifecycle' => 'published'];

		self::assertDenied($guard->check($object, 'publish', ''));

	}//end testUnresolvableFraudCaseFailsClosed()
}//end class
