<?php

/**
 * Test stub of OpenRegister's IFlowNode (the metadata half of a flow node).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Mirrors OpenRegister's interface signatures.
 */
interface IFlowNode {
	/**
	 * @return string
	 */
	public function getId(): string;

	/**
	 * @return string
	 */
	public function getDisplayName(): string;

	/**
	 * @return string
	 */
	public function getDescription(): string;

	/**
	 * @return string
	 */
	public function getIcon(): string;

	/**
	 * @param int $scope The workflow scope.
	 *
	 * @return bool
	 */
	public function isAvailableForScope(int $scope): bool;

	/**
	 * @param array $config The step's configuration.
	 *
	 * @return void
	 */
	public function validateConfig(array $config): void;
}//end interface
