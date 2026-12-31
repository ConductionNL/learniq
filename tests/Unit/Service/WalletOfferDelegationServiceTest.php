<?php

/**
 * Unit tests for WalletOfferDelegationService.
 *
 * Covers the `offerToWallet` guard contract per
 * `specs/certification/spec.md`: a handled openconnector response records
 * the offer fields and clears any prior error; an unreachable/misconfigured
 * openconnector fails closed with `walletOfferError` set and the transition
 * blocked; a Credential with no signed payload is rejected before any HTTP
 * call is made.
 *
 * @category Tests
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
 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\WalletOfferDelegationService;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for WalletOfferDelegationService: the offerToWallet guard and offer().
 */
class WalletOfferDelegationServiceTest extends TestCase {

	/**
	 * HTTP client-service mock.
	 *
	 * @var IClientService&\PHPUnit\Framework\MockObject\MockObject
	 */
	private IClientService $clientService;

	/**
	 * URL generator mock.
	 *
	 * @var IURLGenerator&\PHPUnit\Framework\MockObject\MockObject
	 */
	private IURLGenerator $urlGenerator;

	/**
	 * App-config mock.
	 *
	 * @var IAppConfig&\PHPUnit\Framework\MockObject\MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->clientService = $this->createMock(IClientService::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->appConfig = $this->createMock(IAppConfig::class);

		$this->urlGenerator->method('getAbsoluteURL')->willReturnCallback(
			static fn (string $path): string => 'https://learniq.example' . $path
		);
	}//end setUp()

	/**
	 * Build the service under test.
	 *
	 * @return WalletOfferDelegationService
	 */
	private function service(): WalletOfferDelegationService {
		return new WalletOfferDelegationService(
			clientService: $this->clientService,
			urlGenerator: $this->urlGenerator,
			appConfig: $this->appConfig,
			appManager: $this->createMock(IAppManager::class),
			logger: new NullLogger()
		);
	}//end service()

