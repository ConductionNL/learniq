<?php

/**
 * Tells where a credential came from.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/certification/spec.md#requirement-a-migrated-certificate-keeps-its-dates-and-is-not-signed-as-learniqs-own
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * Tells where a credential came from.
 *
 * @spec openspec/specs/certification/spec.md#requirement-a-migrated-certificate-keeps-its-dates-and-is-not-signed-as-learniqs-own
 */
final class CredentialOrigin {

	/**
	 * Whether a credential was taken over from the previous system. Learniq
	 * did not issue it, so it never gets a learniq signature
	 * (credentials-migrate-with-validity design D2).
	 *
	 * @param array<string,mixed> $credential The Credential data.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-a-migrated-certificate-keeps-its-dates-and-is-not-signed-as-learniqs-own
	 */
	public function isMigrated(array $credential): bool {
		return (($credential['source'] ?? null) === 'migrated');
	}//end isMigrated()
}//end class
