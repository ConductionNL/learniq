<?php

/**
 * Learniq StudentAbsenceAction
 *
 * The create action with which a pupil reports herself absent in the portal.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Builds the pupil's "Report an absence" action, with the same widgets her guardian gets.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class StudentAbsenceAction {

	private const REGISTER = 'learniq';

	private const STUDENT_EXCUSE_REQUEST_FIELDS = [
		'dateFrom',
		'dateTo',
		// Part of a day (absence-reports-seen-and-ended T3): the lesson hours.
		'fromLessonHour',
		'toLessonHour',
		'reason',
		'reasonKind',
		'attachmentRef',
	];

	// An illness may stay open until she reports better (absence-reports-
	// seen-and-ended); the register still requires a last day for every
	// other reason.
	private const STUDENT_EXCUSE_REQUEST_DATE_TO = [
		'label' => 'Last day you are absent',
		'required' => false,
		'widget' => 'dateChoices',
		'dateChoices' => 2,
		'help' => 'Ill and not better yet? Leave it empty and report better later.',
	];

	private const ACTION = [
		'id' => 'createExcuseRequest',
		'type' => 'create',
		'label' => 'Report an absence',
		'register' => self::REGISTER,
		'schema' => 'excuse-request',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'minTrust' => 'low',
		'fields' => self::STUDENT_EXCUSE_REQUEST_FIELDS,
	];

	/**
	 * She reports herself absent, with the same widgets her guardian gets.
	 *
	 * @param array<string, mixed> $reasonKind The reason-kind field config shared with the guardian's form.
	 *
	 * @return array<string, mixed> The create action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function action(array $reasonKind): array {
		return self::ACTION + [
			// A field portaliq is given no label for is drawn under its own
			// name, so the pupil's form read `dateFrom`, `reason`,
			// `reasonKind` where her guardian's reads Dutch sentences
			// (measured on a live instance, pupil-flows.spec.ts). She gets
			// the same labels and the same widgets, addressed to her.
			'fieldConfigs' => $this->fieldConfigs(reasonKind: $reasonKind),
			'submitLabel' => 'Report your absence',
			'successMessage' => 'The school has your report. You see the decision in the list of absence reports.',
		];
	}//end action()

	/**
	 * The labels and widgets of the absence form's fields.
	 *
	 * @param array<string, mixed> $reasonKind The reason-kind field config shared with the guardian's form.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function fieldConfigs(array $reasonKind): array {
		return [
			'dateFrom' => ['label' => 'First day you are absent', 'required' => true, 'widget' => 'dateChoices', 'dateChoices' => 2],
			'dateTo' => self::STUDENT_EXCUSE_REQUEST_DATE_TO,
			'reason' => ['label' => 'Reason', 'required' => true],
			'reasonKind' => $reasonKind,
			'attachmentRef' => (new ExcuseAttachmentField())->config(),
			'fromLessonHour' => ['label' => 'From lesson hour', 'required' => false],
			'toLessonHour' => ['label' => 'To lesson hour', 'required' => false],
		];
	}//end fieldConfigs()
}//end class
