<?php

/**
 * Tests for PortalApplicationController.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\PortalApplicationController;
use OCA\Learniq\Portal\PortalAssertionVerifier;
use OCA\Learniq\Service\Portal\PortalApplicationSubmission;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The receiver passes only a verified, signed-in applicant's whitelisted form on.
 */
class PortalApplicationControllerTest extends TestCase {

	private const SECRET = 'a-test-secret-of-sufficient-length';

	private const SUBJECT = 'portal-subject-42';

	/**
	 * What the submission service was called with.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * A signed portal assertion.
	 *
	 * @param array<string, mixed> $claims Extra claims.
	 *
	 * @return string
	 */
	private static function assertion(array $claims): string {
		$encode = static fn (array $part): string => rtrim(strtr(base64_encode((string)json_encode($part)), '+/', '-_'), '=');
		$head = $encode(['alg' => 'HS256', 'typ' => 'JWT']);
		$body = $encode(
			array_merge(
				['iss' => 'portaliq', 'use' => 'assertion', 'iat' => time(), 'exp' => (time() + 60), 'sub' => self::SUBJECT],
				$claims
			)
		);
		$signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $head . '.' . $body, self::SECRET, true)), '+/', '-_'), '=');

		return $head . '.' . $body . '.' . $signature;
	}//end assertion()

	/**
	 * The controller over a recording submission service.
	 *
	 * @param string               $jwt    The assertion header.
	 * @param array<string, mixed> $params The request parameters.
	 * @param bool                 $throws Whether the service throws.
	 *
	 * @return PortalApplicationController
	 */
	private function controller(string $jwt, array $params, bool $throws=false): PortalApplicationController {
		$this->calls = [];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturn($jwt);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default=null) => ($params[$key] ?? $default));

		$applications = $this->createMock(originalClassName: PortalApplicationSubmission::class);
		$applications->method('submit')->willReturnCallback(
			function (array $claims, array $body) use ($throws): PortalOutcome {
				$this->calls[] = ['claims' => $claims, 'body' => $body];
				if ($throws === true) {
					throw new RuntimeException('SQLSTATE secret');
				}

				return new PortalOutcome(status: 201, body: ['applicationId' => 'application-uuid-1', 'state' => 'submitted']);
			}
		);

		return new PortalApplicationController(
			request: $request,
			verifier: new PortalAssertionVerifier(secretOverride: self::SECRET),
			applications: $applications,
			logger: new NullLogger()
		);
	}//end controller()

	/**
	 * A guardian's assertion reaches the service with the signed subject and only the form's fields.
	 *
	 * @return void
	 */
	public function testASignedInGuardianApplies(): void {
		$jwt = self::assertion(claims: ['audience' => 'parent', 'trust' => 'substantial', 'organisation' => 'vaartveld']);
		$response = $this->controller(
			jwt: $jwt,
			params: ['applicantGivenName' => 'Noor', 'applicantSubjectRef' => 'forged', 'lifecycle' => 'placed']
		)->submit();

		self::assertSame(expected: 201, actual: $response->getStatus());
		self::assertSame(expected: self::SUBJECT, actual: $this->calls[0]['claims']['sub']);
		self::assertSame(expected: 'vaartveld', actual: $this->calls[0]['claims']['organisation']);
		self::assertSame(expected: ['applicantGivenName' => 'Noor'], actual: $this->calls[0]['body']);
	}//end testASignedInGuardianApplies()

	/**
	 * No or a forged assertion answers 401 and is counted by the throttle.
	 *
	 * @return void
	 */
	public function testWithoutAValidAssertionNothingIsStored(): void {
		$response = $this->controller(jwt: 'not.a.jwt', params: ['applicantGivenName' => 'Noor'])->submit();

		self::assertSame(expected: 401, actual: $response->getStatus());
		self::assertNotSame(expected: [], actual: $response->getThrottleMetadata());
		self::assertSame(expected: [], actual: $this->calls);
	}//end testWithoutAValidAssertionNothingIsStored()

	/**
	 * Another audience answers 403.
	 *
	 * @return void
	 */
	public function testOtherAudiencesMayNotApply(): void {
		$student = $this->controller(jwt: self::assertion(claims: ['audience' => 'student']), params: [])->submit();
		$anonymous = $this->controller(jwt: self::assertion(claims: ['audience' => 'anonymous']), params: [])->submit();

		self::assertSame(expected: [403, 403], actual: [$student->getStatus(), $anonymous->getStatus()]);
		self::assertSame(expected: [], actual: $this->calls);
	}//end testOtherAudiencesMayNotApply()

	/**
	 * A failure behind the service answers 502 without its message.
	 *
	 * @return void
	 */
	public function testAFailureLeaksNothing(): void {
		$response = $this->controller(jwt: self::assertion(claims: ['audience' => 'parent']), params: [], throws: true)->submit();

		self::assertSame(expected: 502, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'downstream_error'], actual: $response->getData());
	}//end testAFailureLeaksNothing()
}//end class
