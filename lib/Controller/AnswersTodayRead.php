<?php

/**
 * Learniq Answers Today Read
 *
 * Answers one read of the Today endpoints: 401 without a user, 503 when the
 * read failed, else the data. The using class holds `$userSession`,
 * `$request` and `$l10n`.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;

trait AnswersTodayRead {

	/**
	 * Reads for the signed-in user in the view asked: 401 without a user, 503 when the read failed.
	 *
	 * @param callable(\OCP\IUser, string): (array<string, mixed>|null) $read   The read.
	 * @param string                                                    $failed The message of a failed read.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $read, string $failed): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => $this->l10n->t('Sign in to open this page.')], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$view = $this->request->getParam('view', '');
		if (is_string($view) === false) {
			$view = '';
		}

		$data = $read($user, $view);
		if ($data === null) {
			return new JSONResponse(data: ['error' => $failed], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse(data: $data);
	}//end answer()
}//end trait
