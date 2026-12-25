<?php

/**
 * Reads what a request's Accept header asks for.
 *
 * @category Service
 * @package  OCA\Learniq\Controller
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
 * @spec openspec/specs/certification/spec.md#requirement-the-verification-link-opens-a-page-that-says-in-words-what-was-checked
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCP\IRequest;

/**
 * Reads what a request's Accept header asks for.
 *
 * @spec openspec/specs/certification/spec.md#requirement-the-verification-link-opens-a-page-that-says-in-words-what-was-checked
 */
final class AcceptHeader {

	/**
	 * Whether a request is a browser asking for a page rather than a program asking for JSON.
	 *
	 * A browser's Accept names text/html; a program that names application/json,
	 * or names nothing, or sends a wildcard, keeps getting the JSON answer.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-the-verification-link-opens-a-page-that-says-in-words-what-was-checked
	 */
	public function wantsPage(IRequest $request): bool {
		$accept = strtolower($request->getHeader('Accept'));

		return str_contains($accept, 'text/html') === true && str_contains($accept, 'application/json') === false;
	}//end wantsPage()
}//end class
