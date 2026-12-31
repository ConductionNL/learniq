<?php

/**
 * Unit tests for SessionChangeRequest, the session and the action SessionChangeGuard judges.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/timetabling/spec.md#requirement-substitution-and-cancellation-require-a-reason-and-are-gated-by-sessionchangeguard
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\SessionChangeRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SessionChangeRequest.
 */
#[CoversClass(SessionChangeRequest::class)]
class SessionChangeRequestTest extends TestCase {

	/**
	 * The request carries the session and the action exactly as given.
	 *
	 * @return void
	 */
	public function testItCarriesTheSessionAndTheAction(): void {
		$session = ['id' => 's-1', 'status' => 'cancelled', 'reason' => 'Teacher ill'];

		$change = new SessionChangeRequest(object: $session, action: 'cancel');

		$this->assertSame(expected: $session, actual: $change->object);
		$this->assertSame(expected: 'cancel', actual: $change->action);
	}//end testItCarriesTheSessionAndTheAction()

	/**
	 * An empty session and action are kept as they are, for the guard to refuse.
	 *
	 * @return void
	 */
	public function testAnEmptySessionAndActionAreKept(): void {
		$change = new SessionChangeRequest(object: [], action: '');

		$this->assertSame(expected: [], actual: $change->object);
		$this->assertSame(expected: '', actual: $change->action);
	}//end testAnEmptySessionAndActionAreKept()
}//end class
