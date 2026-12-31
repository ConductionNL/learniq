<?php

/**
 * Unit tests for CredentialVerifyController.
 *
 * Verifies the public /api/credentials/{id}/verify endpoint behaviour,
 * covering route-wiring (#174) and JWS proof validation (C1).
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Controller\CredentialVerifyController;
use OCA\Learniq\Controller\PublicCredentialRead;
use OCA\Learniq\Service\JwsProofVerifier;
use OCA\Learniq\Service\KeyManagementService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use RuntimeException;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CredentialVerifyController::verify() — fixes #174 + C1 JWS verify.
 *
 * The route credentialVerify#verify must resolve to this controller. These
 * tests confirm the controller behaves correctly for every credential state,
 * meaning any 500 caused by wrong-controller wiring is now a test failure.
 */
class CredentialVerifyControllerTest extends TestCase {
	/**
	 * The controller under test.
	 *
	 * @var CredentialVerifyController
	 */
	private CredentialVerifyController $controller;

	/**
	 * ObjectService mock.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * KeyManagementService mock.
	 *
	 * @var KeyManagementService&MockObject
	 */
	private KeyManagementService&MockObject $keyManagementService;

	/**
	 * Brute-force throttler mock — held so the tests can assert WHICH
	 * failure shapes register an attempt and which deliberately do not.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler&MockObject $throttler;

	/**
	 * RSA test private key PEM.
	 *
	 * @var string
	 */
	private string $privateKeyPem = '';

	/**
	 * RSA test public key PEM.
	 *
	 * @var string
	 */
	private string $publicKeyPem = '';

