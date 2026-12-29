<?php

/**
 * Learniq Guarded Read
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Runs a First today read so that a failure is logged and read as null. The using class hands over its logger.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use Psr\Log\LoggerInterface;
use Throwable;

trait GuardedRead {

	/**
	 * The logger a failed read is written to.
	 *
	 * @return LoggerInterface
	 */
	abstract private function failureLogger(): LoggerInterface;

	/**
	 * Run a read; a failure is logged and read as null, so the page says so.
	 *
	 * @param string                        $failure What could not be read, for the log line.
	 * @param callable(): (array<string, mixed>|null) $read The read.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loggedRead(string $failure, callable $read): ?array {
		try {
			return $read();
		} catch (Throwable $exception) {
			$this->failureLogger()->error(
				'[FirstTodayService] ' . $failure . ': {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end loggedRead()
}//end trait
