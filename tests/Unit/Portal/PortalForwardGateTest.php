<?php

/**
 * Learniq PortalForwardGate unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assessment/spec.md#requirement-portal-test-requests-are-accepted-only-from-portaliqs-signed-forward
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Portal\PortalAdmission;
use OCA\Learniq\Portal\PortalForwardGate;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The gate admits only a verified forward for the right audience with a subject.
 */
class PortalForwardGateTest extends TestCase {

	/**
	 * A gate over a request with the given header and params.
	 *
	 * @param array|null $claims The verifier's answer.
	 * @param array      $params The request params.
	 *
	 * @return PortalForwardGate
	 */
	private function gate(?array $claims, array $params): PortalForwardGate {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => $name === PortalAssertionVerifierInterface::HEADER ? 'signed.jwt' : ''
		);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->with('signed.jwt')->willReturn($claims);

		return new PortalForwardGate(verifier: $verifier, request: $request);
	}//end gate()

	/**
	 * An unverified forward is 401 and throttled.
	 *
	 * @return void
	 */
	public function testAnUnverifiedForwardIsUnauthorizedAndThrottled(): void {
		$answer = $this->gate(claims: null, params: ['learnerId' => 'l1'])->admit(audience: 'learner', subjectParam: 'learnerId');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $answer);
		$this->assertSame(expected: 401, actual: $answer->getStatus());
		$this->assertSame(expected: ['error' => 'unauthorized'], actual: $answer->getData());
		$this->assertSame(expected: ['action' => 'learniq_portal_assertion'], actual: $answer->getThrottleMetadata());
		$this->assertTrue(condition: $answer->isThrottled());
	}//end testAnUnverifiedForwardIsUnauthorizedAndThrottled()

	/**
	 * Another audience, a missing subject or a non-string subject is 403.
	 *
	 * @return void
	 */
	public function testTheWrongAudienceOrNoSubjectIsForbidden(): void {
		$cases = [
			[['audience' => 'parent'], ['learnerId' => 'l1']],
			[['audience' => 'learner'], []],
			[['audience' => 'learner'], ['learnerId' => '   ']],
			[['audience' => 'learner'], ['learnerId' => ['l1']]],
			[[], ['learnerId' => 'l1']],
		];
		foreach ($cases as [$claims, $params]) {
			$answer = $this->gate(claims: $claims, params: $params)->admit(audience: 'learner', subjectParam: 'learnerId');
			$this->assertInstanceOf(expected: JSONResponse::class, actual: $answer);
			$this->assertSame(expected: 403, actual: $answer->getStatus());
			$this->assertSame(expected: ['error' => 'forbidden'], actual: $answer->getData());
		}
	}//end testTheWrongAudienceOrNoSubjectIsForbidden()

	/**
	 * A verified forward for the audience admits the trimmed subject with its claims.
	 *
	 * @return void
	 */
	public function testAVerifiedForwardAdmitsTheTrimmedSubject(): void {
		$claims = ['audience' => 'learner', 'trust' => 'substantial'];
		$answer = $this->gate(claims: $claims, params: ['learnerId' => ' l1 '])->admit(audience: 'learner', subjectParam: 'learnerId');

		$this->assertInstanceOf(expected: PortalAdmission::class, actual: $answer);
		$this->assertSame(expected: 'l1', actual: $answer->subject);
		$this->assertSame(expected: $claims, actual: $answer->claims);
	}//end testAVerifiedForwardAdmitsTheTrimmedSubject()
}//end class
