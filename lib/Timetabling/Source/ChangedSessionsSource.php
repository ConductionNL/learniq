<?php

/**
 * Learniq Changed Sessions Source
 *
 * An optional capability of a timetable source: the sessions changed since a
 * moment, so today's `changes` list does not need every lesson of the year.
 *
 * @category Timetabling
 * @package  OCA\Learniq\Timetabling\Source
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
 * @spec openspec/specs/timetable-source/spec.md#requirement-a-resolver-picks-planninq-when-it-is-installed-req-001
 */

declare(strict_types=1);

namespace OCA\Learniq\Timetabling\Source;

use RuntimeException;

/**
 * A timetable source that can read only the sessions changed since a moment.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
 */
interface ChangedSessionsSource {

	/**
	 * The sessions of the given cohorts changed at or after a moment.
	 *
	 * @param array<int,string> $cohortIds Cohort UUIDs.
	 * @param string            $since     ISO 8601 moment; a superset is fine, the caller keeps the exact day.
	 *
	 * @return array<int,array<string,mixed>> Sessions in learniq's session shape.
	 *
	 * @throws RuntimeException When the source cannot answer.
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
	 */
	public function sessionsChangedSince(array $cohortIds, string $since): array;
}//end interface
