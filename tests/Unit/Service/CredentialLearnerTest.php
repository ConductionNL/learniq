<?php

/**
 * Learniq CredentialLearner unit tests.
 *
 * @category Tests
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
 * @spec openspec/specs/certification/spec.md#requirement-a-learner-downloads-their-certificate-for-europass
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialLearner;
use OCA\Learniq\Service\LearnerRefResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for resolving a credential's learner to a Nextcloud user id.
 */
#[CoversClass(\OCA\Learniq\Service\CredentialLearner::class)]
class CredentialLearnerTest extends TestCase {

	private const PROFILE = 'bbbbbbbb-0000-4000-8000-000000000002';

	/**
	 * The resolver over one profile with a user and one without.
	 *
	 * @return CredentialLearner
	 */
	private function learners(): CredentialLearner {
		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->method('byRef')->willReturnCallback(
			static fn (string $learnerRef): ?array => match ($learnerRef) {
				self::PROFILE => ['id' => self::PROFILE, 'ncUserId' => 'pupil-1'],
				default => ['id' => $learnerRef, 'ncUserId' => ''],
			}
		);

		return new CredentialLearner(profiles: $profiles);
	}//end learners()

	/**
	 * The learner is the stamped user, else a plain user id, else the profile's user.
	 *
	 * @return void
	 */
	public function testTheLearnerResolvesToAUser(): void {
		$learners = $this->learners();

		self::assertSame('pupil-9', $learners->userIdOf(credential: ['learnerUserId' => 'pupil-9', 'learnerId' => self::PROFILE]));
		self::assertSame('pupil-2', $learners->userIdOf(credential: ['learnerId' => 'pupil-2']));
		self::assertSame('pupil-1', $learners->userIdOf(credential: ['learnerUserId' => '', 'learnerId' => self::PROFILE]));
	}//end testTheLearnerResolvesToAUser()

	/**
	 * No learner, a non-text learner, or a profile without a user resolves to nobody.
	 *
	 * @return void
	 */
	public function testNoUsableLearnerIsNobody(): void {
		$learners = $this->learners();

		self::assertNull($learners->userIdOf(credential: []));
		self::assertNull($learners->userIdOf(credential: ['learnerId' => 42]));
		self::assertNull($learners->userIdOf(credential: ['learnerId' => 'cccccccc-0000-4000-8000-000000000003']));
	}//end testNoUsableLearnerIsNobody()

	/**
	 * A credential belongs to its learner, and never to an empty caller.
	 *
	 * @return void
	 */
	public function testACredentialBelongsToItsLearnerOnly(): void {
		$learners = $this->learners();
		$credential = ['learnerId' => self::PROFILE];

		self::assertTrue($learners->belongsTo(credential: $credential, userId: 'pupil-1'));
		self::assertFalse($learners->belongsTo(credential: $credential, userId: 'pupil-2'));
		self::assertFalse($learners->belongsTo(credential: ['learnerId' => ''], userId: ''));
	}//end testACredentialBelongsToItsLearnerOnly()
}//end class
