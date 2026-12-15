<?php

/**
 * Learniq Flow Node Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contributes learniq's flow nodes when OpenRegister asks for them
 * (`RegisterFlowNodesEvent`): `learniq.store-package` and
 * `learniq.issue-credential`, the steps of the declared `publish` and `sign`
 * actions. A node that cannot be built is logged and skipped, so one broken
 * node never empties the palette, and learniq boots without OpenRegister's
 * flow classes: the event is named by string and only OpenRegister fires it.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Flow\IssueCredentialNode;
use OCA\Learniq\Flow\StorePackageNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers learniq's flow nodes on OpenRegister's node registry.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */
class LearniqFlowNodeListener implements IEventListener {

	/**
	 * The event OpenRegister dispatches, by name so learniq loads without it.
	 */
	public const EVENT = 'OCA\\OpenRegister\\Service\\Flow\\RegisterFlowNodesEvent';

	/**
	 * The node classes learniq contributes.
	 *
	 * @var list<class-string>
	 */
	public const NODES = [
		StorePackageNode::class,
		IssueCredentialNode::class,
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Builds each node with its services.
	 * @param LoggerInterface    $logger    Records a node that cannot be built.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Register every node that can be built.
	 *
	 * @param Event $event The node registration event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		// An instanceof check never autoloads, so this stays false (not fatal) when
		// OpenRegister is absent.
		if (($event instanceof RegisterFlowNodesEvent) === false) {
			return;
		}

		foreach (self::NODES as $class) {
			try {
				$event->registerNode($this->container->get($class));
			} catch (Throwable $e) {
				$this->logger->warning(
					message: 'Learniq: flow node {node} is not registered: {error}',
					context: ['node' => $class, 'error' => $e->getMessage(), 'exception' => $e]
				);
			}
		}
	}//end handle()
}//end class
