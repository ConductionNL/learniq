<?php

/**
 * Minimal DeferredEntryStore stub for Learniq static analysis and unit tests.
 *
 * Mirrors the public surface of openregister's
 * lib/Service/Deferral/DeferredEntryStore.php. Where OpenRegister is loaded,
 * the real class wins and this file is never read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

/**
 * Store of deferred entries too large to travel as job arguments.
 */
class DeferredEntryStore {

	/**
	 * Park an oversized entry and return the stub the job carries instead.
	 *
	 * @param array<string, mixed> $entry The entry as it was deferred.
	 *
	 * @return array<string, string> The stub.
	 */
	public function put(array $entry): array {
		return [];
	}//end put()

	/**
	 * Take a parked entry back by its stub.
	 *
	 * @param array<string, mixed> $stub The stub the job carried.
	 *
	 * @return array<string, mixed>|null
	 */
	public function take(array $stub): ?array {
		return null;
	}//end take()
}//end class
