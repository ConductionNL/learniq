<?php

/**
 * Test stub of OpenRegister's FlowNodeRegistry: records the nodes registered in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Mirrors OpenRegister's `register()`, the method RegisterFlowNodesEvent hands nodes to.
 */
class FlowNodeRegistry {
	/**
	 * The registered nodes.
	 *
	 * @var list<IFlowNode>
	 */
	public array $nodes = [];

	/**
	 * Register a node type.
	 *
	 * @param IFlowNode $node The node type.
	 *
	 * @return void
	 */
	public function register(IFlowNode $node): void {
		$this->nodes[] = $node;
	}//end register()
}//end class
