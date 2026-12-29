<?php

/**
 * Tests for LearnerOwnRowGuard: a learner runs the transitions on her own rows,
 * and shares only an export of her own.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-a-learner-runs-the-transitions-on-their-own-rows
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\LearnerCaller;
use OCA\Learniq\Lifecycle\LearnerOwnRowGuard;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LearnerOwnRowGuard.
 */
#[CoversClass(\OCA\Learniq\Lifecycle\LearnerOwnRowGuard::class)]
#[UsesClass(\OCA\Learniq\Lifecycle\LearnerCaller::class)]
class LearnerOwnRowGuardTest extends TestCase {

	/**
	 * The guard over exports by id; nobody is an administrator.
	 *
	 * @param array<string, array<string, mixed>> $exports The learning record exports by id.
	 *
	 * @return LearnerOwnRowGuard
	 */
	private function guard(array $exports = []): LearnerOwnRowGuard {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static fn (int|string $id) => isset($exports[$id]) === true ? OrEntityFactory::make($exports[$id], 'learning-record-export') : null
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		return new LearnerOwnRowGuard(objectService: $objects, learnerCaller: new LearnerCaller(groupManager: $groups));
	}//end guard()

	/**
	 * The stored learner decides, not the one the payload claims.
	 *
	 * @return void
	 */
	public function testTheStoredLearnerDecides(): void {
		$context = new LifecycleGuardContext(
			object: ['learnerId' => 'pupil-1'],
			stored: OrEntityFactory::make(['id' => 'row-1', 'learnerId' => 'pupil-2'], 'proctoring-session'),
			action: 'end',
			userId: 'pupil-1'
		);

		$result = $this->guard()->checkTransition($context);

		self::assertFalse($result->isAllowed());
		self::assertSame('Only the learner this record belongs to can end it.', $result->getMessage());
	}//end testTheStoredLearnerDecides()

	/**
	 * A share of a missing export, or of an export without a learner, is
	 * refused; a share of her own export is allowed.
	 *
	 * @return void
	 */
	public function testAShareMustBeOfHerOwnExport(): void {
		$guard = $this->guard(exports: ['exp-own' => ['learnerId' => 'pupil-1'], 'exp-nobody' => ['learnerId' => 7]]);

		foreach (['exp-gone', 'exp-nobody'] as $exportId) {
			$result = $guard->check(object: ['learnerId' => 'pupil-1', 'learningRecordExportId' => $exportId], action: 'share', userId: 'pupil-1');
			self::assertFalse($result->isAllowed(), $exportId);
			self::assertSame('A share must be of an export of the same learner.', $result->getMessage());
		}

		self::assertTrue($guard->check(object: ['learnerId' => 'pupil-1', 'learningRecordExportId' => 'exp-own'], action: 'share', userId: 'pupil-1')->isAllowed());
	}//end testAShareMustBeOfHerOwnExport()
}//end class
