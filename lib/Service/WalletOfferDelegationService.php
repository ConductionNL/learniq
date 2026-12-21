<?php

/**
 * Learniq Wallet Offer Delegation Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lifecycle guard for the Credential schema's `offerToWallet` transition.
 * Pushes an issued Credential to the EUDI wallet by delegating to
 * openconnector's OpenID4VCI adapter (`eudi-wallet-credential-issuance`,
 * ConductionNL/openconnector) over REST.
 *
 * DEVIATION FROM THE ORIGINAL DESIGN — read before touching this file:
 * `openspec/changes/archive/2026-07-13-eudi-wallet-credential-push/proposal.md` and `tasks.md`
 * specify an ADR-041 typed-event contract (`WalletOfferRequestedEvent`
 * dispatched via IEventDispatcher, consumed by an openconnector listener).
 * That mechanism does not exist and was never built: openconnector's merged
 * companion change (`openconnector-dev/openspec/changes/
 * eudi-wallet-credential-issuance/proposal.md`, "Consumer leaf" note) is
 * explicit that learniq is "the caller of `POST /api/eudi/credential-offers`"
 * — a REST endpoint on `OCA\OpenConnector\Controller\EudiWalletController`,
 * registered in `appinfo/routes.php` (`eudiWallet#createOffer`), not an
 * event contract. A repo-wide grep of openconnector-dev for
 * `OCA\OpenConnector\Event\Wallet*` returns zero hits. This class therefore
 * follows the REST-delegation pattern learniq already established for
 * OpenConnector calls (`LtiToolPlacementController::callOpenConnectorLaunch()`,
 * `DataExchangeRunHandler::callOpenConnector()`) — same `IClientService` +
 * `IURLGenerator` + `IAppConfig` bearer-token shape and the same
 * `learniq.openconnector_api_token` config key — rather than the
 * unimplementable event contract.
 *
 * AUTH GAP (flag to a human): `EudiWalletController::authenticateConsumer()`
 * requires an `Authorization: Bearer <jwt>` that resolves to a registered
 * openconnector `consumer` via `authorization-jwt` REQ-001 — a signed JWT,
 * not an opaque static token. Learniq mints no JWTs (stays wallet-wire-
 * protocol-free per the task scope) and has no consumer-registration flow
 * against openconnector. This class reuses the existing
 * `learniq.openconnector_api_token` config value verbatim as the bearer
 * value, matching the established DataExchangeRunHandler/
 * LtiToolPlacementController convention of "an admin pastes in a
 * pre-provisioned credential" — but for THIS endpoint the pasted value must
 * specifically be a long-lived JWT issued to a registered openconnector
 * consumer, not a generic API token. That provisioning step is an
 * out-of-band admin action this change does not implement.
 *
 * Legitimate PHP per ADR-031: "Lifecycle guard — business rule that must run
 * before a state transition and cannot be expressed as a schema declaration."
 * Referenced from the Credential schema's
 * x-openregister-lifecycle.transitions.offerToWallet.requires in
 * learniq_register.json, as a LifecycleGuardInterface guard; the offer itself
 * runs in CredentialWalletTransitionListener, because offerToWallet is a
 * self-loop (learniq#983).
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\WalletOfferDelegationServiceInterface;
use OCA\Learniq\Support\FleetAppId;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Guards the Credential `offerToWallet` transition.
 *
 * The guard refuses a Credential with nothing to offer. offer() builds a
 * credential-offer request from the Credential's already-signed payload,
 * POSTs it to openconnector's `/api/eudi/credential-offers` endpoint, and
 * returns the Credential with the resulting wallet-offer fields. Any failure
 * (missing config, HTTP error, malformed response) sets `walletOfferError`
 * and leaves no partial wallet-offer state.
 */
class WalletOfferDelegationService implements LifecycleGuardInterface, WalletOfferDelegationServiceInterface {

