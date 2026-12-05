<?php

/**
 * Learniq External Training Credential Issuer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Issues the linked manual credential of a verified external-training record:
 * the verified check, the idempotent answer when one exists, signing before
 * the save (OR runs no lifecycle guard on a create, learniq#182) and the
 * write-back of `credentialId` onto the record. Shared by the route
 * `POST /api/external-training/{recordId}/credential` and the
 * `learniq.issue-credential` flow node that the record's declared `sign`
 * action runs. The caller resolves the record and checks the right first.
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
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\CredentialSigningServiceInterface;
use OCA\Learniq\Kernel\Contracts\ExternalTrainingServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;

/**
 * One verified record's credential, as an answer and its HTTP status.
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */
class ExternalTrainingCredentialIssuer {

	/**
	 * Constructor.
	 *
	 * @param ExternalTrainingServiceInterface  $trainingService Builds the credential payload.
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
	 * Issue the credential of a record.
	 *
	 * @param array<string, mixed> $record   The external-training record, already resolved for the caller.
	 * @param string               $issuedBy The issuing person's id.
	 *
	 * @return array{status: int, body: array<string, mixed>} 201 `{credentialId}`; 200 when one exists; 409 not verified or no signing key.
	 *
	 * @throws \Exception When OpenRegister refuses the credential or the record save.
	 *
	 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
	 */
	public function issue(array $record, string $issuedBy): array {
		if (($record['lifecycle'] ?? '') !== 'verified') {
			return ['status' => Http::STATUS_CONFLICT, 'body' => ['error' => 'Credential can only be issued for a verified record']];
		}

		if (($record['credentialId'] ?? '') !== '') {
			// Idempotent: a credential already exists for this record.
			return ['status' => Http::STATUS_OK, 'body' => ['credentialId' => $record['credentialId']]];
		}

		$payload      = $this->trainingService->buildManualCredentialPayload(record: $record, issuedBy: $issuedBy);
		$credentialId = $this->saveSignedCredential(payload: $payload, record: $record);
		if ($credentialId === null) {
			return [
				'status' => Http::STATUS_CONFLICT,
				'body'   => ['error' => 'The credential could not be signed. Generate the credential signing key in the Learniq admin settings first.'],
			];
		}

		return ['status' => Http::STATUS_CREATED, 'body' => ['credentialId' => $credentialId]];
	}//end issue()

	/**
	 * Sign a manual credential, save it, and link it back onto its record.
	 *
	 * `lifecycle` is left to OR's declared initial `issued`, as in
	 * CredentialIssuanceHandler. Nothing is saved when it cannot be signed.
	 *
	 * @param array<string, mixed> $payload The unsigned credential payload.
	 * @param array<string, mixed> $record  The verified external-training record.
	 *
	 * @return string|null The saved credential's id ('' when OR returned none), or null when unsigned.
	 *
	 * @throws \Exception When OpenRegister refuses the credential or the record save.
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
}//end class
