<?php

/**
 * Learniq SharedPortfolioScope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a portfolio share opens: the whole portfolio, or only chosen entries.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-an-external-assessor-opens-the-shared-entries-and-only-those
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * Reads the scope of a portfolio share.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-an-external-assessor-opens-the-shared-entries-and-only-those
 */
class SharedPortfolioScope {

	/**
	 * The portfolio a share opens whole, or null when it selects entries.
	 *
	 * @param array<string, mixed> $share The share as written.
	 *
	 * @return string|null The portfolio UUID, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-an-external-assessor-opens-the-shared-entries-and-only-those
	 */
	public function wholePortfolioOf(array $share): ?string {
		if ($this->selectsEntries(share: $share) === true) {
			return null;
		}

		return $this->trimmedId(value: ($share['portfolioId'] ?? null));
	}//end wholePortfolioOf()

	/**
	 * Whether a share selects entries rather than opening the whole portfolio.
	 *
	 * @param array<string, mixed> $share The share as written.
	 *
	 * @return bool True when entryIds is a non-empty list.
	 */
	private function selectsEntries(array $share): bool {
		$selection = ($share['entryIds'] ?? null);

		return is_array($selection) === true && $selection !== [];
	}//end selectsEntries()

	/**
	 * An id with its surrounding blanks removed.
	 *
	 * @param mixed $value The id as written.
	 *
	 * @return string|null The id, or null when it is not a non-blank string.
	 */
	private function trimmedId(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end trimmedId()
}//end class