	/**
	 * OpenConnector REST endpoint for app-facing, consumer-gated offer
	 * creation (openconnector `eudi-wallet-credential-issuance` REQ-EUDI-004,
	 * `appinfo/routes.php`: `eudiWallet#createOffer`).
	 *
	 * @var string
	 */
	/**
	 * Path AFTER the app segment; the segment is resolved at call time.
	 *
	 * @var string
	 */
	private const OPENCONNECTOR_CREATE_OFFER_PATH = 'api/eudi/credential-offers';

	/**
	 * App-config key for the OpenConnector bearer credential. Same key
	 * `DataExchangeRunHandler`/`LtiToolPlacementController` already use —
	 * reused rather than adding a second cross-app credential (see class
	 * docblock's AUTH GAP note for the shape mismatch this carries).
	 *
	 * @var string
	 */
	private const OPENCONNECTOR_TOKEN_KEY = 'openconnector_api_token';

	/**
	 * The scheme of the link a wallet app opens (OpenID4VCI credential offer).
	 *
	 * @var string
	 */
	private const WALLET_SCHEME = 'openid-credential-offer://';

	/**
	 * Refusal when the Credential carries nothing to offer.
	 *
	 * @var string
	 */
	private const NO_PAYLOAD = 'Credential has no signed payload to offer (openbadges3Payload and edciPayload are both empty).';

	/**
	 * Constructor.
	 *
	 * @param IClientService $clientService NC HTTP client factory.
	 * @param IURLGenerator $urlGenerator NC URL generator for internal requests.
	 * @param IAppConfig $appConfig NC app config for token lookup.
	 * @param IAppManager $appManager NC app manager. Resolving the fleet app id
	 *                                needs it, and it arrives as a dependency now
	 *                                rather than out of the global server.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ConnectionReportService|null $connectionReports Records what each offer met, for
	 *                                                        integriq's connection registry
	 *                                                        (adopt-connection-registry).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly IURLGenerator $urlGenerator,
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReportService $connectionReports = null,
	) {
	}//end __construct()

	/**
	 * OpenRegister lifecycle guard entry-point for `offerToWallet`.
	 *
	 * Refuses the offer when the Credential has no signed payload or no
	 * subject to offer. The openconnector call and the wallet-offer fields
	 * are done by offer(): `offerToWallet` is a self-loop (issued -> issued),
	 * on which OpenRegister runs neither guards nor actions, so offer() runs
	 * after the save in
	 * {@see \OCA\Learniq\Listener\CredentialWalletTransitionListener}
	 * (learniq#983).
	 *
	 * @param array<string,mixed> $object The Credential as it would be saved.
	 * @param string $action The transition, `offerToWallet`.
	 * @param string $userId The caller, or '' without a session (unused: this guard does not depend on who asks).
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->buildOfferRequest(credential: $object) === null) {
			return GuardResult::deny(self::NO_PAYLOAD);
		}

		return GuardResult::allow();
	}//end check()

	/**
	 * Push the Credential to the EUDI wallet through openconnector.
	 *
	 * On success sets `walletOfferStatus=offered`, `walletOfferedAt`,
	 * `walletAttestationRef` and `walletOfferUri` (the link a wallet app opens)
	 * and clears `walletOfferError`. On any failure sets `walletOfferError`,
	 * clears `walletOfferUri` and leaves the other offer fields as they were,
	 * so a failed offer is recorded rather than lost. Never throws.
	 *
	 * @param array<string,mixed> $credential The Credential data array.
	 *
	 * @return array<string,mixed> The Credential with the offer outcome applied.
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
	 * @spec openspec/specs/certification/spec.md#requirement-the-credential-keeps-the-wallet-offer-link-while-the-offer-is-open
	 */
	#[\Override]
	public function offer(array $credential): array {
		$credential['walletOfferUri'] = null;
		$requestBody = $this->buildOfferRequest(credential: $credential);
		if ($requestBody === null) {
			$credential['walletOfferError'] = self::NO_PAYLOAD;
			return $credential;
		}

		$result = $this->callOpenConnectorCreateOffer(requestBody: $requestBody);
		if ($result === null) {
			$credential['walletOfferError'] = 'OpenConnector wallet offer creation failed or is unavailable.';
			return $credential;
		}

		$attestationRef = $this->extractOfferUuid(response: $result);
		if ($attestationRef === null) {
			$credential['walletOfferError'] = 'OpenConnector returned no usable credentialOfferUri for the wallet offer.';
			$this->observeConnection(status: 'error', reason: 'Integriq answered the last wallet offer without a usable offer reference.');
			return $credential;
		}

		$this->observeConnection(status: 'configured', reason: 'The last wallet offer reached integriq.');

		$credential['walletOfferStatus'] = 'offered';
		$credential['walletOfferedAt'] = gmdate('c');
		$credential['walletAttestationRef'] = $attestationRef;
		$credential['walletOfferUri'] = $this->walletLink(response: $result);
		$credential['walletOfferError'] = null;

		$this->logger->info(
			'[WalletOfferDelegationService] Credential {id} pushed to EUDI wallet, attestationRef={ref}',
			['id' => ($credential['id'] ?? $credential['uuid'] ?? ''), 'ref' => $attestationRef]
		);

		return $credential;
	}//end offer()