	/**
	 * Set up the controller under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// Generate a fresh RSA keypair for tests that need real JWS verification.
		$resource = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
		$privateKeyPem = '';
		openssl_pkey_export($resource, $privateKeyPem);
		$this->privateKeyPem = $privateKeyPem;
		$details = openssl_pkey_get_details($resource);
		$this->publicKeyPem = $details['key'];

		$this->objectService = $this->createMock(ObjectService::class);
		$this->keyManagementService = $this->createMock(KeyManagementService::class);
		$this->throttler = $this->createMock(IThrottler::class);

		$this->controller = new CredentialVerifyController(
			request: $this->createMock(IRequest::class),
			credentials: new PublicCredentialRead(objectService: $this->objectService),
			proofs: new JwsProofVerifier($this->keyManagementService),
			throttler: $this->throttler,
			logger: $this->createMock(LoggerInterface::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
		);
	}//end setUp()

	/**
	 * Create a stub ObjectEntity mock with the given serialized data.
	 *
	 * @param array<string,mixed> $data The data returned by jsonSerialize().
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function stubEntity(array $data): ObjectEntity&MockObject {
		$mock = $this->createMock(ObjectEntity::class);
		$mock->method('jsonSerialize')->willReturn($data);
		return $mock;
	}//end stubEntity()

	/**
	 * Build a valid compact JWS with detached payload (matching CredentialSigningService format).
	 *
	 * @param array<string,mixed> $payloadToSign The OB3 payload (without proof).
	 * @param string $kid Key fingerprint for the header.
	 *
	 * @return string Compact JWS string.
	 */
	private function buildValidJws(array $payloadToSign, string $kid): string {
		$headerJson = (string)json_encode(['alg' => 'RS256', 'b64' => false, 'crit' => ['b64'], 'kid' => $kid]);
		$headerB64 = rtrim(strtr(base64_encode($headerJson), '+/', '-_'), '=');
		// H6: sort keys recursively to match CredentialSigningService::canonicalisePayload.
		$canonicalised = (string)json_encode($this->sortKeysRecursive(data: $payloadToSign), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$signingInput = $headerB64 . '.' . $canonicalised;

		$signature = '';
		openssl_sign($signingInput, $signature, $this->privateKeyPem, OPENSSL_ALGO_SHA256);
		$sigB64 = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

		return $headerB64 . '..' . $sigB64;
	}//end buildValidJws()

	/**
	 * Recursively sort array keys (RFC 8785 JCS) — mirrors CredentialSigningService::canonicalisePayload.
	 *
	 * @param array<string,mixed> $data The array to sort.
	 *
	 * @return array<string,mixed> Sorted copy.
	 */
	private function sortKeysRecursive(array $data): array {
		$isObject = count(array_filter(array_keys($data), 'is_string')) > 0;
		if ($isObject === true) {
			ksort($data, SORT_STRING);
		}

		foreach ($data as $key => $value) {
			if (is_array($value) === true) {
				$data[$key] = $this->sortKeysRecursive(data: $value);
			}
		}

		return $data;
	}//end sortKeysRecursive()

	/**
	 * A valid, issued, non-expired credential with a valid JWS returns {valid:true} with 200.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-an-employer-checks-a-valid-certificate
	 */
	public function testVerifyReturnsValidForIssuedNonExpiredCredential(): void {
		$kid = substr(hash('sha256', $this->publicKeyPem), 0, 32);
		$payload = [
			'@context' => ['https://www.w3.org/2018/credentials/v1'],
			'type' => ['VerifiableCredential'],
			'credentialSubject' => ['id' => 'urn:learniq:learner:learner-42'],
		];
		$jws = $this->buildValidJws(payloadToSign: $payload, kid: $kid);

		$this->keyManagementService
			->method('resolvePublicKeyByFingerprint')
			->willReturn($this->publicKeyPem);

		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'issued',
				'isExpired' => false,
				'issuedAt' => '2026-01-01T00:00:00+00:00',
				'expiresAt' => '2027-01-01T00:00:00+00:00',
				'issuedBy' => 'Test School',
				'tenant_id' => 'tenant-1',
				'openbadges3Payload' => array_merge($payload, ['proof' => ['type' => 'DataIntegrityProof', 'jws' => $jws]]),
			]));

		$response = $this->controller->verify('cred-uuid-001');

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(200, $response->getStatus());

		$data = $response->getData();
		self::assertTrue($data['valid']);
		self::assertSame('Test School', $data['issuerName']);
		self::assertSame('2026-01-01T00:00:00+00:00', $data['issuedAt']);
	}//end testVerifyReturnsValidForIssuedNonExpiredCredential()

	/**
	 * An expired credential (isExpired = true) returns {valid:false}.
	 *
	 * @return void
	 */
	public function testVerifyReturnsFalseForExpiredCredential(): void {
		$kid = substr(hash('sha256', $this->publicKeyPem), 0, 32);
		$payload = ['@context' => ['https://www.w3.org/2018/credentials/v1']];
		$jws = $this->buildValidJws(payloadToSign: $payload, kid: $kid);

		$this->keyManagementService->method('resolvePublicKeyByFingerprint')->willReturn($this->publicKeyPem);

		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'issued',
				'isExpired' => true,
				'issuedAt' => '2025-01-01T00:00:00+00:00',
				'expiresAt' => '2026-01-01T00:00:00+00:00',
				'issuedBy' => 'Test School',
				'tenant_id' => 'tenant-1',
				'openbadges3Payload' => array_merge($payload, ['proof' => ['jws' => $jws]]),
			]));

		$response = $this->controller->verify('cred-uuid-002');

		$data = $response->getData();
		self::assertFalse($data['valid']);
	}//end testVerifyReturnsFalseForExpiredCredential()

	/**
	 * A revoked credential returns {valid:false, revokedAt, revocationReason}.
	 *
	 * @return void
	 */
	public function testVerifyReturnsRevocationDataForRevokedCredential(): void {
		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'revoked',
				'updatedAt' => '2026-03-15T10:00:00+00:00',
				'revocationReason' => 'Learner failed re-assessment',
			]));

		$response = $this->controller->verify('cred-uuid-003');

		$data = $response->getData();
		self::assertFalse($data['valid']);
		self::assertArrayHasKey('revokedAt', $data);
		self::assertArrayHasKey('revocationReason', $data);
		self::assertSame('2026-03-15T10:00:00+00:00', $data['revokedAt']);
	}//end testVerifyReturnsRevocationDataForRevokedCredential()

	/**
	 * A revoked credential read from OpenRegister dates the revoke from its metadata.
	 *
	 * The serialised object carries no `updatedAt` of its own; its last save
	 * is `@self.updated`.
	 *
	 * @return void
	 */
	public function testVerifyDatesTheRevokeFromTheObjectMetadata(): void {
		$this->objectService
			->method('find')
			->willReturn($this->stubEntity(data: [
				'lifecycle' => 'revoked',
				'revocationReason' => 'Issued for the wrong course',
				'@self' => ['updated' => '2026-12-14T03:52:00+00:00'],
			]));

		$data = $this->controller->verify(id: 'cred-uuid-004')->getData();
		self::assertSame(expected: '2026-12-14T03:52:00+00:00', actual: $data['revokedAt']);
	}//end testVerifyDatesTheRevokeFromTheObjectMetadata()

	/**
	 * An ambiguous id is answered as an unknown one: 404, and the guess is counted.
	 *
	 * @return void
	 */
	public function testVerifyTranslatesMultipleObjectsReturnedTo404AndThrottles(): void {
		$this->objectService->method('find')->willThrowException(new MultipleObjectsReturnedException('two credentials'));
		$this->throttler->expects(self::once())->method('registerAttempt');

		$response = $this->controller->verify('ambiguous');

		self::assertSame(404, $response->getStatus());
		self::assertSame(['valid' => false, 'error' => 'not_found'], $response->getData());
	}//end testVerifyTranslatesMultipleObjectsReturnedTo404AndThrottles()

	/**
	 * A credential that is neither issued nor revoked is answered with its dates and issuer, but not valid.
	 *
	 * @return void
	 */
	public function testVerifyAnswersANonIssuedCredentialAsNotValid(): void {
		$this->objectService->method('find')->willReturn($this->stubEntity([
			'lifecycle' => 'suspended',
			'issuedAt' => '2025-01-01T00:00:00+00:00',
			'issuedBy' => 'Test School',
		]));
		$this->throttler->expects(self::never())->method('registerAttempt');

		$response = $this->controller->verify('cred-uuid-009');

		self::assertSame(200, $response->getStatus());
		self::assertSame(
			['valid' => false, 'issuedAt' => '2025-01-01T00:00:00+00:00', 'expiresAt' => null, 'issuerName' => 'Test School'],
			$response->getData()
		);
	}//end testVerifyAnswersANonIssuedCredentialAsNotValid()

	/**
	 * A revoked credential without a recorded reason or date answers nulls for them, without checking a proof.
	 *
	 * @return void
	 */
	public function testVerifyAnswersARevokedCredentialWithoutDetails(): void {
		$this->objectService->method('find')->willReturn($this->stubEntity(['lifecycle' => 'revoked']));
		$this->keyManagementService->expects(self::never())->method('resolvePublicKeyByFingerprint');

		$response = $this->controller->verify('cred-uuid-010');

		self::assertSame(['valid' => false, 'revokedAt' => null, 'revocationReason' => null], $response->getData());
	}//end testVerifyAnswersARevokedCredentialWithoutDetails()

	/**
	 * A visitor has no session, so the one credential read runs without
	 * OpenRegister's RBAC and multitenancy: otherwise every certificate
	 * answers "not found" to everyone but staff.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
	 */
	public function testVerifyReadsTheCredentialWithoutRbacForASignedOutVisitor(): void {
		$this->objectService->expects($this->once())
			->method('find')
			->with(
				$this->equalTo(value: 'cred-uuid'),
				$this->anything(),
				$this->isFalse(),
				$this->isFalse()
			)
			->willReturn(null);

		$response = $this->controller->verify(id: 'cred-uuid');

		$this->assertSame(expected: 404, actual: $response->getStatus());
	}//end testVerifyReadsTheCredentialWithoutRbacForASignedOutVisitor()

	/**
	 * An unknown credential ID returns {valid:false} with HTTP 404.
	 *
	 * @return void
	 */
	public function testVerifyReturns404ForUnknownCredential(): void {
		$this->objectService->method('find')->willReturn(null);

		$response = $this->controller->verify('does-not-exist');

		self::assertSame(404, $response->getStatus());
		self::assertFalse($response->getData()['valid']);
		self::assertSame('not_found', $response->getData()['error']);
	}//end testVerifyReturns404ForUnknownCredential()

	/**
	 * Guessing ids: each unknown id answers 404 and is counted against the caller, and the 404 says nothing about any certificate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
	 * @spec   openspec/specs/certification/spec.md#scenario-guessing-ids-is-slowed-down
	 * @spec   openspec/specs/certification/spec.md#scenario-an-unknown-id-reveals-no-name
	 */
	public function testGuessingIdsAnswers404EachTimeAndCountsEveryGuess(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->throttler->expects(self::exactly(3))->method('registerAttempt');

		foreach (['guess-1', 'guess-2', 'guess-3'] as $guess) {
			$response = $this->controller->verify($guess);

			self::assertSame(404, $response->getStatus(), $guess);
			// The whole answer: no title, no holder name, no dates, no issuer.
			self::assertSame(['valid' => false, 'error' => 'not_found'], $response->getData(), $guess);
		}
	}//end testGuessingIdsAnswers404EachTimeAndCountsEveryGuess()

	/**
	 * ABSENCE ALSO ARRIVES AS AN EXCEPTION, NOT ONLY AS NULL.
	 *
	 * `ObjectService::find()` documents `@throws Exception If the object is
	 * not found`, and resolving the `learniq` register / `credential` schema
	 * slug raises DoesNotExistException on an install that never got them.
	 * Before this was caught, that path answered an anonymous caller with a
	 * framework HTTP 500 and a stack trace AND skipped the throttle
	 * registration — so the enumeration oracle this endpoint throttles was
	 * open on exactly those requests.
	 *
	 * @return void
	 */
	public function testVerifyTranslatesDoesNotExistExceptionTo404AndThrottles(): void {
		$this->objectService
			->method('find')
			->willThrowException(new DoesNotExistException('no such credential'));

		$this->throttler
			->expects(self::once())
			->method('registerAttempt');

		$response = $this->controller->verify('does-not-exist');

		self::assertSame(404, $response->getStatus());
		self::assertFalse($response->getData()['valid']);
		self::assertSame('not_found', $response->getData()['error']);
	}//end testVerifyTranslatesDoesNotExistExceptionTo404AndThrottles()

	/**
	 * A SERVER FAULT IS NOT AN ATTACKER'S GUESS.
	 *
	 * An unexpected failure in the lookup answers 500 with a generic
	 * envelope — never a stack trace — and deliberately does NOT register a
	 * throttle attempt: counting our own outage against the caller's IP
	 * would let a broken OpenRegister lock out every legitimate verifier.
	 *
	 * @return void
	 */
	public function testVerifyTranslatesUnexpectedFailureTo500WithoutThrottling(): void {
		$this->objectService
			->method('find')
			->willThrowException(new RuntimeException('database is on fire'));

		$this->throttler
			->expects(self::never())
			->method('registerAttempt');

		$response = $this->controller->verify('cred-uuid-500');

		self::assertSame(500, $response->getStatus());
		self::assertFalse($response->getData()['valid']);
		self::assertSame('verification_unavailable', $response->getData()['error']);
	}//end testVerifyTranslatesUnexpectedFailureTo500WithoutThrottling()

	/**
	 * C1: a credential with a tampered JWS returns valid:false + signature_invalid.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-someone-alters-the-signature-of-a-certificate
	 */
	public function testVerifyReturnsFalseForInvalidJwsSignature(): void {
		$kid = substr(hash('sha256', $this->publicKeyPem), 0, 32);
		// Build a JWS header referencing the known kid but with a garbage signature.
		$headerJson = (string)json_encode(['alg' => 'RS256', 'b64' => false, 'crit' => ['b64'], 'kid' => $kid]);
		$headerB64 = rtrim(strtr(base64_encode($headerJson), '+/', '-_'), '=');
		$tamperedJws = $headerB64 . '..' . rtrim(strtr(base64_encode(str_repeat('X', 256)), '+/', '-_'), '=');

		$this->keyManagementService
			->method('resolvePublicKeyByFingerprint')
			->willReturn($this->publicKeyPem);

		$payload = ['@context' => ['https://www.w3.org/2018/credentials/v1']];

		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'issued',
				'isExpired' => false,
				'issuedAt' => '2026-01-01T00:00:00+00:00',
				'tenant_id' => 'tenant-1',
				'openbadges3Payload' => array_merge($payload, ['proof' => ['jws' => $tamperedJws]]),
			]));

		$response = $this->controller->verify('cred-tampered');

		$data = $response->getData();
		self::assertFalse($data['valid']);
		self::assertSame('signature_invalid', $data['error']);
	}//end testVerifyReturnsFalseForInvalidJwsSignature()

	/**
	 * C1: a credential whose kid cannot be resolved returns valid:false + signature_invalid.
	 *
	 * @return void
	 */
	public function testVerifyReturnsFalseWhenKidNotResolved(): void {
		$kid = 'unknownfingerprint00000000000000';
		$headerJson = (string)json_encode(['alg' => 'RS256', 'b64' => false, 'kid' => $kid]);
		$headerB64 = rtrim(strtr(base64_encode($headerJson), '+/', '-_'), '=');
		$jws = $headerB64 . '..fakesig';

		$this->keyManagementService
			->method('resolvePublicKeyByFingerprint')
			->willReturn(null);

		$payload = ['@context' => ['https://www.w3.org/2018/credentials/v1']];

		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'issued',
				'isExpired' => false,
				'tenant_id' => 'tenant-1',
				'openbadges3Payload' => array_merge($payload, ['proof' => ['jws' => $jws]]),
			]));

		$response = $this->controller->verify('cred-no-key');

		$data = $response->getData();
		self::assertFalse($data['valid']);
		self::assertSame('signature_invalid', $data['error']);
	}//end testVerifyReturnsFalseWhenKidNotResolved()

	/**
	 * A credential without an openbadges3Payload (legacy pre-signing record) still returns valid:true.
	 *
	 * @return void
	 */
	public function testVerifyAcceptsLegacyCredentialWithoutProof(): void {
		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'issued',
				'isExpired' => false,
				'issuedAt' => '2025-01-01T00:00:00+00:00',
				'issuedBy' => 'Legacy School',
				'tenant_id' => 'tenant-1',
			]));

		$response = $this->controller->verify('cred-legacy');

		$data = $response->getData();
		self::assertTrue($data['valid']);
	}//end testVerifyAcceptsLegacyCredentialWithoutProof()
	/**
	 * A migrated certificate answers with where it came from and no signature
	 * check, even when it carries a payload whose proof would fail; nothing
	 * of who took it over or of the holder is shown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-someone-verifies-a-migrated-certificate
	 */
	public function testAMigratedCertificateAnswersWithItsMigrationFacts(): void {
		$this->keyManagementService->expects(self::never())->method('resolvePublicKeyByFingerprint');
		$this->objectService
			->method('find')
			->willReturn($this->stubEntity([
				'lifecycle' => 'issued',
				'isExpired' => false,
				'source' => 'migrated',
				'issuedAt' => '2023-03-01T00:00:00+00:00',
				'expiresAt' => '2028-03-01T00:00:00+00:00',
				'legacyNumber' => 'VCA-2023-0112',
				'legacyIssuer' => 'SSVV',
				'migratedAt' => '2026-11-13T10:00:00+00:00',
				'migratedBy' => 'hr-1',
				'learnerUserId' => 'jan',
				'tenant_id' => 'tenant-1',
				'openbadges3Payload' => ['proof' => ['jws' => 'garbage..sig']],
			]));

		$response = $this->controller->verify('cred-migrated');

		self::assertSame(200, $response->getStatus());
		self::assertSame(
			[
				'valid' => true,
				'issuedAt' => '2023-03-01T00:00:00+00:00',
				'expiresAt' => '2028-03-01T00:00:00+00:00',
				'issuerName' => 'SSVV',
				'migrated' => true,
				'issuedByLearniq' => false,
				'signatureChecked' => false,
				'legacyNumber' => 'VCA-2023-0112',
				'legacyIssuer' => 'SSVV',
				'migratedAt' => '2026-11-13T10:00:00+00:00',
			],
			$response->getData()
		);
	}//end testAMigratedCertificateAnswersWithItsMigrationFacts()

	/**
	 * An expired or revoked migrated certificate is not valid; a revoked one
	 * answers like any revoked certificate.
	 *
	 * @return void
	 */
	public function testAnExpiredOrRevokedMigratedCertificateIsNotValid(): void {
		$rows = [
			['lifecycle' => 'expired', 'isExpired' => true, 'source' => 'migrated', 'legacyNumber' => 'A'],
			['lifecycle' => 'revoked', 'source' => 'migrated', 'legacyNumber' => 'B', 'revocationReason' => 'Fout'],
		];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($this->stubEntity($rows[0]), $this->stubEntity($rows[1]));

		$expired = $this->controller->verify('cred-a')->getData();
		self::assertFalse($expired['valid']);
		self::assertTrue($expired['migrated']);

		$revoked = $this->controller->verify('cred-b')->getData();
		self::assertSame(['valid' => false, 'revokedAt' => null, 'revocationReason' => 'Fout'], $revoked);
	}//end testAnExpiredOrRevokedMigratedCertificateIsNotValid()

	/**
	 * The controller with a request whose body carries a Europass file.
	 *
	 * @param array<string,mixed>|null $file The file, or null for none.
	 *
	 * @return CredentialVerifyController
	 */
	private function europassController(?array $file): CredentialVerifyController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key) => ($key === 'europass' ? $file : null));

		return new CredentialVerifyController(
			request: $request,
			credentials: new PublicCredentialRead(objectService: $this->objectService),
			proofs: new JwsProofVerifier($this->keyManagementService),
			throttler: $this->throttler,
			logger: $this->createMock(LoggerInterface::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
		);
	}//end europassController()

	/**
	 * A signed Europass form, and the stored credential that holds it.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>}
	 */
	private function signedEuropass(): array {
		$kid = substr(hash('sha256', $this->publicKeyPem), 0, 32);
		$payload = [
			'@context' => ['https://www.w3.org/2018/credentials/v1', 'http://data.europa.eu/snb/model/context/edc-ap'],
			'id' => 'urn:uuid:cred-eu',
			'credentialSubject' => ['type' => 'Person', 'givenName' => ['en' => 'Priya']],
		];
		$file = $payload + ['proof' => ['type' => 'DataIntegrityProof', 'jws' => $this->buildValidJws(payloadToSign: $payload, kid: $kid)]];
		$this->keyManagementService->method('resolvePublicKeyByFingerprint')->willReturn($this->publicKeyPem);

		return [$file, ['lifecycle' => 'issued', 'isExpired' => false, 'issuedAt' => '2026-06-30T12:00:00+00:00', 'issuedBy' => 'Test School', 'tenant_id' => 'tenant-1', 'edciPayload' => $file]];
	}//end signedEuropass()

	/**
	 * The downloaded file verifies, and the answer carries no personal data.
	 *
	 * @return void
	 */
	public function testAnUnchangedEuropassFileIsValidAndLeaksNothing(): void {
		[$file, $stored] = $this->signedEuropass();
		$this->objectService->method('find')->willReturn($this->stubEntity($stored));

		$data = $this->europassController(file: $file)->verifyEuropass('cred-eu')->getData();

		self::assertTrue($data['valid']);
		self::assertSame(['valid', 'issuedAt', 'expiresAt', 'issuerName'], array_keys($data));
		self::assertStringNotContainsString('Priya', (string)json_encode($data));
	}//end testAnUnchangedEuropassFileIsValidAndLeaksNothing()

	/**
	 * A file changed after signing is not valid.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-a-tampered-file-fails-verification
	 */
	public function testATamperedEuropassFileFailsVerification(): void {
		[$file, $stored] = $this->signedEuropass();
		$this->objectService->method('find')->willReturn($this->stubEntity($stored));
		$file['credentialSubject']['givenName']['en'] = 'Someone else';

		$data = $this->europassController(file: $file)->verifyEuropass('cred-eu')->getData();

		self::assertFalse($data['valid']);
		self::assertSame('not_matching', $data['error']);
	}//end testATamperedEuropassFileFailsVerification()

	/**
	 * A stored form whose signature does not verify is not valid either.
	 *
	 * @return void
	 */
	public function testAForgedSignatureFailsEvenWhenTheFileMatches(): void {
		[$file, $stored] = $this->signedEuropass();
		$file['proof']['jws'] = substr($file['proof']['jws'], 0, -6) . 'AAAAAA';
		$stored['edciPayload'] = $file;
		$this->objectService->method('find')->willReturn($this->stubEntity($stored));

		self::assertSame('signature_invalid', $this->europassController(file: $file)->verifyEuropass('cred-eu')->getData()['error']);
	}//end testAForgedSignatureFailsEvenWhenTheFileMatches()

	/**
	 * A stored, signed credential with its readable copies, for the naming tests.
	 *
	 * @param array<string,mixed> $overrides Fields that replace the defaults.
	 * @param bool                $forged    True to carry a signature that does not verify.
	 *
	 * @return array<string,mixed>
	 */
	private function namedCredential(array $overrides, bool $forged = false): array {
		$kid = substr(hash('sha256', $this->publicKeyPem), 0, 32);
		$payload = ['@context' => ['https://www.w3.org/2018/credentials/v1']];
		$jws = $this->buildValidJws(payloadToSign: $payload, kid: $kid);
		if ($forged === true) {
			$jws = explode('..', $jws)[0] . '..' . rtrim(strtr(base64_encode(str_repeat('X', 256)), '+/', '-_'), '=');
		}

		$this->keyManagementService->method('resolvePublicKeyByFingerprint')->willReturn($this->publicKeyPem);

		return array_merge(
			[
				'lifecycle' => 'issued',
				'isExpired' => false,
				'issuedAt' => '2026-01-01T00:00:00+00:00',
				'expiresAt' => '2027-01-01T00:00:00+00:00',
				'issuedBy' => 'Test School',
				'tenant_id' => 'tenant-1',
				'courseName' => 'F-gassen categorie 1',
				'learnerName' => 'Sanne de Vries',
				'learnerId' => 'learner-uuid-1',
				'openbadges3Payload' => array_merge($payload, ['proof' => ['jws' => $jws]]),
			],
			$overrides
		);
	}//end namedCredential()

	/**
	 * Valid and expired certificates are named: the title and the holder's display name, nothing else of the learner.
	 *
	 * @return array<string,array{0:array<string,mixed>,1:bool}>
	 */
	public static function namedStates(): array {
		return [
			'valid' => [[], true],
			'past its end date' => [['isExpired' => true, 'expiresAt' => '2026-02-01T00:00:00+00:00'], false],
			'lifecycle expired' => [['lifecycle' => 'expired', 'isExpired' => true], false],
		];
	}//end namedStates()

	/**
	 * A valid or an expired certificate's answer carries its title and the holder's name.
	 *
	 * @param array<string,mixed> $overrides The state of the certificate.
	 * @param bool                $valid     The expected verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('namedStates')]
	public function testAValidOrExpiredCertificateCarriesTitleAndHolderName(array $overrides, bool $valid): void {
		$this->objectService->method('find')->willReturn($this->stubEntity(data: $this->namedCredential(overrides: $overrides)));

		$data = $this->controller->verify('cred-named')->getData();

		self::assertSame(expected: $valid, actual: $data['valid']);
		self::assertSame(expected: 'F-gassen categorie 1', actual: $data['title']);
		self::assertSame(expected: 'Sanne de Vries', actual: $data['holderName']);
		self::assertArrayNotHasKey(key: 'learnerId', array: $data);
	}//end testAValidOrExpiredCertificateCarriesTitleAndHolderName()

	/**
	 * An expired certificate in the browser: the answer the page draws from says
	 * not valid and carries the expiry date, the title and the holder's name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
	 */
	public function testAnExpiredCertificateCarriesItsExpiryDateTitleAndName(): void {
		$this->objectService->method('find')->willReturn(
			$this->stubEntity(data: $this->namedCredential(overrides: ['lifecycle' => 'expired', 'isExpired' => true, 'expiresAt' => '2026-09-01T00:00:00+00:00']))
		);

		$data = $this->controller->verify('cred-named')->getData();

		self::assertFalse(condition: $data['valid']);
		self::assertSame(expected: '2026-09-01T00:00:00+00:00', actual: $data['expiresAt']);
		self::assertSame(expected: 'F-gassen categorie 1', actual: $data['title']);
		self::assertSame(expected: 'Sanne de Vries', actual: $data['holderName']);
	}//end testAnExpiredCertificateCarriesItsExpiryDateTitleAndName()

	/**
	 * Revoked, forged, unknown and non-issued certificates answer without a title or a name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
	 */
	public function testRevokedForgedUnknownAndNonIssuedCertificatesCarryNoName(): void {
		$answers = [
			'revoked' => $this->namedCredential(overrides: ['lifecycle' => 'revoked', 'revocationReason' => 'Fraude']),
			'forged' => $this->namedCredential(overrides: [], forged: true),
			'suspended' => $this->namedCredential(overrides: ['lifecycle' => 'suspended']),
			'unknown' => null,
		];

		foreach ($answers as $state => $stored) {
			$found = null;
			if ($stored !== null) {
				$found = $this->stubEntity(data: $stored);
			}

			$objectService = $this->createMock(type: ObjectService::class);
			$objectService->method('find')->willReturn($found);
			$controller = new CredentialVerifyController(
				request: $this->createMock(type: IRequest::class),
				credentials: new PublicCredentialRead(objectService: $objectService),
				proofs: new JwsProofVerifier(keys: $this->keyManagementService),
				throttler: $this->throttler,
				logger: $this->createMock(type: LoggerInterface::class),
				urlGenerator: $this->createMock(type: IURLGenerator::class),
			);

			$data = $controller->verify('cred-' . $state)->getData();

			self::assertFalse(condition: $data['valid'], message: $state);
			self::assertArrayNotHasKey(key: 'title', array: $data, message: $state);
			self::assertArrayNotHasKey(key: 'holderName', array: $data, message: $state);
		}
	}//end testRevokedForgedUnknownAndNonIssuedCertificatesCarryNoName()

	/**
	 * A certificate without stored copies answers without empty name fields.
	 *
	 * @return void
	 */
	public function testACertificateWithoutCopiesLeavesTheNamesOut(): void {
		$stored = $this->namedCredential(overrides: ['courseName' => null, 'learnerName' => '  ']);
		$this->objectService->method('find')->willReturn($this->stubEntity(data: $stored));

		$data = $this->controller->verify('cred-bare')->getData();

		self::assertTrue(condition: $data['valid']);
		self::assertArrayNotHasKey(key: 'title', array: $data);
		self::assertArrayNotHasKey(key: 'holderName', array: $data);
	}//end testACertificateWithoutCopiesLeavesTheNamesOut()
	/**
	 * A Europass check without a file is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAEuropassCheckWithoutAFileIsABadRequest(): void {
		$this->objectService->expects($this->never())->method('find');

		$response = $this->europassController(file: null)->verifyEuropass('cred-eu');

		self::assertSame(400, $response->getStatus());
		self::assertSame(['valid' => false, 'error' => 'no_file'], $response->getData());
	}//end testAEuropassCheckWithoutAFileIsABadRequest()

	/**
	 * An unknown id on the Europass check is a counted guess answered 404.
	 *
	 * @return void
	 */
	public function testAEuropassCheckOnAnUnknownIdIsA404AndThrottled(): void {
		[$file] = $this->signedEuropass();
		$this->objectService->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->throttler->expects($this->once())->method('registerAttempt');

		$response = $this->europassController(file: $file)->verifyEuropass('cred-missing');

		self::assertSame(404, $response->getStatus());
		self::assertSame(['valid' => false, 'error' => 'not_found'], $response->getData());
	}//end testAEuropassCheckOnAnUnknownIdIsA404AndThrottled()

	/**
	 * A credential read that yields nothing is a counted guess too.
	 *
	 * @return void
	 */
	public function testAEuropassCheckOnANullReadIsA404(): void {
		[$file] = $this->signedEuropass();
		$this->objectService->method('find')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt');

		self::assertSame(404, $this->europassController(file: $file)->verifyEuropass('cred-null')->getStatus());
	}//end testAEuropassCheckOnANullReadIsA404()

	/**
	 * A credential without a stored Europass form answers no_europass.
	 *
	 * @return void
	 */
	public function testACredentialWithoutAStoredEuropassAnswersNoEuropass(): void {
		[$file, $stored] = $this->signedEuropass();
		unset($stored['edciPayload']);
		$this->objectService->method('find')->willReturn($this->stubEntity(data: $stored));

		self::assertSame(
			['valid' => false, 'error' => 'no_europass'],
			$this->europassController(file: $file)->verifyEuropass('cred-eu')->getData()
		);
	}//end testACredentialWithoutAStoredEuropassAnswersNoEuropass()

	/**
	 * A failing throttler is logged and never turns the 404 into an error.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerIsLoggedAndTheAnswerStands(): void {
		$this->objectService->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('CredentialVerifyController: registerAttempt failed: cache down');

		$controller = new CredentialVerifyController(
			request: $this->createMock(IRequest::class),
			credentials: new PublicCredentialRead(objectService: $this->objectService),
			proofs: new JwsProofVerifier($this->keyManagementService),
			throttler: $this->throttler,
			logger: $logger,
			urlGenerator: $this->createMock(IURLGenerator::class),
		);

		self::assertSame(404, $controller->verify('cred-missing')->getStatus());
	}//end testAFailingThrottlerIsLoggedAndTheAnswerStands()

	/**
	 * An OB3 payload without a proof block is accepted as a legacy record.
	 *
	 * @return void
	 */
	public function testAnOb3PayloadWithoutProofIsAcceptedAsLegacy(): void {
		$this->keyManagementService->expects($this->never())->method('resolvePublicKeyByFingerprint');
		$this->objectService->method('find')->willReturn(
			$this->stubEntity(
				data: [
					'lifecycle' => 'issued',
					'isExpired' => false,
					'tenant_id' => 'tenant-1',
					'openbadges3Payload' => ['id' => 'urn:uuid:legacy'],
				]
			)
		);

		self::assertTrue($this->controller->verify('cred-legacy')->getData()['valid']);
	}//end testAnOb3PayloadWithoutProofIsAcceptedAsLegacy()
}//end class
