<?php

/**
 * Test stub of OpenRegister's flow step refusal with details (openregister action-refusal-carries-details).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use RuntimeException;
use Throwable;

/**
 * A flow step that refuses, with details a caller can list.
 */
class FlowStepRefusedException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string               $message  The sentence the caller reads.
	 * @param array<string, mixed> $details  JSON-safe details of the refusal.
	 * @param Throwable|null       $previous Previous exception.
	 */
	public function __construct(string $message, private readonly array $details=[], ?Throwable $previous=null) {
		parent::__construct(message: $message, code: 422, previous: $previous);
	}

	/**
	 * The refusal's details.
	 *
	 * @return array<string, mixed>
	 */
	public function getDetails(): array {
		return $this->details;
	}
}
