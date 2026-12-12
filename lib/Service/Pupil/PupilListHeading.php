<?php

/**
 * Learniq Pupil List Heading
 *
 * The line under the pupil list's title (board vaartveld/LqList): "Your
 * mentor class H4b: 27 pupils, 5 with a signal", in the reader's language
 * and plural forms.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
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
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use OCP\IL10N;

/**
 * Words the pupil list's heading.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */
class PupilListHeading {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The heading's words.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The heading of a pupil list answer: "Your mentor class H4b: …" for the
	 * group the reader mentors, "Group 1A: …" for another group, "All your
	 * groups: …" over every group (scope all).
	 *
	 * @param array<string, mixed> $list The answer of PupilListService::forCohort().
	 *
	 * @return string
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function forList(array $list): string {
		$pupils = $this->l10n->n('%n pupil', '%n pupils', (int)($list['pupils'] ?? 0));
		$signals = $this->l10n->n('%n with a signal', '%n with a signal', (int)($list['views'][PupilList::VIEW_WITH_SIGNAL] ?? 0));
		$name = (string)($list['cohortName'] ?? '');
		if (($list['scope'] ?? '') === PupilListService::SCOPE_ALL) {
			return $this->l10n->t('All your groups: %1$s, %2$s', [$pupils, $signals]);
		}

		if (($list['mentor'] ?? false) === true) {
			return $this->l10n->t('Your mentor class %1$s: %2$s, %3$s', [$name, $pupils, $signals]);
		}

		return $this->l10n->t('Group %1$s: %2$s, %3$s', [$name, $pupils, $signals]);
	}//end forList()
}//end class
