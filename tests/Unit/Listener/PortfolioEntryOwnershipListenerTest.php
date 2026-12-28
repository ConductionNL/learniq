<?php

/**
 * Unit tests for PortfolioEntryOwnershipListener.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-a-learner-runs-the-transitions-on-their-own-rows
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\PortfolioEntryOwnershipListener;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Who may write a portfolio entry, at its edges.
 */
#[CoversClass(\OCA\Learniq\Listener\PortfolioEntryOwnershipListener::class)]
#[UsesClass(\OCA\Learniq\Listener\WrittenObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Listener\ListenerReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Listener\ListenerObjectAccess::class)]
class PortfolioEntryOwnershipListenerTest extends TestCase {

	/**
	 * The listener for a signed-in learner in the given groups, over the given portfolio.
	 *
	 * @param array<int, string>         $groups    The caller's groups.
	 * @param array<string, mixed>|null  $portfolio The stored portfolio, or null.
	 * @param bool                       $resolves  Whether the schema can be resolved.
	 *
	 * @return PortfolioEntryOwnershipListener
	 */
	private function listener(array $groups=[], ?array $portfolio=null, bool $resolves=true): PortfolioEntryOwnershipListener {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		if ($resolves === true) {
			$resolver->method('guardSchemaSlug')->willReturnCallback(static fn ($entity): string => (string) $entity->getSchema());
		} else {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('schema gone'));
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => in_array($group, $groups, true)
		);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($portfolio === null ? null : OrEntityFactory::make($portfolio, 'portfolio'));

		return new PortfolioEntryOwnershipListener($resolver, $session, $groupManager, $objects, $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * Whether the listener refused this entry write.
	 *
	 * @param PortfolioEntryOwnershipListener $listener The listener.
	 * @param array<string, mixed>            $entry    The entry.
	 *
	 * @return bool
	 */
	private static function refused(PortfolioEntryOwnershipListener $listener, array $entry): bool {
		$event = new ObjectCreatingEvent(OrEntityFactory::make($entry, 'portfolio-entry'));
		$listener->handle($event);

		return $event->isPropagationStopped();
	}//end refused()

	/**
	 * Staff add evidence on a learner's behalf; an unresolvable schema is never refused.
	 *
	 * @return void
	 */
	public function testStaffAndUnknownSchemasPass(): void {
		$entry = ['learnerId' => 'bob', 'portfolioId' => 'pf-bob'];

		self::assertFalse(self::refused($this->listener(groups: ['team-leads']), $entry));
		self::assertFalse(self::refused($this->listener(resolves: false), $entry));
		self::assertTrue(self::refused($this->listener(), $entry));

		$otherSchema = new ObjectCreatingEvent(OrEntityFactory::make($entry, 'portfolio'));
		$this->listener()->handle($otherSchema);
		self::assertFalse($otherSchema->isPropagationStopped(), 'another schema is not policed');
	}//end testStaffAndUnknownSchemasPass()

	/**
	 * A learner's own entry is refused when its portfolio cannot be named or read as hers.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAReadablePortfolioIsRefused(): void {
		self::assertTrue(self::refused($this->listener(), ['learnerId' => 'alice']));
		self::assertTrue(self::refused($this->listener(), ['learnerId' => 'alice', 'portfolioId' => 42]));
		self::assertTrue(self::refused($this->listener(portfolio: null), ['learnerId' => 'alice', 'portfolioId' => 'pf-gone']));
		self::assertTrue(self::refused($this->listener(portfolio: ['id' => 'pf-1']), ['learnerId' => 'alice', 'portfolioId' => 'pf-1']));
		self::assertFalse(
			self::refused($this->listener(portfolio: ['id' => 'pf-1', 'learnerId' => 'alice']), ['learnerId' => 'alice', 'portfolioId' => 'pf-1'])
		);
	}//end testAnEntryWithoutAReadablePortfolioIsRefused()

	/**
	 * A post-write event is not policed.
	 *
	 * @return void
	 */
	public function testAPostWriteEventIsIgnored(): void {
		$event = new ObjectCreatedEvent(OrEntityFactory::make(['learnerId' => 'bob'], 'portfolio-entry'));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAPostWriteEventIsIgnored()
}//end class
