<?php

/**
 * Learniq StudentHomework
 *
 * The pupil's homework on her overview, as board vaartveld/MyOverview draws
 * it: the first work still to hand in as the card under the greeting, and
 * "Huiswerk en toetsen" as rows with the day and subject above each title
 * and where her own work stands as the pill (homework-reads-where-her-work-stands).
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-lists-her-homework-with-where-her-work-stands
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * The overview blocks over her homework.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-lists-her-homework-with-where-her-work-stands
 */
final class StudentHomework {

	/**
	 * The first work to hand in, as the card under the greeting with its
	 * button (vaartveld/MyOverview: "Leesverslag inleveren"). Her own
	 * submission is looked up per assignment; work handed in, handed in
	 * late or marked is no longer to do (portaliq REQ-SMO-025).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public const FIRST_TO_HAND_IN = [
		'type' => 'tasks',
		'display' => 'highlight',
		'collection' => 'studentHomework',
		'dueField' => 'dueAt',
		'titleFields' => ['title'],
		'limit' => 1,
		'buttonLabel' => 'Hand in',
		'lookups' => [self::HAND_IN_LOOKUP],
		'excludeWhen' => ['lookup' => 'handIn', 'in' => ['submitted', 'late', 'returned']],
	];

	/**
	 * Her own submission's stage per assignment; `not-handed-in` without one
	 * (a code with no catalogue entry, since the translator reads `fallback`).
	 */
	public const HAND_IN_LOOKUP = [
		'as' => 'handIn',
		'collection' => 'studentSubmissions',
		'matchField' => 'assignmentId',
		'valueField' => 'lifecycle',
		'fallback' => 'not-handed-in',
	];

	/**
	 * "Huiswerk en toetsen" as the board draws it (vaartveld/MyOverview):
	 * one row per assignment, the day it is due and the subject above its
	 * title, and where her own work stands as a pill: Open, Ingeleverd, Te
	 * laat ingeleverd, Nagekeken. Handed-in work stays in the list
	 * (homework-reads-where-her-work-stands).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-lists-her-homework-with-where-her-work-stands
	 */
	public const ROWS = [
		'type' => 'collection',
		'label' => 'Homework and tests',
		'collection' => 'studentHomework',
		'display' => 'rows',
		'titleFields' => ['title'],
		'overlineDateField' => 'dueAt',
		'overlineFields' => ['courseName'],
		'statusField' => 'handIn',
		'statusLabels' => [
			'not-handed-in' => 'Open',
			'draft' => 'Open',
			'submitted' => 'Handed in',
			'late' => 'Handed in late',
			'returned' => 'Marked',
		],
		'statusTones' => [
			'not-handed-in' => 'warning',
			'draft' => 'warning',
			'submitted' => 'success',
			'late' => 'error',
			'returned' => 'success',
		],
		'lookups' => [self::HAND_IN_LOOKUP],
		'limit' => 4,
		'sort' => ['field' => 'dueAt', 'direction' => 'asc'],
	];
	/**
	 * "Je inleveringen" under the homework page's form, as board
	 * vaartveld/HandIn draws it: her own hand-ins, newest first, the subject
	 * above the assignment's title and where each stands as the pill
	 * (Concept, Ingeleverd, Te laat ingeleverd, Nagekeken). A draft keeps
	 * its "Inleveren" row action from the collection's `rowActions`.
	 *
	 * @spec openspec/changes/hand-ins-list-on-the-homework-page/specs/portal-contribution/spec.md#requirement-the-homework-page-lists-her-own-hand-ins
	 */
	public const HAND_INS = [
		'type' => 'collection',
		'label' => 'Your hand-ins',
		'collection' => 'studentSubmissions',
		'display' => 'rows',
		'titleFields' => ['assignmentTitle'],
		'overlineFields' => ['courseName'],
		'statusField' => 'lifecycle',
		'statusLabels' => [
			'draft' => 'Draft',
			'submitted' => 'Handed in',
			'late' => 'Handed in late',
			'returned' => 'Marked',
		],
		'statusTones' => [
			'draft' => 'warning',
			'submitted' => 'success',
			'late' => 'error',
			'returned' => 'success',
		],
		'sort' => ['field' => 'submittedAt', 'direction' => 'desc'],
	];
}//end class
