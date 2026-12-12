<?php

/**
 * Test stub of OpenRegister's RegisterFlowNodesEvent: records the nodes registered on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\Event;

/**
 * Mirrors OpenRegister's `registerNode()`.
 */
class RegisterFlowNodesEvent extends Event {
	/**
	 * The registered nodes.
	 *
	 * @var list<IFlowNode>
	 */
	public array $nodes = [];

	/**
	 * Contribute a node type.
	 *
	 * @param IFlowNode $node The node type.
	 *
	 * @return void
	 */
	public function registerNode(IFlowNode $node): void {
		$this->nodes[] = $node;
	}//end registerNode()
}//end class
