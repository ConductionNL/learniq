<?php

/**
 * Unit tests for EuropassIssuer
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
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
 *
 * @spec openspec/specs/certification/spec.md#requirement-an-issued-certificate-carries-a-signed-europass-form
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialSigningService;
use OCA\Learniq\Service\EdciPayloadBuilder;
use OCA\Learniq\Service\EuropassIssuer;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Europass form of a credential: which kinds get one, what the payload is built from, and when it stays unsigned.
 */
#[CoversClass(EuropassIssuer::class)]
class EuropassIssuerTest extends TestCase {

	private const LEARNER_UUID = '0a1b2c3d-1111-2222-3333-444455556666';

	private ObjectService&MockObject $objects;

	private EdciPayloadBuilder&MockObject $builder;

	private CredentialSigningService&MockObject $signer;

	private IAppConfig&MockObject $config;

	/**
	 * Fresh doubles for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->builder = $this->createMock(EdciPayloadBuilder::class);
		$this->signer = $this->createMock(CredentialSigningService::class);
		$this->config = $this->createMock(IAppConfig::class);
	}//end setUp()

	/**
	 * The issuer under test.
	 *
	 * @return EuropassIssuer
	 */
	private function issuer(): EuropassIssuer {
		return new EuropassIssuer($this->objects, $this->builder, $this->signer, $this->config);
	}//end issuer()

	/**
	 * A row object as OpenRegister returns it.
	 *
	 * @param array<string, mixed> $data The row.
	 *
	 * @return ObjectEntity
	 */
	private static function row(array $data): ObjectEntity {
		return OrEntityFactory::make($data);
	}//end row()

	/**
	 * A kind without a Europass form comes back unchanged and nothing is read or signed.
	 *
	 * @return void
	 */
	public function testKindWithoutEuropassFormIsReturnedUnchanged(): void {
		$this->objects->expects($this->never())->method('find');
		$this->signer->expects($this->never())->method('proofFor');

		$credential = ['kind' => 'badge', 'id' => 'c1'];

		self::assertSame($credential, $this->issuer()->withEuropass($credential));
	}//end testKindWithoutEuropassFormIsReturnedUnchanged()

	/**
	 * A certificate gets the signed payload, the proof sitting inside it.
	 *
	 * @return void
	 */
	public function testCertificateGetsSignedPayload(): void {
		$this->objects->method('find')->willReturnCallback(
			static fn (string $id) => $id === 'course-1'
				? self::row(['title' => 'Safety', 'competencyIds' => ['comp-1', 'comp-gone']])
				: ($id === 'comp-1' ? self::row(['title' => 'First aid']) : throw new DoesNotExistException('gone'))
		);
		$this->config->method('getValueString')->willReturnMap([
			['learniq', 'europass_issuer_identifier', '', '12345678'],
			['learniq', 'europass_issuer_identifier_scheme', 'KvK', 'KvK'],
		]);

		$credential = [
			'kind' => 'certificate',
			'id' => 'c1',
			'courseId' => 'course-1',
			'learnerId' => '',
			'issuedBy' => 'Acme Academy',
			'issuerDid' => 'did:web:acme',
			'tenant_id' => 't1',
		];

		$this->builder->expects($this->once())->method('build')->with(
			$credential,
			$this->callback(static fn (?array $course): bool => ($course['title'] ?? null) === 'Safety' && ($course['id'] ?? null) === 'course-1'),
			null,
			['name' => 'Acme Academy', 'identifier' => '12345678', 'identifierScheme' => 'KvK'],
			$this->callback(static fn (array $found): bool => count($found) === 1 && $found[0]['title'] === 'First aid' && $found[0]['id'] === 'comp-1')
		)->willReturn(['type' => 'elm']);
		$this->signer->expects($this->once())->method('proofFor')
			->with(['type' => 'elm'], 't1', 'did:web:acme')
			->willReturn(['jws' => 'signed']);

		$result = $this->issuer()->withEuropass($credential);

		self::assertSame(['type' => 'elm', 'proof' => ['jws' => 'signed']], $result['edciPayload']);
		self::assertSame('c1', $result['id']);
	}//end testCertificateGetsSignedPayload()

