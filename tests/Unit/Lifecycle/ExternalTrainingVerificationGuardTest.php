<?php

/**
 * Learniq ExternalTrainingVerificationGuard unit tests.
 *
 * Covers the three verification preconditions: verifier-group membership, an
 * evidence attachment being present, and the no-self-verification rule; plus
 * the verifier stamping on success.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\ExternalTrainingVerificationGuard;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\Node;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the ExternalTrainingVerificationGuard (submitted → verified).
 *
 * verifiedBy/verifiedAt are StampTransitionActorAction's write (learniq#983),
 * see tests/Unit/Lifecycle/Action/StampTransitionActorActionTest.php.
 */
class ExternalTrainingVerificationGuardTest extends TestCase {
	/**
	 * Build a guard whose group manager reports the given groups for the actor.
	 *
	 * @param array<string> $actorGroups Group IDs the actor belongs to.
	 * @param bool $actorExists Whether the user manager resolves the actor.
	 * @param int $files How many files OpenRegister's file service lists on the record.
	 *
	 * @return ExternalTrainingVerificationGuard
	 */
	private function makeGuard(array $actorGroups, bool $actorExists = true, int $files = 1): ExternalTrainingVerificationGuard {
		$user = $this->createMock(IUser::class);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($actorExists === true ? $user : null);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($actorGroups);

		$fileService = $this->createMock(FileService::class);
		$fileService->method('getFiles')->willReturn(array_fill(0, $files, $this->createMock(Node::class)));

		return new ExternalTrainingVerificationGuard(
			$groupManager,
			$userManager,
			$this->createMock(LoggerInterface::class),
			$fileService
		);
	}//end makeGuard()

	/**
	 * A record as OpenRegister's LifecycleValidationListener hands it to a guard
	 * (ObjectEntity::getObject(): no `@self`, no `files`). The evidence lives in
	 * the object's file folder, which the guard asks FileService for.
	 *
	 * @param string $submittedBy The submitter user ID.
	 *
	 * @return array<string,mixed>
	 */
	private function recordWithEvidence(string $submittedBy = 'learner-1'): array {
		return [
			'id' => 'rec-1',
			'learnerId' => 'learner-1',
			'submittedBy' => $submittedBy,
			'lifecycle' => 'verified',
		];
	}//end recordWithEvidence()

	/**
	 * OpenRegister's registry refuses a guard that does not implement its interface.
	 *
	 * @return void
	 */
	public function testImplementsTheOpenRegisterGuardInterface(): void {
		$this->assertInstanceOf(LifecycleGuardInterface::class, $this->makeGuard([]));
	}//end testImplementsTheOpenRegisterGuardInterface()

	/**
	 * Happy path: officer in a verifier group, evidence present, not self → allowed.
	 *
	 * @return void
	 * @spec   openspec/specs/external-training-recording/spec.md#scenario-a-second-officer-verifies-a-learners-certificate
	 */
	public function testValidVerificationIsAllowed(): void {
		$result = $this->makeGuard(['compliance-officers'])->check($this->recordWithEvidence(submittedBy: 'learner-1'), 'verify', 'officer-1');

		$this->assertTrue($result->isAllowed());
	}//end testValidVerificationIsAllowed()

	/**
	 * Actor not in any verifier group → denied.
	 *
	 * @return void
	 */
	public function testNonVerifierGroupDenied(): void {
		$result = $this->makeGuard(['learner'])->check($this->recordWithEvidence(), 'verify', 'pupil-1');

		$this->assertFalse($result->isAllowed());
		$this->assertNotSame('', (string)$result->getMessage());
	}//end testNonVerifierGroupDenied()

	/**
	 * No evidence attachment present → denied even for a valid verifier.
	 *
	 * @return void
	 * @spec   openspec/specs/external-training-recording/spec.md#scenario-verification-without-evidence-is-refused
	 */
	public function testNoEvidenceAttachmentDenied(): void {
		$this->assertFalse($this->makeGuard(['hr'], true, 0)->check($this->recordWithEvidence(), 'verify', 'hr-1')->isAllowed());
	}//end testNoEvidenceAttachmentDenied()

