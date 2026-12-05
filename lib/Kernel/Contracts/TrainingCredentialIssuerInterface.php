<?php

/**
 * Contract of ExternalTrainingCredentialIssuer
 *
 * The public surface of ExternalTrainingCredentialIssuer that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Learniq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

/**
 * Contract of ExternalTrainingCredentialIssuer.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TrainingCredentialIssuerInterface {

	/**
	 * Issue a linked, signed manual credential for a verified external-training record.
	 *
	 * The caller has already found the record in its own tenant. A record that
	 * is not verified is refused (409); a record that already carries a
	 * credential returns that credential (200); without a signing key nothing
	 * is saved (409); otherwise the credential is signed, saved, and its id is
	 * written back onto the record (201).
	 *
	 * @param array<string, mixed> $record   The external-training record.
	 * @param string               $issuedBy The issuing user's id.
	 *
	 * @return array{status: int, body: array<string, mixed>} The outcome and its HTTP status.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 */
	public function issue(array $record, string $issuedBy): array;
}//end interface