	/**
	 * A tenant that cannot sign leaves the credential without a payload.
	 *
	 * @return void
	 */
	public function testUnsignablePayloadLeavesCredentialUnchanged(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->config->method('getValueString')->willReturn('x');
		$this->builder->method('build')->willReturn(['type' => 'elm']);
		$this->signer->method('proofFor')->willReturn(null);

		$credential = ['kind' => 'diploma', 'id' => 'c2', 'courseId' => 'course-2'];

		self::assertSame($credential, $this->issuer()->withEuropass($credential));
		self::assertNull($this->issuer()->payloadFor($credential));
	}//end testUnsignablePayloadLeavesCredentialUnchanged()

	/**
	 * Without a configured identifier the School's BRIN names the issuer.
	 *
	 * @return void
	 */
	public function testIssuerFallsBackToSchoolBrin(): void {
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default) => $default
		);
		$this->objects->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $config): bool => $config['filters'] === ['register' => 'learniq', 'schema' => 'school', 'tenant_id' => 't9'] && $config['limit'] === 1),
			$this->anything(),
			$this->anything()
		)->willReturn([['brin' => '01AB']]);
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->builder->expects($this->once())->method('build')->with(
			$this->anything(),
			null,
			null,
			['name' => 'Acme', 'identifier' => '01AB', 'identifierScheme' => 'BRIN'],
			[]
		)->willReturn(['type' => 'elm']);
		$this->signer->method('proofFor')->willReturn(['jws' => 's']);

		$payload = $this->issuer()->payloadFor(['kind' => 'certificate', 'issuedBy' => 'Acme', 'tenant_id' => 't9']);

		self::assertSame(['type' => 'elm', 'proof' => ['jws' => 's']], $payload);
	}//end testIssuerFallsBackToSchoolBrin()

	/**
	 * A school without a BRIN leaves the identifier empty with the default scheme.
	 *
	 * @return void
	 */
	public function testIssuerWithoutAnyIdentifierKeepsDefaultScheme(): void {
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default) => $default
		);
		$this->objects->method('findAll')->willReturn([]);
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->builder->expects($this->once())->method('build')->with(
			$this->anything(),
			null,
			null,
			['name' => null, 'identifier' => '', 'identifierScheme' => 'KvK'],
			[]
		)->willReturn(['type' => 'elm']);
		$this->signer->method('proofFor')->willReturn(['jws' => 's']);

		self::assertNotNull($this->issuer()->payloadFor(['kind' => 'certificate']));
	}//end testIssuerWithoutAnyIdentifierKeepsDefaultScheme()

	/**
	 * A uuid learnerId reads the profile by id, a legacy Nextcloud user id looks it up by ncUserId.
	 *
	 * @return void
	 */
	public function testLearnerIsReadByUuidOrLookedUpByNcUserId(): void {
		$this->config->method('getValueString')->willReturn('12345678');
		$this->objects->method('find')->willReturnCallback(
			static fn (string $id) => $id === self::LEARNER_UUID ? self::row(['name' => 'Sam']) : throw new DoesNotExistException('gone')
		);
		$this->objects->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $config): bool => $config['filters'] === ['register' => 'learniq', 'schema' => 'learner-profile', 'ncUserId' => 'sam'])
		)->willReturn([['name' => 'Legacy Sam']]);

		$learners = [];
		$this->builder->method('build')->willReturnCallback(
			static function (array $credential, ?array $course, ?array $learner) use (&$learners): array {
				$learners[] = $learner;
				return ['type' => 'elm'];
			}
		);
		$this->signer->method('proofFor')->willReturn(['jws' => 's']);

		$this->issuer()->payloadFor(['learnerId' => self::LEARNER_UUID]);
		$this->issuer()->payloadFor(['learnerId' => 'sam']);

		self::assertSame('Sam', $learners[0]['name']);
		self::assertSame(self::LEARNER_UUID, $learners[0]['id']);
		self::assertSame(['name' => 'Legacy Sam'], $learners[1]);
	}//end testLearnerIsReadByUuidOrLookedUpByNcUserId()
}//end class