	/**
	 * A handled openconnector response records the offer fields and clears
	 * any prior error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-pushing-an-issued-credential-to-the-wallet-records-the-offer
	 */
	public function testHandledResponseRecordsOfferFields(): void {
		$this->appConfig->method('getValueString')->willReturn('token-abc');

		// The shape integriq's EudiWalletController::createOffer answers with.
		$offerUri = 'https://openconnector.example/index.php/apps/openconnector/api/eudi/credential-offers/offer-uuid-1';
		$offerUrl = 'openid-credential-offer://?credential_offer_uri=' . rawurlencode($offerUri);
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(
			json_encode(['offerUrl' => $offerUrl, 'credentialOfferUri' => $offerUri, 'qrPayload' => $offerUrl])
		);

		$capturedUrl = null;
		$capturedOptions = null;

		$client = $this->createMock(IClient::class);
		$client->expects($this->once())
			->method('post')
			->willReturnCallback(
				function (string $url, array $options) use (&$capturedUrl, &$capturedOptions, $response): IResponse {
					$capturedUrl = $url;
					$capturedOptions = $options;
					return $response;
				}
			);
		$this->clientService->method('newClient')->willReturn($client);

		$object = [
			'id' => 'credential-1',
			'kind' => 'diploma',
			'learnerId' => 'learner-1',
			'edciPayload' => null,
			'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:learniq:learner:learner-1']],
			'walletOfferStatus' => null,
			'walletOfferError' => 'previous failure',
			'lifecycle' => 'issued',
		];

		$saved = $this->service()->offer(credential: $object);

		self::assertSame('offered', $saved['walletOfferStatus']);
		self::assertSame('offer-uuid-1', $saved['walletAttestationRef']);
		self::assertNotEmpty($saved['walletOfferedAt']);
		self::assertNull($saved['walletOfferError']);
		self::assertSame($offerUrl, $saved['walletOfferUri']);

		// The app SEGMENT is resolved at call time — the target answers to
		// `integriq` on development and `openconnector` on beta/main — so
		// pinning either name here would assert the environment rather than the
		// contract. What must hold is the path after the segment, and that the
		// segment is one of the two ids the resolver may legitimately produce.
		self::assertStringContainsString('/api/eudi/credential-offers', (string)$capturedUrl);
		self::assertMatchesRegularExpression(
			'#/apps/(integriq|openconnector)/api/eudi/credential-offers#',
			(string)$capturedUrl
		);
		self::assertSame('Bearer token-abc', $capturedOptions['headers']['Authorization']);
		self::assertSame('jwt_vc_json', $capturedOptions['json']['format']);
		self::assertSame('edci-diploma', $capturedOptions['json']['credentialConfigurationId']);
	}//end testHandledResponseRecordsOfferFields()

	/**
	 * A badge Credential is offered under the open-badges-3 configuration id.
	 *
	 * @return void
	 */
	public function testBadgeUsesOpenBadges3ConfigurationId(): void {
		$this->appConfig->method('getValueString')->willReturn('token-abc');

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(
			json_encode(['credentialOfferUri' => 'https://openconnector.example/.../credential-offers/offer-uuid-2'])
		);

		$capturedOptions = null;
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options) use (&$capturedOptions, $response): IResponse {
				$capturedOptions = $options;
				return $response;
			}
		);
		$this->clientService->method('newClient')->willReturn($client);

		$object = [
			'id' => 'credential-2',
			'kind' => 'badge',
			'learnerId' => 'learner-2',
			'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:learniq:learner:learner-2']],
			'lifecycle' => 'issued',
		];

		$saved = $this->service()->offer(credential: $object);
		self::assertSame('open-badges-3', $capturedOptions['json']['credentialConfigurationId']);
		// Without `offerUrl` the wallet link is built from `credentialOfferUri`.
		self::assertSame(
			'openid-credential-offer://?credential_offer_uri=' . rawurlencode('https://openconnector.example/.../credential-offers/offer-uuid-2'),
			$saved['walletOfferUri']
		);
	}//end testBadgeUsesOpenBadges3ConfigurationId()

	/**
	 * A Credential with no signed payload is rejected before any HTTP call.
	 *
	 * @return void
	 */
	public function testNoPayloadFailsClosedWithoutCallingOpenConnector(): void {
		$this->clientService->expects($this->never())->method('newClient');

		$object = [
			'id' => 'credential-3',
			'kind' => 'diploma',
			'learnerId' => 'learner-3',
			'edciPayload' => null,
			'openbadges3Payload' => null,
			'lifecycle' => 'issued',
		];

		$verdict = $this->service()->check($object, 'offerToWallet', 'admin');
		self::assertInstanceOf(LifecycleGuardInterface::class, $this->service());
		self::assertFalse($verdict->isAllowed());
		self::assertStringContainsString('signed payload', (string)$verdict->getMessage());

		$saved = $this->service()->offer(credential: $object);
		self::assertNotEmpty($saved['walletOfferError']);
	}//end testNoPayloadFailsClosedWithoutCallingOpenConnector()

	/**
	 * No configured API token fails closed without ever reaching the client.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-openconnector-unreachable-blocks-the-offer-and-records-the-error
	 */
	public function testMissingTokenFailsClosed(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->clientService->expects($this->never())->method('newClient');

		$object = [
			'id' => 'credential-4',
			'kind' => 'diploma',
			'learnerId' => 'learner-4',
			'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:learniq:learner:learner-4']],
			'lifecycle' => 'issued',
		];

		$saved = $this->service()->offer(credential: $object);

		self::assertNotEmpty($saved['walletOfferError']);
		self::assertArrayNotHasKey('walletAttestationRef', $saved);
	}//end testMissingTokenFailsClosed()

	/**
	 * OpenConnector unreachable (HTTP client throws) blocks the transition
	 * and records a clear error, never leaving partial wallet-offer state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-openconnector-unreachable-blocks-the-offer-and-records-the-error
	 * @spec openspec/specs/certification/spec.md#scenario-absent-openconnector-fails-closed-rather-than-silently-no-opping
	 */
	public function testOpenConnectorUnreachableFailsClosed(): void {
		$this->appConfig->method('getValueString')->willReturn('token-abc');

		$client = $this->createMock(IClient::class);
		$client->method('post')->willThrowException(new \Exception('Connection refused'));
		$this->clientService->method('newClient')->willReturn($client);

		$object = [
			'id' => 'credential-5',
			'kind' => 'diploma',
			'learnerId' => 'learner-5',
			'walletOfferStatus' => null,
			'walletOfferUri' => 'openid-credential-offer://?credential_offer_uri=old',
			'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:learniq:learner:learner-5']],
			'lifecycle' => 'issued',
		];

		$saved = $this->service()->offer(credential: $object);

		self::assertNull($saved['walletOfferStatus']);
		self::assertNotEmpty($saved['walletOfferError']);
		self::assertNull($saved['walletOfferUri']);
	}//end testOpenConnectorUnreachableFailsClosed()

	/**
	 * A response with no usable credentialOfferUri fails closed.
	 *
	 * @return void
	 */
	public function testUnresolvableResponseFailsClosed(): void {
		$this->appConfig->method('getValueString')->willReturn('token-abc');

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode(['offerUrl' => 'openid-credential-offer://...']));

		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturn($response);
		$this->clientService->method('newClient')->willReturn($client);

		$object = [
			'id' => 'credential-6',
			'kind' => 'diploma',
			'learnerId' => 'learner-6',
			'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:learniq:learner:learner-6']],
			'lifecycle' => 'issued',
		];

		$saved = $this->service()->offer(credential: $object);

		self::assertNotEmpty($saved['walletOfferError']);
	}//end testUnresolvableResponseFailsClosed()
	/**
	 * A Credential with a signed payload and a subject is allowed through the guard,
	 * without the guard calling openconnector.
	 *
	 * @return void
	 */
	public function testGuardAllowsAnOfferableCredential(): void {
		$this->clientService->expects($this->never())->method('newClient');

		$object = [
			'id' => 'credential-7',
			'lifecycle' => 'issued',
			'kind' => 'badge',
			'learnerId' => 'learner-7',
			'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:learniq:learner:learner-7']],
		];

		self::assertTrue($this->service()->check($object, 'offerToWallet', 'admin')->isAllowed());
	}//end testGuardAllowsAnOfferableCredential()

	/**
	 * Without a subject id in the payload the learner is the subject; without either the guard refuses.
	 *
	 * @return void
	 */
	public function testTheLearnerStandsInForAMissingSubjectAndNeitherIsRefused(): void {
		$this->clientService->expects($this->never())->method('newClient');

		$learnerOnly = [
			'kind' => 'badge',
			'learnerId' => 'learner-8',
			'openbadges3Payload' => ['credentialSubject' => ['name' => 'Noor']],
		];
		$nobody = ['kind' => 'badge', 'openbadges3Payload' => ['credentialSubject' => ['id' => '']]];

		self::assertTrue($this->service()->check($learnerOnly, 'offerToWallet', 'admin')->isAllowed());
		self::assertFalse($this->service()->check($nobody, 'offerToWallet', 'admin')->isAllowed());
	}//end testTheLearnerStandsInForAMissingSubjectAndNeitherIsRefused()

	/**
	 * An offer uri without a path segment carries no offer reference and fails closed.
	 *
	 * @return void
	 */
	public function testAnOfferUriWithoutPathFailsClosed(): void {
		$this->appConfig->method('getValueString')->willReturn('token-abc');

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode(['credentialOfferUri' => 'https://openconnector.example/']));

		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturn($response);
		$this->clientService->method('newClient')->willReturn($client);

		$saved = $this->service()->offer(
			credential: ['kind' => 'diploma', 'learnerId' => 'learner-9', 'openbadges3Payload' => ['credentialSubject' => ['id' => 'urn:x']]]
		);

		self::assertSame('OpenConnector returned no usable credentialOfferUri for the wallet offer.', $saved['walletOfferError']);
		self::assertArrayNotHasKey('walletAttestationRef', $saved);
	}//end testAnOfferUriWithoutPathFailsClosed()
}//end class
