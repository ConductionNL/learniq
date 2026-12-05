<?php

/**
 * Learniq External Training Credential Issuer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Issues a linked, signed manual credential for a verified external-training
 * record. ExternalTrainingController's credential route and the
 * `learniq.issue-credential` flow node both go through here, so the two paths
 * cannot drift.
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
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\CredentialSigningServiceInterface;
use OCA\Learniq\Kernel\Contracts\TrainingCredentialIssuerInterface;
use OCA\Learniq\Kernel\Contracts\ExternalTrainingServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;

/**
 * Signs, saves and links the credential of a verified external-training record.
 *
 * @spec openspec/specs/external-training-recording/spec.md#requirement-verification-may-issue-a-linked-manual-credential-for-expiring-certificates
 */
class ExternalTrainingCredentialIssuer implements TrainingCredentialIssuerInterface {

	/**
	 * The message when the tenant has no signing key.
	 */
	public const NO_SIGNING_KEY = 'The credential could not be signed. Generate the credential signing key in the Learniq admin settings first.';

	/**
	 * Constructor.
	 *
	 * @param ExternalTrainingServiceInterface  $trainingService Builds the manual credential payload.
	 * @param CredentialSigningServiceInterface $signingService  Signs a credential before it is saved.
	 * @param ObjectService                     $objectService   OR object persistence.
	 */
	public function __construct(
		private readonly ExternalTrainingServiceInterface $trainingService,
		private readonly CredentialSigningServiceInterface $signingService,
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * Issue a linked, signed manual credential for a verified external-training record.
	 *
	 * @param array<string, mixed> $record   The external-training record, found in the caller's tenant.
	 * @param string               $issuedBy The issuing user's id.
	 *
	 * @return array{status: int, body: array<string, mixed>} 201 `{credentialId}`; 200 when one exists;
	 *                                                      409 `{error}` when not verified or unsigned.
	 *
	 * @throws \Exception When OpenRegister refuses the credential or the record save.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
	 */
	#[\Override]
	public function issue(array $record, string $issuedBy): array {
		if (($record['lifecycle'] ?? '') !== 'verified') {
			return self::result(status: Http::STATUS_CONFLICT, body: ['error' => 'Credential can only be issued for a verified record']);
		}

		if (($record['credentialId'] ?? '') !== '') {
			// Idempotent: a credential already exists for this record.
			return self::result(status: Http::STATUS_OK, body: ['credentialId' => $record['credentialId']]);
		}

		$payload      = $this->trainingService->buildManualCredentialPayload(record: $record, issuedBy: $issuedBy);
		$credentialId = $this->saveSignedCredential(payload: $payload, record: $record);
		if ($credentialId === null) {
			return self::result(status: Http::STATUS_CONFLICT, body: ['error' => self::NO_SIGNING_KEY]);
		}

		return self::result(status: Http::STATUS_CREATED, body: ['credentialId' => $credentialId]);

	}//end issue()

	/**
	 * Sign a manual credential, save it, and link it back onto its record.
	 *
	 * Signs before the save: OR runs no lifecycle guard or action on a create
	 * (learniq#182), and the signed fields are required. `lifecycle` is left to
	 * OR's declared initial `issued`, as in CredentialIssuanceHandler. Nothing is
	 * saved when the credential cannot be signed.
	 *
	 * @param array<string, mixed> $payload The unsigned credential payload.
	 * @param array<string, mixed> $record  The verified external-training record.
	 *
	 * @return string|null The saved credential's id ('' when OR returned none), or null when unsigned.
	 *
	 * @throws \Exception When OpenRegister refuses the credential or the record save.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 */
	private function saveSignedCredential(array $payload, array $record): ?string {
		$signed = $this->signingService->sign(credential: $payload);
		if ($signed === null) {
			return null;
		}

		$signedId = (string)$signed['id'];
		unset($signed['id']);

		$saved = $this->objectService->saveObject(
			object: $signed,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'learniq', schema: 'credential'),
				uuid: $signedId
			)
		);

		$savedArr     = $saved->jsonSerialize();
		$credentialId = (string)($savedArr['id'] ?? ($savedArr['uuid'] ?? ''));

		// Write the credentialId back onto the record so the link is queryable.
		if ($credentialId !== '') {
			$record['credentialId'] = $credentialId;
			$this->objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'learniq', schema: 'external-training-record'))
			);
		}

		return $credentialId;

	}//end saveSignedCredential()

	/**
	 * One result.
	 *
	 * @param int                  $status The HTTP status.
	 * @param array<string, mixed> $body   The response body.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private static function result(int $status, array $body): array {
		return ['status' => $status, 'body' => $body];

	}//end result()
}//end class
