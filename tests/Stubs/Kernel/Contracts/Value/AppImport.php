<?php

/**
 * Stub of OpenRegister's import value object (openregister#16550), for psalm and the unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The app, its configuration data, the version it ships and whether the import is forced.
 */
final class AppImport {

	/**
	 * Constructor.
	 *
	 * @param string               $appId   The importing app.
	 * @param array<string, mixed> $data    The configuration data.
	 * @param string               $version The configuration version.
	 * @param bool                 $force   Whether to import regardless of version.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $data,
		public readonly string $version,
		public readonly bool $force,
	) {
	}
}
