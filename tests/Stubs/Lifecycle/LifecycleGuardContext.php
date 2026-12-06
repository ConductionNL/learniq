<?php

/**
 * Test stub for OCA\OpenRegister\Lifecycle\LifecycleGuardContext.
 *
 * The real one lives in openregister/lib/Lifecycle/LifecycleGuardContext.php.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Stub for LifecycleGuardContext: what a transition guard sees.
 */
final class LifecycleGuardContext {

	/**
	 * Constructor.
	 *
	 * @param array        $object The incoming payload.
	 * @param ObjectEntity $stored The object as stored before this write.
	 * @param string       $action The transition action.
	 * @param string       $userId The caller's uid.
	 */
	public function __construct(
		public readonly array $object,
		public readonly ObjectEntity $stored,
		public readonly string $action,
		public readonly string $userId,
	) {
	}//end __construct()

	/**
	 * The stored object's uuid.
	 *
	 * @return string
	 */
	public function uuid(): string {
		return (string)$this->stored->getUuid();
	}//end uuid()

	/**
	 * The stored object's data.
	 *
	 * @return array
	 */
	public function storedData(): array {
		return ($this->stored->getObject() ?? []);
	}//end storedData()
}//end class