	/**
	 * Build the openconnector `createOffer` request body from the
	 * Credential's already-signed payload.
	 *
	 * Prefers `edciPayload` (EDCI/Europass ELM, "Phase 3" — nullable, not yet
	 * populated by any current issuance path) when present, otherwise falls
	 * back to `openbadges3Payload` (always populated by
	 * `CredentialSigningService::check()` on `issue`). Both are already
	 * RS256-signed by `CredentialSigningService`, so `format` is always
	 * `jwt_vc_json` (verbatim pass-through per
	 * `EudiCredentialOfferService::issueCredential()` — never `dc+sd-jwt`,
	 * which triggers openconnector to mint a *fresh* credential instead of
	 * carrying the one learniq already signed).
	 *
	 * @param array<string,mixed> $credential The Credential data array.
	 *
	 * @return array<string,mixed>|null The request body, or null when there is no payload to offer.
	 */
	private function buildOfferRequest(array $credential): ?array {
		$payload = ($credential['edciPayload'] ?? null);
		if (empty($payload) === true) {
			$payload = ($credential['openbadges3Payload'] ?? null);
		}

		if (empty($payload) === true) {
			return null;
		}

		$subjectId = ($payload['credentialSubject']['id'] ?? null);
		if (is_string($subjectId) === false || $subjectId === '') {
			$subjectId = (string)($credential['learnerId'] ?? '');
		}

		if ($subjectId === '') {
			return null;
		}

		$kind = (string)($credential['kind'] ?? '');
		$configName = 'edci-diploma';
		if ($kind === 'badge' || $kind === 'microcredential') {
			$configName = 'open-badges-3';
		}

		return [
			'credentialPayload' => $payload,
			'format' => 'jwt_vc_json',
			'subjectId' => $subjectId,
			'credentialConfigurationId' => $configName,
		];
	}//end buildOfferRequest()

