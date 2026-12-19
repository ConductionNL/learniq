<?php

/**
 * Learniq First Today Signal Sources
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the signals of a mentor's pupils are made of, read with the caller's own rights.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * Reads the rows a mentor's signals are made of.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */
class FirstTodaySignalSources {

	/**
	 * Constructor.
	 *
	 * @param FirstTodayReader $reader The rows, read with the caller's rights.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FirstTodayReader $reader,
	) {
	}//end __construct()

	/**
	 * What the signals of a mentor's pupils are made of, read with the caller's own rights: their attendance
	 * flags, current final grades, absence reports, dossier notes and support requests.
	 *
	 * @param list<string> $learnerIds The pupils.
	 *
	 * @return array<string, list<array<string, mixed>>> `flags`, `finalGrades`, `reports`, `notes`, `supportRequests`.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function signalSources(array $learnerIds): array {
		if ($learnerIds === []) {
			return ['flags' => [], 'finalGrades' => [], 'reports' => [], 'notes' => [], 'supportRequests' => []];
		}

		$mine = ['learnerId' => $learnerIds];
		return [
			'flags' => $this->reader->rows(schema: 'attendance-flag', filters: $mine),
			'finalGrades' => $this->reader->rows(schema: 'final-grade', filters: $mine + ['current' => true]),
			'reports' => $this->reader->rows(schema: 'excuse-request', filters: $mine),
			'notes' => $this->reader->rows(schema: 'dossier-note', filters: $mine),
			'supportRequests' => $this->reader->rows(schema: 'support-request', filters: $mine),
		];
	}//end signalSources()
}//end class
