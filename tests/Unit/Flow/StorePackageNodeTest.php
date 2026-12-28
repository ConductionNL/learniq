<?php

/**
 * Learniq StorePackageNode: palette metadata and the refusals a publication answers with.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Flow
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
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Flow;

use OCA\Learniq\Flow\StorePackageNode;
use OCA\Learniq\Kernel\Contracts\CourseStorePublicationInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublisherInterface;
use OCA\OpenRegister\Exception\FlowStepRefusedException;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The node over a publication double.
 */
#[CoversClass(\OCA\Learniq\Flow\StorePackageNode::class)]
#[UsesClass(\OCA\Learniq\Flow\FlowSubject::class)]
class StorePackageNodeTest extends TestCase {

	/**
	 * The node, its publication answering this body.
	 *
	 * @param array<string, mixed> $body    What publish() answers as body.
	 * @param int                  $publish How often publish() is expected.
	 *
	 * @return StorePackageNode
	 */
	private function node(array $body=[], int $publish=0): StorePackageNode {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('docent-07');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$publication = $this->createMock(CourseStorePublicationInterface::class);
		$publication->expects(self::exactly($publish))->method('publish')->willReturn(['body' => $body]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/' . $app . '/img/' . $image);

		return new StorePackageNode($publication, $session, $l10n, $urls);
	}//end node()

	/**
	 * The node names itself, translated, with the upload icon, for admin and personal flows.
	 *
	 * @return void
	 */
	public function testThePaletteMetadata(): void {
		$node = $this->node();

		self::assertSame('learniq.store-package', $node->getId());
		self::assertSame('nl:Publish a course to the store', $node->getDisplayName());
		self::assertSame("nl:Share the course in the course store, after the sharing checks, with the publisher's two confirmations.", $node->getDescription());
		self::assertSame('/core/img/actions/upload.svg', $node->getIcon());
		self::assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN));
		self::assertTrue($node->isAvailableForScope(IManager::SCOPE_USER));
		self::assertFalse($node->isAvailableForScope(99));

		$node->validateConfig(['anything' => true]);
	}//end testThePaletteMetadata()

	/**
	 * An item without an id fails the step before anything is published.
	 *
	 * @return void
	 */
	public function testAnItemWithoutACourseFails(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The item names no course.');

		$this->node()->execute(new FlowNodeCall(items: [['json' => ['title' => 'Rekenen']]]));
	}//end testAnItemWithoutACourseFails()

	/**
	 * An error without named blockers is the reason as is; an unsupported store has its own sentence.
	 *
	 * @return void
	 */
	public function testTheReasonOfAnErrorOrAnUnsupportedStore(): void {
		$call = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'course-1']]]]);

		try {
			$this->node(['outcome' => 'failed', 'error' => 'The store is down.', 'blockers' => [['code' => 'x'], 'loose']], 1)->execute($call);
			self::fail('Expected the step to refuse.');
		} catch (FlowStepRefusedException $e) {
			self::assertSame('The store is down.', $e->getMessage());
			self::assertSame(['outcome' => StorePackageNode::SHARING_BLOCKED, 'blockers' => [['code' => 'x']]], $e->getDetails());
		}

		try {
			$this->node(['outcome' => CourseStorePublisherInterface::OUTCOME_NOT_SUPPORTED], 1)->execute($call);
			self::fail('Expected the step to refuse.');
		} catch (FlowStepRefusedException $e) {
			self::assertSame('This OpenRegister cannot publish to the course store.', $e->getMessage());
			self::assertSame(['outcome' => CourseStorePublisherInterface::OUTCOME_NOT_SUPPORTED], $e->getDetails());
		}
	}//end testTheReasonOfAnErrorOrAnUnsupportedStore()
}//end class
