<?php

/**
 * Unit tests for ExternalTrainingLearnerMatch: an uploaded row's learner reference to a LearnerProfile.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/compliance-external-training-spreadsheet-upload/specs/external-training-upload/spec.md#requirement-spreadsheet-import-of-external-training
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExternalTrainingLearnerMatch;
use OCA\Learniq\Support\ResultArrays;
use OCA\Learniq\Support\RowId;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/compliance-external-training-spreadsheet-upload/specs/external-training-upload/spec.md#requirement-spreadsheet-import-of-external-training
 */
#[CoversClass(ExternalTrainingLearnerMatch::class)]
#[UsesClass(ResultArrays::class)]
#[UsesClass(RowId::class)]
class ExternalTrainingLearnerMatchTest extends TestCase {

	private const UUID = '3f2b8c1e-1111-4222-8333-444455556666';

	/**
	 * A matcher over a store that answers findAll() with the given rows.
	 *
	 * @param array<int,array<string,mixed>> $rows  What findAll() returns.
	 * @param IUserManager|null              $users The user manager double.
	 *
	 * @return ExternalTrainingLearnerMatch
	 */
	private function matcher(array $rows, ?IUserManager $users=null): ExternalTrainingLearnerMatch {
		$store = $this->createMock(ObjectService::class);
		$store->method('findAll')->willReturn($rows);

		return new ExternalTrainingLearnerMatch($store, ($users ?? $this->createMock(IUserManager::class)));
	}

	/**
	 * A personal number finds the one profile in the tenant, with its account.
	 *
	 * @return void
	 */
	public function testPersonalNumberMatchesOneProfile(): void {
		$rows = [['id' => 'p1', 'personalNumber' => '1234', 'tenant_id' => 't1', 'ncUserId' => 'anna']];

		$result = $this->matcher($rows)->match(reference: '1234', tenantId: 't1');

		self::assertSame(['id' => 'p1', 'userId' => 'anna', 'reason' => null], $result);
	}

	/**
	 * A profile without an account matches with a null user id.
	 *
	 * @return void
	 */
	public function testProfileWithoutAccountHasNoUserId(): void {
		$rows = [['id' => 'p1', 'personalNumber' => '1234', 'tenant_id' => 't1', 'ncUserId' => '']];

		$result = $this->matcher($rows)->match(reference: '1234', tenantId: 't1');

		self::assertSame('p1', $result['id']);
		self::assertNull($result['userId']);
	}

	/**
	 * A row of another tenant, or one the store returned for a filter it did not apply, is not a match.
	 *
	 * @return void
	 */
	public function testOtherTenantAndUnfilteredRowsReadAsUnknown(): void {
		$rows = [
			['id' => 'p1', 'personalNumber' => '1234', 'tenant_id' => 'other'],
			['id' => 'p2', 'personalNumber' => '9999', 'tenant_id' => 't1'],
		];

		$result = $this->matcher($rows)->match(reference: '1234', tenantId: 't1');

		self::assertNull($result['id']);
		self::assertSame('No learner in your organisation has this reference.', $result['reason']);
	}

	/**
	 * Two profiles for one reference are ambiguous.
	 *
	 * @return void
	 */
	public function testTwoProfilesAreAmbiguous(): void {
		$rows = [
			['id' => 'p1', 'personalNumber' => '1234', 'tenant_id' => 't1'],
			['id' => 'p2', 'personalNumber' => '1234', 'tenant_id' => 't1'],
		];

		$result = $this->matcher($rows)->match(reference: '1234', tenantId: 't1');

		self::assertNull($result['id']);
		self::assertSame('More than one learner matches; use the learner reference instead.', $result['reason']);
	}

	/**
	 * A reference with an at-sign goes through the account with that email address.
	 *
	 * @return void
	 */
	public function testEmailGoesThroughTheAccount(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$users = $this->createMock(IUserManager::class);
		$users->method('getByEmail')->with('anna@example.org')->willReturn([$user]);
		$rows = [['id' => 'p1', 'ncUserId' => 'anna', 'tenant_id' => 't1']];

		$result = $this->matcher($rows, $users)->match(reference: 'anna@example.org', tenantId: 't1');

		self::assertSame(['id' => 'p1', 'userId' => 'anna', 'reason' => null], $result);
	}

	/**
	 * An email address nobody has reads as unknown, with the email reason.
	 *
	 * @return void
	 */
	public function testUnknownEmailGivesTheEmailReason(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('getByEmail')->willReturn([]);

		$result = $this->matcher([], $users)->match(reference: 'nobody@example.org', tenantId: 't1');

		self::assertNull($result['id']);
		self::assertSame('No learner in your organisation has this email address.', $result['reason']);
	}

	/**
	 * A uuid reference finds the profile by id when it is in the tenant, and not when it is not.
	 *
	 * @return void
	 */
	public function testUuidReferenceFindsProfileInTheTenantOnly(): void {
		$store = $this->createMock(ObjectService::class);
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => self::UUID, 'tenant_id' => 't1', 'ncUserId' => 'anna']);
		$store->method('find')->willReturn($entity);
		$store->method('findAll')->willReturn([]);
		$matcher = new ExternalTrainingLearnerMatch($store, $this->createMock(IUserManager::class));

		self::assertSame(
			['id' => self::UUID, 'userId' => 'anna', 'reason' => null],
			$matcher->match(reference: self::UUID, tenantId: 't1')
		);
		self::assertNull($matcher->match(reference: self::UUID, tenantId: 't2')['id']);
	}

	/**
	 * A uuid that does not exist falls back to the personal number lookup.
	 *
	 * @return void
	 */
	public function testMissingUuidFallsBackToPersonalNumber(): void {
		$store = $this->createMock(ObjectService::class);
		$store->method('find')->willThrowException(new DoesNotExistException('gone'));
		$store->method('findAll')->willReturn([]);
		$matcher = new ExternalTrainingLearnerMatch($store, $this->createMock(IUserManager::class));

		$result = $matcher->match(reference: self::UUID, tenantId: 't1');

		self::assertNull($result['id']);
		self::assertSame('No learner in your organisation has this reference.', $result['reason']);
	}
}
