<?php

/**
 * Learniq flow node listener tests.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Flow\IssueCredentialNode;
use OCA\Learniq\Flow\StorePackageNode;
use OCA\Learniq\Listener\LearniqFlowNodeListener;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Learniq contributes its flow nodes to OpenRegister, and one node that cannot
 * be built does not keep the other out.
 */
#[CoversClass(\OCA\Learniq\Listener\LearniqFlowNodeListener::class)]
class LearniqFlowNodeListenerTest extends TestCase {

	/**
	 * A container that builds each class from the map, or throws for one that is not in it.
	 *
	 * @param array<string, IFlowNode> $built The nodes it can build, by class.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $built): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($built): IFlowNode {
				if (isset($built[$class]) === false) {
					throw new RuntimeException('cannot build ' . $class);
				}

				return $built[$class];
			}
		);

		return $container;
	}//end container()

	/**
	 * Both nodes are registered, in the listed order.
	 *
	 * @return void
	 */
	public function testBothNodesAreRegistered(): void {
		$store  = $this->createMock(IFlowNode::class);
		$issue  = $this->createMock(IFlowNode::class);
		$seen   = [];
		$event  = $this->createMock(RegisterFlowNodesEvent::class);
		$event->method('registerNode')->willReturnCallback(
			static function (IFlowNode $node) use (&$seen): void {
				$seen[] = $node;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$listener = new LearniqFlowNodeListener(
			container: $this->container(built: [StorePackageNode::class => $store, IssueCredentialNode::class => $issue]),
			logger: $logger
		);
		$listener->handle($event);

		$this->assertSame([$store, $issue], $seen);
	}//end testBothNodesAreRegistered()

	/**
	 * A node that cannot be built is logged and skipped; the other is still registered.
	 *
	 * @return void
	 */
	public function testANodeThatCannotBeBuiltIsLoggedAndSkipped(): void {
		$issue = $this->createMock(IFlowNode::class);
		$seen  = [];
		$event = $this->createMock(RegisterFlowNodesEvent::class);
		$event->method('registerNode')->willReturnCallback(
			static function (IFlowNode $node) use (&$seen): void {
				$seen[] = $node;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('is not registered'),
			$this->callback(static fn (array $context): bool => $context['node'] === StorePackageNode::class && $context['error'] === 'cannot build ' . StorePackageNode::class)
		);

		$listener = new LearniqFlowNodeListener(
			container: $this->container(built: [IssueCredentialNode::class => $issue]),
			logger: $logger
		);
		$listener->handle($event);

		$this->assertSame([$issue], $seen);
	}//end testANodeThatCannotBeBuiltIsLoggedAndSkipped()

	/**
	 * Any other event builds nothing.
	 *
	 * @return void
	 */
	public function testAnotherEventBuildsNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		(new LearniqFlowNodeListener(container: $container, logger: $this->createMock(LoggerInterface::class)))->handle(new Event());
	}//end testAnotherEventBuildsNothing()

	/**
	 * The event is named by string, and it names the event class.
	 *
	 * @return void
	 */
	public function testTheEventNameIsOpenRegistersNodeEvent(): void {
		$this->assertSame(RegisterFlowNodesEvent::class, LearniqFlowNodeListener::EVENT);
		$this->assertSame([StorePackageNode::class, IssueCredentialNode::class], LearniqFlowNodeListener::NODES);
	}//end testTheEventNameIsOpenRegistersNodeEvent()
}//end class
