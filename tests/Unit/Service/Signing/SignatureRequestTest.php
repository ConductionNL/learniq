<?php

/**
 * Signature request tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Signing
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Signing;

use Error;
use OCA\Learniq\Service\Signing\SignatureRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a signer asks to sign reaches the signing service unchanged and cannot
 * be altered on the way.
 */
#[CoversClass(SignatureRequest::class)]
class SignatureRequestTest extends TestCase {

	/**
	 * The subject, record, role and capture are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsWhatTheSignerAskedToSign(): void {
		$capture = ['mode' => 'typed', 'value' => 'A. Teacher', 'affirmed' => true];

		$request = new SignatureRequest(
			subject: 'learning-plan',
			id: '5c3b1c1e-0000-4000-8000-000000000001',
			role: 'mentor',
			capture: $capture
		);

		$this->assertSame('learning-plan', $request->subject);
		$this->assertSame('5c3b1c1e-0000-4000-8000-000000000001', $request->id);
		$this->assertSame('mentor', $request->role);
		$this->assertSame($capture, $request->capture);
	}//end testKeepsWhatTheSignerAskedToSign()

	/**
	 * An empty role stays empty, so the service takes the first role the signer holds.
	 *
	 * @return void
	 */
	public function testAnEmptyRoleIsNotFilledIn(): void {
		$request = new SignatureRequest(subject: 'placement-agreement', id: 'x', role: '', capture: []);

		$this->assertSame('', $request->role);
		$this->assertSame([], $request->capture);
	}//end testAnEmptyRoleIsNotFilledIn()

	/**
	 * A request is read-only, so a later step cannot change the role it signs in.
	 *
	 * @return void
	 */
	public function testARequestCannotBeChanged(): void {
		$request = new SignatureRequest(subject: 'learning-plan', id: 'x', role: 'mentor', capture: []);

		$this->expectException(Error::class);
		// @phpstan-ignore-next-line assign.readOnlyProperty
		$request->role = 'admin';
	}//end testARequestCannotBeChanged()
}//end class