	/**
	 * The record as OpenRegister hands it carries no file list, so the guard asks
	 * FileService; with a file there it is allowed (it was always refused, learniq#983).
	 *
	 * @return void
	 */
	public function testRecordAsOpenRegisterHandsItIsJudgedOnItsStoredFiles(): void {
		$this->assertTrue($this->makeGuard(['hr'], true, 1)->check($this->recordWithEvidence(), 'verify', 'hr-1')->isAllowed());
	}//end testRecordAsOpenRegisterHandsItIsJudgedOnItsStoredFiles()

	/**
	 * Self-verification (verifier == submitter) → denied.
	 *
	 * @return void
	 * @spec   openspec/specs/external-training-recording/spec.md#scenario-no-self-verification
	 */
	public function testSelfVerificationDenied(): void {
		$result = $this->makeGuard(['admin'])->check($this->recordWithEvidence(submittedBy: 'officer-1'), 'verify', 'officer-1');

		$this->assertFalse($result->isAllowed());
	}//end testSelfVerificationDenied()

	/**
	 * Missing actor → denied.
	 *
	 * @return void
	 */
	public function testMissingActorDenied(): void {
		$this->assertFalse($this->makeGuard(['admin'])->check($this->recordWithEvidence(), 'verify', '')->isAllowed());
	}//end testMissingActorDenied()

	/**
	 * Admin verifying an officer-submitted record (different person) → allowed.
	 *
	 * @return void
	 */
	public function testAdminVerifiesOfficerSubmission(): void {
		$result = $this->makeGuard(['admin'])->check($this->recordWithEvidence(submittedBy: 'officer-2'), 'verify', 'admin');

		$this->assertTrue($result->isAllowed());
	}//end testAdminVerifiesOfficerSubmission()
	/**
	 * Through checkTransition() the submitter is read from the stored record,
	 * so a payload that renames the submitter cannot make a self-verification pass.
	 *
	 * @return void
	 */
	public function testTheStoredSubmitterDecidesSelfVerification(): void {
		$stored = new ObjectEntity();
		$stored->setObject($this->recordWithEvidence(submittedBy: 'hr-1'));
		$payload = ['submittedBy' => 'someone-else'] + $this->recordWithEvidence();

		$verdict = $this->makeGuard(['hr'])->checkTransition(
			new LifecycleGuardContext(object: $payload, stored: $stored, action: 'verify', userId: 'hr-1')
		);

		$this->assertFalse($verdict->isAllowed());
		$this->assertSame('The person who submitted the record can not also verify it.', $verdict->getMessage());
	}//end testTheStoredSubmitterDecidesSelfVerification()

	/**
	 * A record without an id has no files to show and is refused.
	 *
	 * @return void
	 */
	public function testARecordWithoutAnIdHasNoEvidence(): void {
		$record = $this->recordWithEvidence();
		unset($record['id']);

		$verdict = $this->makeGuard(['hr'])->check($record, 'verify', 'hr-1');

		$this->assertFalse($verdict->isAllowed());
		$this->assertStringContainsString('evidence attachment', (string)$verdict->getMessage());
	}//end testARecordWithoutAnIdHasNoEvidence()

	/**
	 * A file lookup that fails refuses the verification and is logged.
	 *
	 * @return void
	 */
	public function testAFailingFileLookupRefuses(): void {
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($this->createMock(IUser::class));
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['hr']);
		$fileService = $this->createMock(FileService::class);
		$fileService->method('getFiles')->willThrowException(new \RuntimeException('folder gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('Could not list the files'), ['id' => 'rec-1', 'msg' => 'folder gone']);

		$guard = new ExternalTrainingVerificationGuard($groupManager, $userManager, $logger, $fileService);

		$this->assertFalse($guard->check($this->recordWithEvidence(), 'verify', 'hr-1')->isAllowed());
	}//end testAFailingFileLookupRefuses()
}//end class
