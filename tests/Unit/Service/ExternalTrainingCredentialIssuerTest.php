<?php

/**
 * Learniq ExternalTrainingCredentialIssuer tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialSigningService;
use OCA\Learniq\Service\ExternalTrainingCredentialIssuer;
use OCA\Learniq\Service\ExternalTrainingService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\ExternalTrainingCredentialIssuer::class)]
class ExternalTrainingCredentialIssuerTest extends TestCase {

	/**
	 * The training double.
	 *
	 * @var ExternalTrainingService&MockObject
	 */
	private ExternalTrainingService&MockObject $training;

	/**
	 * The signing double.
	 *
	 * @var CredentialSigningService&MockObject
	 */
	private CredentialSigningService&MockObject $signing;

	/**
	 * The objects double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * Every saveObject() call, as [schema, object, uuid].
	 *
	 * @var list<array{schema: string, object: array<string, mixed>, uuid: ?string}>
	 */
	private array $saves = [];

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->training = $this->createMock(originalClassName: ExternalTrainingService::class);
		$this->signing  = $this->createMock(originalClassName: CredentialSigningService::class);
		$this->objects  = $this->createMock(originalClassName: ObjectService::class);
		$this->saves    = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$data = $object;
				if ($object instanceof ObjectEntity) {
					$data = (array)$object->getObject();
				}

				$schema        = (string)$options->target->schema;
				$this->saves[] = ['schema' => $schema, 'object' => $data, 'uuid' => $options->uuid];

				return OrEntityFactory::make($data, $schema, 'learniq', ($options->uuid ?? 'record-1'));
			}
		);
	}//end setUp()

	/**
	 * The issuer under test.
	 *
	 * @return ExternalTrainingCredentialIssuer
	 */
	private function issuer(): ExternalTrainingCredentialIssuer {
		return new ExternalTrainingCredentialIssuer(trainingService: $this->training, signingService: $this->signing, objectService: $this->objects);
	}//end issuer()

	/**
	 * A record in the given lifecycle.
	 *
	 * @param string $lifecycle    The record's lifecycle state.
	 * @param string $credentialId The credential it already carries.
	 *
	 * @return array<string, mixed>
	 */
	private static function record(string $lifecycle, string $credentialId=''): array {
		return ['id' => 'record-1', 'lifecycle' => $lifecycle, 'credentialId' => $credentialId, 'tenant_id' => 't-1'];
	}//end record()

	/**
	 * A record that is not verified gets no credential: 409.
	 *
	 * @return void
	 */
	public function testNotVerified(): void {
		$this->signing->expects(self::never())->method('sign');

		$result = $this->issuer()->issue(self::record(lifecycle: 'submitted'), 'officer-1');

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $result['status']);
		self::assertSame(expected: 'Credential can only be issued for a verified record', actual: $result['body']['error']);
		self::assertSame(expected: [], actual: $this->saves);
	}//end testNotVerified()

	/**
	 * A record that already carries a credential returns it: 200, nothing signed.
	 *
	 * @return void
	 */
	public function testAlreadyIssued(): void {
		$this->signing->expects(self::never())->method('sign');

		$result = $this->issuer()->issue(self::record(lifecycle: 'verified', credentialId: 'cred-9'), 'officer-1');

		self::assertSame(expected: ['status' => Http::STATUS_OK, 'body' => ['credentialId' => 'cred-9']], actual: $result);
		self::assertSame(expected: [], actual: $this->saves);
	}//end testAlreadyIssued()

	/**
	 * Without a signing key nothing is saved: 409 with the reason.
	 *
	 * @return void
	 */
	public function testNoSigningKey(): void {
		$this->training->method('buildManualCredentialPayload')->willReturn(['name' => 'BHV']);
		$this->signing->method('sign')->willReturn(null);

		$result = $this->issuer()->issue(self::record(lifecycle: 'verified'), 'officer-1');

		self::assertSame(
			expected: ['status' => Http::STATUS_CONFLICT, 'body' => ['error' => ExternalTrainingCredentialIssuer::NO_SIGNING_KEY]],
			actual: $result
		);
		self::assertSame(expected: [], actual: $this->saves);
	}//end testNoSigningKey()

	/**
	 * A verified record gets a signed credential under its signed id, linked back onto the record: 201.
	 *
	 * @return void
	 */
	public function testIssued(): void {
		$this->training->expects(self::once())->method('buildManualCredentialPayload')
			->with(self::record(lifecycle: 'verified'), 'officer-1')
			->willReturn(['name' => 'BHV']);
		$this->signing->method('sign')->with(['name' => 'BHV'])
			->willReturn(['id' => 'cred-1', 'name' => 'BHV', 'signature' => 'signed-value']);

		$result = $this->issuer()->issue(self::record(lifecycle: 'verified'), 'officer-1');

		self::assertSame(expected: ['status' => Http::STATUS_CREATED, 'body' => ['credentialId' => 'cred-1']], actual: $result);
		self::assertCount(expectedCount: 2, haystack: $this->saves);
		self::assertSame(expected: 'credential', actual: $this->saves[0]['schema']);
		self::assertSame(expected: 'cred-1', actual: $this->saves[0]['uuid']);
		self::assertArrayNotHasKey(key: 'id', array: $this->saves[0]['object']);
		self::assertSame(expected: 'external-training-record', actual: $this->saves[1]['schema']);
		self::assertSame(expected: 'cred-1', actual: $this->saves[1]['object']['credentialId']);
	}//end testIssued()
}//end class