	/**
	 * Extract the offer uuid (the correlation key for claim sync-back and
	 * revocation) from openconnector's `createOffer` response.
	 *
	 * The controller response is `{offerUrl, credentialOfferUri, qrPayload}`
	 * — the uuid is only present as the final path segment of
	 * `credentialOfferUri` (`.../api/eudi/credential-offers/{uuid}`), not as
	 * a standalone field.
	 *
	 * @param array<string,mixed> $response The decoded `createOffer` response body.
	 *
	 * @return string|null The extracted offer uuid, or null when unresolvable.
	 */
	private function extractOfferUuid(array $response): ?string {
		$uri = ($response['credentialOfferUri'] ?? null);
		if (is_string($uri) === false || $uri === '') {
			return null;
		}

		$path = (string)parse_url($uri, PHP_URL_PATH);
		$segments = explode('/', trim($path, '/'));
		// Explode always yields at least one element, so end() cannot return
		// false here and the value is always a string.
		$uuid = end($segments);

		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end extractOfferUuid()

	/**
	 * The link a wallet app opens to collect the offer: integriq's `offerUrl`
	 * (`openid-credential-offer://?credential_offer_uri=...`, the same value
	 * as `qrPayload`), else that link built from `credentialOfferUri`.
	 *
	 * @param array<string,mixed> $response The decoded `createOffer` response body.
	 *
	 * @return string
	 */
	private function walletLink(array $response): string {
		$offerUrl = ($response['offerUrl'] ?? null);
		if (is_string($offerUrl) === true && str_starts_with($offerUrl, self::WALLET_SCHEME) === true) {
			return $offerUrl;
		}

		return self::WALLET_SCHEME . '?credential_offer_uri=' . rawurlencode((string)$response['credentialOfferUri']);
	}//end walletLink()

	/**
	 * Call openconnector's app-facing, consumer-gated offer-creation
	 * endpoint.
	 *
	 * @param array<string,mixed> $requestBody The `createOffer` request body.
	 *
	 * @return array<string,mixed>|null The decoded response body, or null on failure.
	 */
	private function callOpenConnectorCreateOffer(array $requestBody): ?array {
		$url = $this->urlGenerator->getAbsoluteURL(
			'/index.php' . FleetAppId::path($this->appManager, 'integriq', self::OPENCONNECTOR_CREATE_OFFER_PATH)
		);

		$apiToken = $this->appConfig->getValueString(
			app: 'learniq',
			key: self::OPENCONNECTOR_TOKEN_KEY,
			default: ''
		);

		if ($apiToken === '') {
			$this->logger->warning(
				'[WalletOfferDelegationService] No OpenConnector API token configured ('
				. 'learniq.openconnector_api_token); the wallet offer call will fail with 401.'
			);
			$this->observeConnection(status: 'unconfigured', reason: 'No integriq API token is set, so the last wallet offer was not sent.');
			return null;
		}

		try {
			return $this->postOffer(url: $url, requestBody: $requestBody, apiToken: $apiToken);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[WalletOfferDelegationService] OpenConnector createOffer call failed: {msg}',
				['msg' => $exception->getMessage()]
			);
			$this->observeConnection(status: 'error', reason: 'The last wallet offer to integriq failed: ' . $exception->getMessage());
			return null;
		}//end try
	}//end callOpenConnectorCreateOffer()

	/**
	 * Post the offer request and decode the answer.
	 *
	 * @param string              $url         The offer-creation endpoint.
	 * @param array<string,mixed> $requestBody The `createOffer` request body.
	 * @param string              $apiToken    The integriq API token.
	 *
	 * @return array<string,mixed>|null The decoded response body, or null when it is not JSON (logged).
	 *
	 * @throws Throwable When the call fails.
	 */
	private function postOffer(string $url, array $requestBody, string $apiToken): ?array {
		$response = $this->clientService->newClient()->post(
			$url,
			[
				'json' => $requestBody,
				'timeout' => 30,
				'headers' => [
					'Authorization' => 'Bearer ' . $apiToken,
				],
			]
		);

		$body = json_decode($response->getBody(), true);
		if (is_array($body) === false) {
			$this->logger->error('[WalletOfferDelegationService] OpenConnector returned non-JSON for createOffer.');
			$this->observeConnection(status: 'error', reason: 'Integriq answered the last wallet offer without JSON.');
			return null;
		}

		return $body;
	}//end postOffer()

	/**
	 * Record what this offer met on the EUDI wallet connection.
	 *
	 * Only records. The report to integriq goes out from the daily job or a
	 * settings save, never from inside this lifecycle guard.
	 *
	 * @param string $status configured, unconfigured or error.
	 * @param string $reason What the offer met.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integrations/spec.md#requirement-req-int-conn-002-learniq-reports-what-the-last-wallet-offer-met
	 */
	private function observeConnection(string $status, string $reason): void {
		$this->connectionReports?->observe(key: ConnectionReportService::WALLET_KEY, status: $status, reason: $reason);
	}//end observeConnection()
}//end class
