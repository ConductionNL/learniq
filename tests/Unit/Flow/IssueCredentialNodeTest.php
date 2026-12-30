<?php
/**
 * Learniq IssueCredentialNode tests
 *
 * The flow step that signs and saves the credential of a verified external
 * training record: its palette entry, the record it finds, the refusal of
 * a failed issue and the item shape it hands on.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Flow;

use OCA\Learniq\Flow\IssueCredentialNode;
use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\TrainingCredentialIssuerInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(IssueCredentialNode::class)]
#[UsesClass(\OCA\Learniq\Flow\FlowSubject::class)]
class IssueCredentialNodeTest extends TestCase {

	private TrainingCredentialIssuerInterface&MockObject $issuer;

	private CallerTenantResolverInterface&MockObject $tenant;

	private IUser&MockObject $user;

	/**
	 * The node over mocks, with a signed-in trainer unless told otherwise.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return IssueCredentialNode
	 */
	private function node(bool $signedIn=true): IssueCredentialNode {
		$this->issuer = $this->createMock(TrainingCredentialIssuerInterface::class);
		$this->tenant = $this->createMock(CallerTenantResolverInterface::class);
		$this->user   = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('docent-07');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->user : null);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/' . $app . '/img/' . $image);

		return new IssueCredentialNode($this->issuer, $this->tenant, $session, $l10n, $urls);
	}//end node()

	/**
	 * The palette entry: id, translated name and description, icon and scopes.
	 *
	 * @return void
	 */
	public function testThePaletteMetadata(): void {
		$node = $this->node();

		self::assertSame('learniq.issue-credential', $node->getId());
		self::assertSame('nl:Issue the credential of a training', $node->getDisplayName());
		self::assertSame('nl:Sign and save the credential of a verified external training, and link it to the record.', $node->getDescription());
		self::assertSame('/core/img/actions/checkmark.svg', $node->getIcon());
		self::assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN));
		self::assertTrue($node->isAvailableForScope(IManager::SCOPE_USER));
		self::assertFalse($node->isAvailableForScope(99));

		$node->validateConfig(['anything' => true]);
	}//end testThePaletteMetadata()

	/**
	 * Nobody signed in: the step refuses before it looks at any item.
	 *
	 * @return void
	 */
	public function testItRunsForASignedInPersonOnly(): void {
		$node = $this->node(signedIn: false);
		$this->tenant->expects($this->never())->method('findOwned');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This step runs for a signed-in person only.');

		$node->execute(new FlowNodeCall(items: [['json' => ['id' => 'r1']]]));
	}//end testItRunsForASignedInPersonOnly()

	/**
	 * An item that names no record, or a record the caller does not own, is refused.
	 *
	 * @return void
	 */
	public function testAnItemWithoutAnOwnedRecordFails(): void {
		$node = $this->node();
		$this->tenant->method('findOwned')->willReturn(null);
		$this->issuer->expects($this->never())->method('issue');

		foreach ([['json' => ['title' => 'no id']], ['json' => ['id' => 'r-other']]] as $item) {
			try {
				$node->execute(new FlowNodeCall(items: [$item]));
				self::fail('Expected the step to refuse.');
			} catch (RuntimeException $e) {
				self::assertSame('Record not found', $e->getMessage());
			}
		}
	}//end testAnItemWithoutAnOwnedRecordFails()

	/**
	 * A failed issue refuses with the issuer's error, or a default one.
	 *
	 * @return void
	 */
	public function testAFailedIssueRefusesWithItsError(): void {
		$node = $this->node();
		$this->tenant->method('findOwned')->willReturn(['id' => 'r1']);
		$this->issuer->method('issue')->willReturnOnConsecutiveCalls(
			['status' => 422, 'body' => ['error' => 'The training is not verified.']],
			['status' => 500, 'body' => []]
		);
		$call = new FlowNodeCall(items: [['json' => ['id' => 'r1']]]);

		try {
			$node->execute($call);
			self::fail('Expected the step to refuse.');
		} catch (RuntimeException $e) {
			self::assertSame('The training is not verified.', $e->getMessage());
		}

		try {
			$node->execute($call);
			self::fail('Expected the step to refuse.');
		} catch (RuntimeException $e) {
			self::assertSame('The credential could not be issued.', $e->getMessage());
		}
	}//end testAFailedIssueRefusesWithItsError()

	/**
	 * A wrapped item keeps its other keys and gains the credential id on its json.
	 *
	 * @return void
	 */
	public function testAWrappedItemGainsTheCredentialIdOnItsJson(): void {
		$node = $this->node();
		$this->tenant->expects($this->once())->method('findOwned')
			->with($this->user, 'r1', 'external-training-record')
			->willReturn(['id' => 'r1']);
		$this->issuer->expects($this->once())->method('issue')
			->with(['id' => 'r1'], 'docent-07')
			->willReturn(['status' => 201, 'body' => ['credentialId' => 'cred-9']]);

		$out = $node->execute(new FlowNodeCall(items: [['meta' => 'keep', 'json' => ['id' => 'r1', 'title' => 'EHBO']]]));

		self::assertSame([['meta' => 'keep', 'json' => ['id' => 'r1', 'title' => 'EHBO', 'credentialId' => 'cred-9']]], $out);
	}//end testAWrappedItemGainsTheCredentialIdOnItsJson()

	/**
	 * A bare record item comes back as the record with the credential id, and each item is issued once.
	 *
	 * @return void
	 */
	public function testABareRecordComesBackWithTheCredentialId(): void {
		$node = $this->node();
		$this->tenant->method('findOwned')->willReturn(['id' => 'x']);
		$this->issuer->expects($this->exactly(2))->method('issue')->willReturnOnConsecutiveCalls(
			['status' => 200, 'body' => ['credentialId' => 'c1']],
			['status' => 299, 'body' => ['credentialId' => 'c2']]
		);

		$out = $node->execute(new FlowNodeCall(items: [['@self' => ['id' => 'a'], 'x' => 1], ['uuid' => 'b']]));

		self::assertSame([['@self' => ['id' => 'a'], 'x' => 1, 'credentialId' => 'c1'], ['uuid' => 'b', 'credentialId' => 'c2']], $out);
	}//end testABareRecordComesBackWithTheCredentialId()
}//end class
