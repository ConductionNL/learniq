<?php

/**
 * Test stub of OpenRegister's RegisterFlowNodesEvent: hands each node to the registry it is built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\Event;

/**
 * Mirrors OpenRegister's constructor and `registerNode()`.
 */
class RegisterFlowNodesEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param FlowNodeRegistry $registry The registry the nodes go to.
	 */
	public function __construct(
		private readonly FlowNodeRegistry $registry,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Contribute a node type.
	 *
	 * @param IFlowNode $node The node type.
	 *
	 * @return void
	 */
	public function registerNode(IFlowNode $node): void {
		$this->registry->register(node: $node);
	}//end registerNode()
}//end class
